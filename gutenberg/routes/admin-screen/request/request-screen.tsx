import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	askToLogIn,
	callFunction,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import { answerRun, cancelRun, watchRun } from '@wordpress/runs';
import { Badge, Link } from '@wordpress/ui';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '../confirm-dialog';
import { Missing, RequestQuestion } from './request-question';
import type {
	ChangedItem,
	Decision,
	RequestData,
	RequestScreenData,
} from './types';

const getStates = (): Record< RequestData[ 'state' ], string > => ( {
	queued: __( 'Waiting to start' ),
	running: __( 'In progress' ),
	waiting: __( 'Needs you' ),
	completed: __( 'Done' ),
	failed: __( 'Did not work' ),
	canceled: __( 'Stopped' ),
} );

const getActions = (): Record< ChangedItem[ 'action' ], string > => ( {
	create: __( 'Added' ),
	update: __( 'Changed' ),
	trash: __( 'Moved to trash' ),
	delete: __( 'Deleted' ),
} );

/**
 * Returns what a person said.
 *
 * @param decision The decision.
 */
function getDecision( decision: Decision ) {
	if ( decision.is_yes ) {
		return decision.is_fact ? decision.text : __( 'Yes' );
	}
	return decision.text
		? /* translators: %s: What the person wants instead. */
			sprintf( __( 'No: %s' ), decision.text )
		: __( 'No' );
}

/**
 * Sends a request to the REST API. When nobody is logged in anymore, the login opens on top of the page, and the next try
 * works: `apiFetch()` gets a new nonce then.
 *
 * @param send Sends it.
 */
async function sendLoggedIn< T >( send: () => Promise< T > ): Promise< T > {
	try {
		return await send();
	} catch ( error: any ) {
		throw error?.code === 'rest_cookie_invalid_nonce' ||
			error?.data?.status === 401
			? askToLogIn()
			: error;
	}
}

const isOver = ( { state }: RequestData ) =>
	[ 'completed', 'failed', 'canceled' ].includes( state );

/**
 * Follows a request that is not over. What it shows always comes from PHP, which knows who can see what.
 *
 * @param initial What was in the page.
 */
function useRequest( initial: RequestData | null ) {
	const [ request, setRequest ] = useState( initial );
	const [ known, setKnown ] = useState( initial );
	if ( known !== initial ) {
		// The page has new data after a change.
		setKnown( initial );
		setRequest( initial );
	}

	// Nobody was logged in. The next answer or button starts it again.
	const [ isLost, setIsLost ] = useState( false );
	const id = request?.id;
	const load = async () => {
		const next = await callFunction< RequestData | null >(
			'request/get',
			id
		);
		if ( next ) {
			setRequest( next );
			setIsLost( false );
		}
	};
	const removeQuestion = ( name: string ) =>
		setRequest(
			( current ) =>
				current && {
					...current,
					questions: Object.fromEntries(
						Object.entries( current.questions ).filter(
							( [ other ] ) => other !== name
						)
					),
				}
		);
	const latestRef = useRef( load );
	useEffect( () => {
		latestRef.current = load;
	} );

	const isOpen = !! request?.is_mine && ! isOver( request );
	useEffect( () => {
		if ( ! id || ! isOpen || isLost ) {
			return;
		}
		const controller = new AbortController();
		let timer: number | undefined;
		// Many things can happen in one moment.
		const refresh = () => {
			timer ??= window.setTimeout( () => {
				timer = undefined;
				if ( ! controller.signal.aborted ) {
					latestRef.current().catch( () => {} );
				}
			}, 300 );
		};
		watchRun( id, {
			signal: controller.signal,
			onChange: refresh,
			onEvent: ( { type } ) => {
				if ( [ 'change', 'progress', 'question' ].includes( type ) ) {
					refresh();
				}
			},
		} ).then( refresh, () => {
			if ( ! controller.signal.aborted ) {
				setIsLost( true );
			}
		} );
		return () => {
			controller.abort();
			window.clearTimeout( timer );
		};
	}, [ id, isOpen, isLost ] );

	return { request, load, removeQuestion };
}

function Section( {
	title,
	children,
}: {
	title: string;
	children: ReactNode;
} ) {
	return (
		<section className="admin-app__request-section">
			<h2>{ title }</h2>
			{ children }
		</section>
	);
}

function Items( { items, hidden }: Pick< RequestData, 'items' | 'hidden' > ) {
	const actions = getActions();
	return (
		<>
			<ul className="admin-app__request-items">
				{ items.map( ( item, index ) => (
					<li key={ index }>
						<span className="admin-app__request-item">
							<span dir="auto">
								{ item.url ? (
									<Link href={ item.url }>
										{ item.title || __( '(no title)' ) }
									</Link>
								) : (
									item.title || __( '(no title)' )
								) }
							</span>
							{ item.view && (
								<Link
									href={ item.view }
									className="admin-app__request-view"
								>
									{ __( 'View' ) }
								</Link>
							) }
						</span>
						<span className="admin-app__request-hint">
							{ [
								actions[ item.action ],
								item.kind,
								item.is_gone
									? __( 'Not there anymore' )
									: item.status,
								item.is_final && __( 'Can’t be undone' ),
							]
								.filter( Boolean )
								.join( ' · ' ) }
						</span>
					</li>
				) ) }
			</ul>
			{ hidden > 0 && (
				<p className="admin-app__request-hint">
					{ sprintf(
						/* translators: %d: Number of items. */
						_n(
							'And %d more that you can’t see.',
							'And %d more that you can’t see.',
							hidden
						),
						hidden
					) }
				</p>
			) }
		</>
	);
}

/**
 * The page about one request: what still waits, what changed, what a person decided, and how it ended.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_request_screen()` returned.
 */
export function RequestScreen( { screen }: { screen: RequestScreenData } ) {
	const admin = useAdminScreen( screen );
	const { request, load, removeQuestion } = useRequest( screen.request );
	const [ isStopping, setIsStopping ] = useState( false );
	const placeRef = useRef< HTMLDivElement >( null );
	const [ answers, setAnswers ] = useState( 0 );
	useEffect( () => {
		if ( answers ) {
			// The button with the focus is gone.
			placeRef.current
				?.querySelector< HTMLElement >(
					'.admin-app__request-message, .admin-app__request-status'
				)
				?.focus();
		}
	}, [ answers ] );
	const [ isAsking, setIsAsking ] = useState( false );
	const [ leftOver, setLeftOver ] = useState<
		{ title: string; reason: string }[]
	>( [] );

	if ( ! request ) {
		return (
			<AdminScreen admin={ admin }>
				<Empty
					title={ __( 'This request is not here' ) }
					text={ __(
						'It belongs to somebody else, or it was deleted together with their account.'
					) }
				/>
			</AdminScreen>
		);
	}

	const { state, items, hidden, undo, progress } = request;
	const questions = Object.entries( request.questions );
	const isEnded = isOver( request );
	const hasChanges = items.length + hidden > 0;
	const title = request.is_mine
		? request.title || __( 'Request' )
		: /* translators: %s: Name of a person. */
			sprintf( __( 'Request from %s' ), request.person );

	const getStatus = () => {
		if ( state === 'running' && progress?.message ) {
			return progress.total
				? sprintf(
						/* translators: 1: What happens now. 2: Number of the current one. 3: How many there are. */
						__( '%1$s (%2$d of %3$d)' ),
						progress.message,
						( progress.done ?? 0 ) + 1,
						progress.total
					)
				: progress.message;
		}
		if ( ! isEnded ) {
			return state === 'waiting'
				? __( 'It goes on when you have answered.' )
				: __( 'You can close this page. It goes on.' );
		}
		return '';
	};

	return (
		<AdminScreen
			admin={ admin }
			title={ title }
			badges={
				<Badge intent={ state === 'waiting' ? 'high' : 'none' }>
					{ undo?.is_undone
						? __( 'Undone' )
						: getStates()[
								request.is_stopped ? 'canceled' : state
							] }
				</Badge>
			}
			actions={ [
				...( undo?.can_undo
					? [
							{
								id: 'undo',
								label: __( 'Undo everything' ),
								isPrimary: true,
								variant: 'secondary' as const,
								onClick: () => setIsAsking( true ),
							},
						]
					: [] ),
				...( request.is_mine && ! isEnded
					? [
							{
								id: 'stop',
								label: __( 'Stop' ),
								isPrimary: true,
								variant: 'secondary' as const,
								disabled: isStopping,
								onClick: () => {
									setIsStopping( true );
									admin.change( async () => {
										try {
											await sendLoggedIn( () =>
												cancelRun( request.id )
											);
										} catch ( error: any ) {
											// Another click or another tab was faster.
											if (
												error?.code !== 'run_is_over'
											) {
												throw error;
											}
										} finally {
											setIsStopping( false );
										}
										await load();
									}, __( 'It could not be stopped.' ) );
								},
							},
						]
					: [] ),
			] }
		>
			<div className="admin-app__request" ref={ placeRef }>
				{ request.is_mine && title.length > 40 && (
					// The header has one line for it.
					<p className="admin-app__request-text" dir="auto">
						{ title }
					</p>
				) }
				<p
					className="admin-app__request-hint admin-app__request-status"
					role="status"
					tabIndex={ -1 }
				>
					{ request.ended
						? sprintf(
								/* translators: 1: Date and time. 2: Date and time. */
								__( 'Asked on %1$s, ended on %2$s.' ),
								request.created,
								request.ended
							)
						: sprintf(
								/* translators: %s: Date and time. */
								__( 'Asked on %s.' ),
								request.created
							) }{ ' ' }
					{ getStatus() }
				</p>
				{ request.error && (
					<p
						className={
							request.is_stopped
								? undefined
								: 'admin-app__request-error'
						}
					>
						{ request.error }
					</p>
				) }
				{ request.missing && <Missing text={ request.missing } /> }
				{ questions.length > 0 && (
					<Section
						title={
							state === 'waiting'
								? __( 'Needs you' )
								: __( 'A question for you' )
						}
					>
						{ questions.map( ( [ name, question ] ) => (
							<RequestQuestion
								key={ name }
								question={ question }
								onAnswer={ async ( answer ) => {
									await sendLoggedIn( () =>
										answerRun( request.id, name, answer )
									);
									// From here on, the answer counts, also when the page can not load.
									removeQuestion( name );
									setAnswers( ( count ) => count + 1 );
									// The bell in the toolbar counts it, too.
									document.dispatchEvent(
										new Event(
											'wp-persistent-notices-changed'
										)
									);
									load().catch( () => {} );
								} }
							/>
						) ) }
					</Section>
				) }
				{ request.text && (
					<Section title={ __( 'Answer' ) }>
						<div className="admin-app__request-text" dir="auto">
							{ request.text }
						</div>
					</Section>
				) }
				<Section title={ __( 'What changed' ) }>
					{ hasChanges && (
						<Items items={ items } hidden={ hidden } />
					) }
					{ ! hasChanges && ! undo?.cannot_undo.length && (
						<p className="admin-app__request-hint">
							{ isEnded
								? __( 'Nothing on the site.' )
								: __( 'Nothing yet.' ) }
						</p>
					) }
					{ leftOver.length > 0 && (
						<>
							<p>{ __( 'These stay as they are:' ) }</p>
							<ul className="admin-app__request-items">
								{ leftOver.map( ( item, index ) => (
									<li key={ index }>
										<span dir="auto">{ item.title }</span>
										<span className="admin-app__request-hint">
											{ item.reason }
										</span>
									</li>
								) ) }
							</ul>
						</>
					) }
					{ !! undo?.cannot_undo.length && (
						<>
							<p>{ __( 'This can’t be undone:' ) }</p>
							<ul className="admin-app__request-items">
								{ undo.cannot_undo.map( ( text ) => (
									<li key={ text }>{ text }</li>
								) ) }
							</ul>
						</>
					) }
				</Section>
				{ request.decisions.length > 0 && (
					<Section title={ __( 'Your decisions' ) }>
						<ul className="admin-app__request-items">
							{ request.decisions.map( ( decision, index ) => (
								<li key={ index }>
									<span dir="auto">{ decision.message }</span>
									<span className="admin-app__request-hint">
										{ [
											getDecision( decision ),
											decision.person,
											decision.time,
										]
											.filter( Boolean )
											.join( ' · ' ) }
									</span>
								</li>
							) ) }
						</ul>
					</Section>
				) }
				{ request.is_short && request.is_mine && (
					<p className="admin-app__request-hint">
						{ __(
							'The answer and the conversation were deleted a week after the end. What changed stays here.'
						) }
					</p>
				) }
			</div>
			{ isAsking && undo && (
				<ConfirmDialog
					title={ __( 'Undo everything that this request changed?' ) }
					text={
						undo.publishes.length
							? sprintf(
									/* translators: %s: Titles of posts. */
									__(
										'Visitors can see this again then: %s. What somebody has changed since stays as it is.'
									),
									undo.publishes.join( ', ' )
								)
							: __(
									'What somebody has changed since stays as it is.'
								)
					}
					label={ __( 'Undo everything' ) }
					onClose={ () => setIsAsking( false ) }
					onConfirm={ () => {
						setIsAsking( false );
						admin.change( async () => {
							const result = await callFunction< {
								is_done: boolean;
								others: { title: string; reason: string }[];
							} >( 'request/undo', request.id );
							setLeftOver( result.others );
							return result.is_done
								? __( 'Changes undone.' )
								: __(
										'There was no time for all of it. Undo it again to go on.'
									);
						}, __( 'The changes could not be undone.' ) );
					} }
				/>
			) }
		</AdminScreen>
	);
}
