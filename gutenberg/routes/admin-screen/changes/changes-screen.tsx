import { Button as WCButton } from '@wordpress/components';
import {
	ChangeBar,
	ChangedText,
	ChangeRow,
	type ChangedPart,
} from '@wordpress/admin-ui';
import { useCallback, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminPanel,
	AdminScreen,
	callFunction,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import { InputControl, Link, Notice, Stack } from '@wordpress/ui';
import type { KeyboardEvent } from 'react';
import { ConfirmDialog } from '../confirm-dialog';
import { ChangeText } from './change-text';
import type {
	Change,
	ChangesData,
	ChangeSummary,
	OpenProposal,
	UndoAnswer,
} from './types';
import { useSummaries } from './use-summaries';

/** Opens a proposal here. The page with the changes is in the editor. */
const getOpenUrl = ( { proposal }: Change ) =>
	`index.php?page=changes&view=markup&proposal=${ proposal }`;

/** With a longer old text, the row only has room for the new one. */
const MAX_OLD = 60;

/** With fewer changes, nobody has to search. */
const MIN_FOR_SEARCH = 10;

const getParts = ( {
	before,
	old,
	new: next,
	after,
}: NonNullable< ChangeSummary[ 'sentence' ] > ) =>
	(
		[
			{ type: 'same', text: before },
			{
				type: 'old',
				text: next && old.length > MAX_OLD ? '' : old,
			},
			{ type: 'new', text: next },
			{ type: 'same', text: after },
		] satisfies ChangedPart[]
	 ).filter( ( { text } ) => text );

/**
 * What a change that waits does.
 *
 * @param props
 * @param props.summary The summary. It is not there yet for a moment on a later page of the list.
 */
const Summary = ( { summary }: { summary?: ChangeSummary } ) =>
	summary?.sentence ? (
		<ChangedText isQuiet parts={ getParts( summary.sentence ) } />
	) : (
		// Keeps the line, so that nothing moves.
		<>{ summary?.words ?? '\u00a0' }</>
	);

/**
 * What to know before somebody decides. All of it is above the text, and none of it is in a tooltip.
 *
 * @param props
 * @param props.change  The change.
 * @param props.open    Its differences.
 * @param props.problem What did not work.
 */
function Notices( {
	change,
	open,
	problem,
}: {
	change: Change;
	open: OpenProposal;
	problem: string;
} ) {
	const lock =
		open.lockedBy &&
		sprintf(
			/* translators: %s: Name of a person. */
			__(
				'%s has this open in the editor, and would overwrite the change with the next save. You can publish it after that.'
			),
			open.lockedBy
		);
	const outdated =
		change.isOutdated &&
		__(
			'This has changed since the proposal was made. Publishing it also takes back these newer changes. They are at the end.'
		);
	const texts = [
		[ 'error', problem || lock ],
		[ 'warning', change.obstacle ],
		[ 'warning', change.warning ],
		[ 'warning', outdated ],
	] as const;
	return texts.map(
		( [ intent, text ], index ) =>
			text && (
				<Notice.Root key={ index } intent={ intent }>
					<Notice.Description>{ text }</Notice.Description>
				</Notice.Root>
			)
	);
}

/**
 * What apps and AI want to change, and what they have changed: the list, and next to it the old and the new text of the
 * one that somebody has chosen. Nothing opens on its own.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_changes_screen()` returned.
 */
export function ChangesScreen( { screen }: { screen: ChangesData } ) {
	const { changes, open, gone, perPage } = screen;
	const admin = useAdminScreen( screen );
	const [ search, setSearch ] = useState( '' );
	const [ count, setCount ] = useState( perPage );
	const [ problem, setProblem ] = useState( '' );
	const [ isAsking, setIsAsking ] = useState( false );
	const [ undoQuestion, setUndoQuestion ] = useState< {
		change: Change;
		text: string;
	} | null >( null );
	/** What somebody has just chosen, until it is there. */
	const [ next, setNext ] = useState< Change | null >( null );
	const listRef = useRef< HTMLDivElement >( null );
	const current = changes.find( ( { proposal } ) => proposal === open?.id );
	const isLoading = !! next && next.proposal !== open?.id;
	const chosen = isLoading ? next : current;

	const words = search.trim().toLowerCase();
	const found = words
		? changes.filter( ( { title, from, reason } ) =>
				`${ title } ${ from } ${ reason }`
					.toLowerCase()
					.includes( words )
			)
		: changes;
	const shown = found.slice( 0, count );
	const summaries = useSummaries( screen, shown );
	const waiting = changes.filter( ( { isWaiting } ) => isWaiting ).length;

	/** What had the focus is gone after a decision. */
	const focusList = useCallback(
		() =>
			window.setTimeout( () => {
				const list = listRef.current;
				if (
					list &&
					list.ownerDocument.activeElement === list.ownerDocument.body
				) {
					list.focus();
				}
			} ),
		[]
	);
	const show = async ( change: Change ) => {
		setNext( change );
		setProblem( '' );
		await admin.navigate( getOpenUrl( change ) );
		setNext( null );
	};
	const close = () => {
		setNext( null );
		void Promise.resolve( admin.navigate( 'index.php?page=changes' ) ).then(
			focusList
		);
	};
	const decide = ( action: 'publish' | 'decline', { title }: Change ) =>
		admin.change( async () => {
			setProblem( '' );
			const { error } = await callFunction< { error: string } >(
				`changes/${ action }`,
				open?.id,
				open?.version
			);
			if ( error ) {
				setProblem( error );
				return undefined;
			}
			close();
			return action === 'publish'
				? sprintf(
						/* translators: %s: Title of a post. */
						__( 'The change to “%s” is published.' ),
						title
					)
				: sprintf(
						/* translators: %s: Title of a post. */
						__( 'Proposal declined. “%s” stays as it is.' ),
						title
					);
		}, __( 'That did not work. Look at the page before you try again.' ) );
	const undo = ( change: Change, isConfirmed = false ) =>
		admin.change( async () => {
			let answer: UndoAnswer;
			do {
				// A large one needs several requests.
				answer = await callFunction< UndoAnswer >(
					'changes/undo',
					change.undo,
					isConfirmed
				);
			} while ( ! answer.isDone && ! answer.question );
			if ( answer.question ) {
				setUndoQuestion( { change, text: answer.question } );
				return undefined;
			}
			focusList();
			return answer.message;
		}, __( 'That did not work. Look at the page before you try again.' ) );

	/**
	 * The arrow keys only move the focus. A change opens with Enter or a click.
	 *
	 * @param event The event.
	 */
	const onKeyDown = ( event: KeyboardEvent ) => {
		const by = { ArrowDown: 1, ArrowUp: -1 }[ event.key ];
		const titles = Array.from(
			listRef.current?.querySelectorAll< HTMLElement >(
				'h3 :is(a, button)'
			) ?? []
		);
		const index = titles.indexOf( event.target as HTMLElement );
		if ( by && index >= 0 ) {
			event.preventDefault();
			titles[ index + by ]?.focus();
		}
	};

	const renderRow = ( change: Change ) => (
		<li key={ change.id }>
			<ChangeRow
				title={ change.title }
				state={ change.isWaiting ? __( 'Suggested' ) : undefined }
				note={ change.state }
				from={ change.from }
				time={ change.timeAgo }
				isCurrent={ change.isWaiting && change.id === chosen?.id }
				onOpen={
					change.isWaiting ? () => void show( change ) : undefined
				}
				href={ change.isWaiting ? undefined : change.url }
				actions={
					change.undo.length > 0 ? (
						<WCButton
							size="compact"
							variant="tertiary"
							__next40pxDefaultSize
							onClick={ () => void undo( change ) }
							aria-label={ sprintf(
								/* translators: %s: Title of a post. */
								__( 'Undo the change to “%s”' ),
								change.title
							) }
						>
							{ __( 'Undo' ) }
						</WCButton>
					) : undefined
				}
			>
				{ change.isWaiting && (
					<Summary summary={ summaries[ change.proposal ] } />
				) }
			</ChangeRow>
		</li>
	);
	const groups = [
		[ __( 'Waiting for you' ), shown.filter( ( c ) => c.isWaiting ) ],
		[ __( 'Done' ), shown.filter( ( c ) => ! c.isWaiting ) ],
	] as const;

	const publishLabel = current?.isOutdated
		? __( 'Publish anyway' )
		: __( 'Publish change' );

	return (
		<AdminScreen
			admin={ admin }
			width={ changes.length ? 'list' : undefined }
			panels={
				changes.length ? (
					<AdminPanel
						title={ chosen?.title ?? __( 'Change' ) }
						hasHeader={ !! chosen }
						hasPadding={ !! chosen && ! isLoading }
						isOpen={ !! chosen }
						isEmpty={ ! chosen }
						onClose={ close }
						footer={
							open &&
							current &&
							! isLoading && (
								<ChangeBar
									title={
										current.reason ||
										__( 'Suggested change' )
									}
									details={
										<>
											<bdi>{ current.from }</bdi>
											{ ' · ' }
											<bdi>{ current.timeAgo }</bdi>
										</>
									}
								>
									<WCButton
										__next40pxDefaultSize
										variant="secondary"
										accessibleWhenDisabled
										disabled={ admin.isChanging }
										onClick={ () =>
											void decide( 'decline', current )
										}
									>
										{ __( 'Decline' ) }
									</WCButton>
									<WCButton
										__next40pxDefaultSize
										variant={
											current.isOutdated
												? 'secondary'
												: 'primary'
										}
										accessibleWhenDisabled
										disabled={
											admin.isChanging ||
											!! open.lockedBy ||
											!! current.obstacle
										}
										onClick={ () =>
											current.isOutdated ||
											current.warning
												? setIsAsking( true )
												: void decide(
														'publish',
														current
													)
										}
									>
										{ publishLabel }
									</WCButton>
								</ChangeBar>
							)
						}
					>
						{ ! chosen && (
							<div className="admin-app__blank">
								<Empty
									title={
										waiting
											? __( 'Choose a change' )
											: __( 'Nothing waits for you' )
									}
									text={
										waiting
											? __(
													'You see the old and the new text here before you decide.'
												)
											: undefined
									}
								/>
							</div>
						) }
						{ isLoading && (
							<div
								className="admin-app__change-loading"
								role="status"
								aria-label={ __( 'Loading' ) }
							/>
						) }
						{ open && current && ! isLoading && (
							<Stack
								key={ `${ open.id } ${ open.version }` }
								direction="column"
								gap="2xl"
								className="admin-app__change-detail"
							>
								<Notices
									change={ current }
									open={ open }
									problem={ problem }
								/>
								{ open.others && <p>{ open.others }</p> }
								<p className="admin-app__proposal-links">
									<Link
										tone="neutral"
										href={ current.url || open.editUrl }
									>
										{ current.url
											? __( 'Show on the page' )
											: __( 'Edit it yourself' ) }
									</Link>
									{ open.viewUrl && (
										<Link
											tone="neutral"
											href={ open.viewUrl }
											openInNewTab
										>
											{ __( 'What visitors see now' ) }
										</Link>
									) }
								</p>
								{ open.changes.length > 0 ? (
									<ChangeText fields={ open.changes } />
								) : (
									<p>
										{ __(
											'Somebody has already made the same change.'
										) }
									</p>
								) }
								{ open.since.length > 0 && (
									<section>
										<h2>
											{ __(
												'What changed since the proposal'
											) }
										</h2>
										<ChangeText fields={ open.since } />
									</section>
								) }
							</Stack>
						) }
					</AdminPanel>
				) : undefined
			}
		>
			{ gone && (
				<div className="admin-app__proposal-gone">
					<Notice.Root intent="info">
						<Notice.Description>{ gone }</Notice.Description>
					</Notice.Root>
				</div>
			) }
			{ screen.total > waiting && (
				<p className="admin-app__proposal-gone">
					{ sprintf(
						/* translators: 1: Number. 2: Number. */
						__(
							'These are the newest %1$d of %2$d changes that wait for a person. The others follow after them.'
						),
						waiting,
						screen.total
					) }
				</p>
			) }
			{ changes.length >= MIN_FOR_SEARCH && (
				<div className="admin-app__changes-search">
					<InputControl
						type="search"
						label={ __( 'Search changes' ) }
						hideLabelFromVision
						placeholder={ __( 'Search changes' ) }
						value={ search }
						onValueChange={ ( value: string ) => {
							setSearch( value );
							setCount( perPage );
						} }
					/>
				</div>
			) }
			{ /* eslint-disable-next-line jsx-a11y/no-static-element-interactions -- For the arrow keys of the titles in it. */ }
			<div
				ref={ listRef }
				className="admin-app__changes-list"
				tabIndex={ -1 }
				onKeyDown={ onKeyDown }
			>
				{ groups.map(
					( [ title, rows ] ) =>
						rows.length > 0 && (
							<section key={ title }>
								<h2>{ title }</h2>
								<ul>{ rows.map( renderRow ) }</ul>
							</section>
						)
				) }
				{ found.length > count && (
					<WCButton
						__next40pxDefaultSize
						className="admin-app__changes-more"
						variant="secondary"
						onClick={ () => setCount( count + perPage ) }
					>
						{ __( 'Show more' ) }
					</WCButton>
				) }
				{ ! found.length && (
					<div className="admin-app__blank">
						<Empty
							title={
								words
									? __( 'No changes found' )
									: __( 'No changes' )
							}
							text={
								words
									? undefined
									: __(
											'When apps or AI work on this site, this is where you see what they did, undo it, and decide about what waits for you.'
										)
							}
						/>
					</div>
				) }
			</div>
			{ isAsking && current && (
				<ConfirmDialog
					title={
						current.isOutdated
							? __( 'Publish over the newer changes?' )
							: __( 'Publish this too?' )
					}
					text={ [
						current.warning,
						current.isOutdated &&
							__(
								'Somebody changed this after the proposal was made. Visitors will see the proposal, and the newer changes are only in the revisions.'
							),
					]
						.filter( Boolean )
						.join( ' ' ) }
					label={ publishLabel }
					isDestructive={ current.isOutdated }
					onConfirm={ () => void decide( 'publish', current ) }
					onClose={ () => setIsAsking( false ) }
				/>
			) }
			{ undoQuestion && (
				<ConfirmDialog
					title={ __( 'Undo this?' ) }
					text={ undoQuestion.text }
					label={ __( 'Undo' ) }
					onConfirm={ () => void undo( undoQuestion.change, true ) }
					onClose={ () => setUndoQuestion( null ) }
				/>
			) }
		</AdminScreen>
	);
}
