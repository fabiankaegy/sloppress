import { Button as WCButton } from '@wordpress/components';
import {
	createInterpolateElement,
	useEffect,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	callFunction,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { Link, Skeleton } from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';
import { getNoTitle } from './parts';
import type { Change, ChangedItem, Changes, Connection } from './types';

/** How many items of one change show. */
const MAX_ITEMS = 5;

const getTexts = (): Record< ChangedItem[ 'action' ], string > => ( {
	/* translators: <title /> is the title of something, such as a page. */
	create: __( 'Added <title />' ),
	/* translators: <title /> is the title of something, such as a page. */
	update: __( 'Changed <title />' ),
	/* translators: <title /> is the title of something, such as a page. */
	trash: __( 'Moved <title /> to the trash' ),
	/* translators: <title /> is the title of something, such as a page. */
	delete: __( 'Deleted <title />' ),
} );

function Item( { item }: { item: ChangedItem } ) {
	const { title, kind, action, url } = item;
	const text = title || [ kind, getNoTitle() ].join( ' ' );
	return createInterpolateElement( getTexts()[ action ], {
		title: url ? (
			<Link href={ url } tone="neutral">
				{ text }
			</Link>
		) : (
			<strong dir="auto">{ text }</strong>
		),
	} );
}

function ChangeRow( {
	change,
	day,
	isBusy,
	onUndo,
}: {
	change: Change;
	day: string;
	isBusy: boolean;
	onUndo: () => void;
} ) {
	const { items, notes, more, time, isUndone, canUndo } = change;
	const shown = items.slice( 0, MAX_ITEMS );
	const rest = more + items.length - shown.length;
	const undone = __( 'Undone' );
	return (
		<li className={ isUndone ? 'is-undone' : undefined }>
			<span className="admin-app__connections-day">{ day }</span>
			<div>
				{ shown.map( ( item, index ) => (
					<p key={ index }>
						<Item item={ item } />
					</p>
				) ) }
				{ rest > 0 && (
					<p>
						{ sprintf(
							/* translators: %s: Number of items. */
							__( 'And %s more' ),
							rest.toLocaleString()
						) }
					</p>
				) }
				{ notes.map( ( note ) => (
					<p key={ note }>{ note }</p>
				) ) }
				<small>{ isUndone ? `${ time } · ${ undone }` : time }</small>
			</div>
			{ canUndo && (
				<WCButton
					className="admin-app__connections-undo"
					variant="tertiary"
					size="small"
					disabled={ isBusy }
					accessibleWhenDisabled
					aria-label={ sprintf(
						/* translators: 1: Title of what was changed. 2: Time. */
						__( 'Undo the change of “%1$s” (%2$s)' ),
						items[ 0 ]?.title || getNoTitle(),
						time
					) }
					onClick={ onUndo }
				>
					{ __( 'Undo' ) }
				</WCButton>
			) }
		</li>
	);
}

/**
 * What an app has changed in the last 30 days, the newest first.
 *
 * @param props
 * @param props.connection The app.
 * @param props.admin      What `useAdminScreen()` returned.
 * @param props.initial    What is in the page already. Otherwise, the first few load now.
 * @param props.moreUrl    The page with all of them, for a list that only has a few.
 */
export function ChangeList( {
	connection: { id, last },
	admin,
	initial,
	moreUrl,
}: {
	connection: Connection;
	admin: AdminScreenState;
	initial?: Changes | null;
	moreUrl?: string;
} ) {
	const number = moreUrl ? 3 : 20;
	const [ loaded, setLoaded ] = useState< Changes | null >( initial ?? null );
	const [ hasFailed, setHasFailed ] = useState( false );
	const [ isLoading, setIsLoading ] = useState( false );
	const [ question, setQuestion ] = useState< {
		change: string;
		titles: string[];
	} | null >( null );

	const load = async ( offset = 0 ) => {
		setHasFailed( false );
		setIsLoading( true );
		try {
			const next = await callFunction< Changes >(
				'connected-apps/changes',
				id,
				offset,
				number
			);
			setLoaded( ( current ) =>
				offset && current
					? {
							...next,
							changes: [ ...current.changes, ...next.changes ],
						}
					: next
			);
		} catch {
			setHasFailed( true );
		}
		setIsLoading( false );
	};
	// It is another one when the app has changed something since.
	const lastText = last && `${ last.text } ${ last.time }`;
	const isInPage = !! initial;
	useEffect( () => {
		if ( lastText && ! isInPage ) {
			void load();
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- The rest is new each time.
	}, [ id, lastText, isInPage ] );

	const undo = ( change: string, isAgreed = false ) =>
		admin.change( async () => {
			const { publishes, isDone, others } = await callFunction< {
				publishes: string[];
				isDone?: boolean;
				others?: { title: string; reason: string }[];
			} >( 'connected-apps/undo', change, isAgreed );
			if ( publishes.length ) {
				setQuestion( { change, titles: publishes } );
				return;
			}
			await load();
			if ( ! isDone ) {
				return __(
					'There was no time for all of it. Undo it again to go on.'
				);
			}
			return others?.length
				? sprintf(
						/* translators: %s: Titles with reasons. */
						__( 'This did not go back: %s' ),
						others
							.map( ( { title, reason } ) =>
								[ title, reason ].filter( Boolean ).join( ': ' )
							)
							.join( ' ' )
					)
				: { content: __( 'Changes undone.' ), isVisible: true };
		}, __( 'The changes could not be undone.' ) );

	if ( hasFailed ) {
		return (
			<p role="alert">
				{ __( 'The changes did not load.' ) }{ ' ' }
				<WCButton variant="link" onClick={ () => void load() }>
					{ __( 'Try again' ) }
				</WCButton>
			</p>
		);
	}
	if ( ! last && ! loaded?.changes.length ) {
		return (
			<p className="admin-app__connections-quiet">
				{ __( 'It changed nothing in the last 30 days.' ) }
			</p>
		);
	}
	if ( ! loaded ) {
		// The last one is known already, so only the ones before it are missing.
		return (
			<div aria-busy="true" className="admin-app__connections-loading">
				<p>{ last?.text }</p>
				<Skeleton />
				<Skeleton />
			</div>
		);
	}
	return (
		<>
			<ol className="admin-app__connections-changes">
				{ loaded.changes.map( ( change, index ) => (
					<ChangeRow
						key={ change.id }
						change={ change }
						day={
							loaded.changes[ index - 1 ]?.day === change.day
								? ''
								: change.day
						}
						isBusy={ admin.isChanging }
						onUndo={ () => void undo( change.id ) }
					/>
				) ) }
			</ol>
			{ moreUrl && (
				<p>
					<Link href={ moreUrl }>{ __( 'See all changes' ) }</Link>
				</p>
			) }
			{ ! moreUrl && loaded.hasMore && (
				<div>
					<WCButton
						variant="secondary"
						__next40pxDefaultSize
						isBusy={ isLoading }
						disabled={ isLoading }
						accessibleWhenDisabled
						onClick={ () => void load( loaded.changes.length ) }
					>
						{ __( 'Show more' ) }
					</WCButton>
				</div>
			) }
			{ question && (
				<ConfirmDialog
					title={ __( 'Undo this, and show it to visitors again?' ) }
					text={ sprintf(
						/* translators: %s: Titles of posts. */
						__( 'Visitors can see this again after it: %s.' ),
						question.titles
							.map( ( title ) => title || getNoTitle() )
							.join( ', ' )
					) }
					label={ __( 'Undo' ) }
					onConfirm={ () => void undo( question.change, true ) }
					onClose={ () => setQuestion( null ) }
				/>
			) }
		</>
	);
}
