import { Button as WCButton } from '@wordpress/components';
import {
	filterSortAndPaginate,
	type Action,
	type Field,
	type View,
} from '@wordpress/dataviews';
import {
	createContext,
	useCallback,
	useContext,
	useMemo,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminPanel,
	AdminScreen,
	callFunction,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { AdminList } from '@wordpress/routes-admin-app/list';
import { Link, Notice, Stack } from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';
import type { Change, ChangesData, FieldDiff, UndoAnswer } from './types';

/** The markup. The page with the changes is in the editor. */
const getMarkupUrl = ( { proposal }: Change ) =>
	`index.php?page=changes&view=markup&proposal=${ proposal }`;

const getOpenUrl = ( change: Change ) =>
	change.url || ( change.isWaiting ? getMarkupUrl( change ) : '' );

const VIEW: View = {
	type: 'table',
	titleField: 'title',
	descriptionField: 'reason',
	fields: [ 'from', 'time', 'state', 'do' ],
	groupBy: { field: 'section', direction: 'desc', showLabel: false },
	perPage: 50,
	page: 1,
	layout: { enableMoving: false },
};

const FromField = ( { item: { from } }: { item: Change } ) => (
	<span className="admin-app__change-from">{ from }</span>
);

const TimeField = ( { item: { timeAgo } }: { item: Change } ) => (
	<span className="admin-app__change-time">{ timeAgo }</span>
);

/** What to do next, always in view. The menu of the row has it, too. */
const DoContext = createContext< ( change: Change ) => void >( () => {} );

function DoField( { item }: { item: Change } ) {
	const undo = useContext( DoContext );
	const props = {
		className: 'admin-app__change-next',
		size: 'compact',
		variant: 'secondary',
	} as const;
	if ( item.isWaiting ) {
		return (
			<WCButton
				{ ...props }
				__next40pxDefaultSize
				href={ getOpenUrl( item ) }
				aria-label={ sprintf(
					/* translators: %s: Title of a post. */
					__( 'Review the change to “%s”' ),
					item.title
				) }
			>
				{ __( 'Review' ) }
			</WCButton>
		);
	}
	return item.undo.length > 0 ? (
		<WCButton
			{ ...props }
			__next40pxDefaultSize
			onClick={ () => undo( item ) }
			aria-label={ sprintf(
				/* translators: %s: Title of a post. */
				__( 'Undo the change to “%s”' ),
				item.title
			) }
		>
			{ __( 'Undo' ) }
		</WCButton>
	) : null;
}

const ReasonField = ( { item: { reason } }: { item: Change } ) =>
	reason ? (
		<span className="admin-app__title-detail admin-app__change-reason">
			{ reason }
		</span>
	) : null;

/**
 * The differences, field by field. They are the same tables as on the screen for revisions.
 *
 * @param props
 * @param props.fields The fields.
 */
function Differences( { fields }: { fields: FieldDiff[] } ) {
	return (
		<div className="admin-app__revision-diff">
			{ fields.map( ( { id, name, diff } ) => (
				<section key={ id }>
					<h2>{ name }</h2>
					<div dangerouslySetInnerHTML={ { __html: diff } } />
				</section>
			) ) }
		</div>
	);
}

/** What had the focus is gone after a decision. */
const focusList = () =>
	window.setTimeout( () => {
		const list = document.querySelector< HTMLElement >(
			'.admin-app__changes-list'
		);
		if (
			list &&
			list.ownerDocument.activeElement === list.ownerDocument.body
		) {
			list.focus();
		}
	} );

/**
 * What apps and AI want to change, and what they have changed. A proposal opens in the editor, and here with its markup.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_changes_screen()` returned.
 */
export function ChangesScreen( { screen }: { screen: ChangesData } ) {
	const { changes, open, gone } = screen;
	const admin = useAdminScreen( screen );
	const [ view, setView ] = useState( VIEW );
	const [ problem, setProblem ] = useState( '' );
	const [ isAsking, setIsAsking ] = useState( false );
	const [ undoQuestion, setUndoQuestion ] = useState< {
		change: Change;
		text: string;
	} | null >( null );
	const current = changes.find( ( { proposal } ) => proposal === open?.id );

	const close = () =>
		void Promise.resolve( admin.navigate( 'index.php?page=changes' ) ).then(
			focusList
		);
	const waiting = changes.filter( ( { isWaiting } ) => isWaiting ).length;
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
	const { change: changeScreen } = admin;
	const undo = useCallback(
		( change: Change, isConfirmed = false ) =>
			changeScreen( async () => {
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
			}, __( 'That did not work. Look at the page before you try again.' ) ),
		[ changeScreen ]
	);

	const fields = useMemo(
		(): Field< Change >[] => [
			{
				id: 'section',
				label: __( 'What to do' ),
				filterBy: false,
				getValue: ( { item: { isWaiting } } ) =>
					isWaiting ? __( 'Waiting for a person' ) : __( 'Done' ),
			},
			{
				id: 'title',
				label: __( 'Title' ),
				filterBy: false,
				enableGlobalSearch: true,
			},
			{
				id: 'reason',
				label: __( 'Reason' ),
				filterBy: false,
				enableSorting: false,
				render: ReasonField,
			},
			{
				id: 'from',
				label: __( 'From' ),
				filterBy: false,
				enableGlobalSearch: true,
				render: FromField,
			},
			{
				id: 'time',
				label: __( 'When' ),
				filterBy: false,
				enableSorting: false,
				getValue: ( { item: { timeAgo } } ) => timeAgo,
				render: TimeField,
			},
			{
				id: 'state',
				label: __( 'What to know' ),
				filterBy: false,
				enableSorting: false,
			},
			{
				id: 'do',
				label: __( 'Next step' ),
				filterBy: false,
				enableSorting: false,
				render: DoField,
			},
		],
		[]
	);
	const actions = useMemo(
		(): Action< Change >[] => [
			{
				id: 'open',
				label: __( 'Review' ),
				isEligible: ( { isWaiting } ) => isWaiting,
				callback: ( [ item ] ) =>
					window.location.assign( getOpenUrl( item ) ),
			},
			{
				id: 'markup',
				label: __( 'Show the markup' ),
				isEligible: ( { isWaiting, url } ) => isWaiting && !! url,
				callback: ( [ item ] ) =>
					void admin.navigate( getMarkupUrl( item ) ),
			},
			{
				id: 'undo',
				label: __( 'Undo' ),
				isEligible: ( item ) => item.undo.length > 0,
				callback: ( [ item ] ) => void undo( item ),
			},
		],
		[ admin, undo ]
	);
	const { data: shown, paginationInfo } = useMemo(
		() =>
			// They come in groups, so the order stays the one of PHP.
			filterSortAndPaginate(
				changes,
				{ ...view, groupBy: undefined },
				fields
			),
		[ changes, view, fields ]
	);

	return (
		<AdminScreen
			admin={ admin }
			panels={
				open && current ? (
					<AdminPanel
						title={ current.title }
						hasPadding
						isOpen
						canClose
						onClose={ close }
						footer={
							<>
								<WCButton
									__next40pxDefaultSize
									variant="tertiary"
									isDestructive
									accessibleWhenDisabled
									disabled={ admin.isChanging }
									onClick={ () =>
										decide( 'decline', current )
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
										current.isOutdated || current.warning
											? setIsAsking( true )
											: decide( 'publish', current )
									}
								>
									{ current.isOutdated
										? __( 'Publish anyway' )
										: __( 'Publish change' ) }
								</WCButton>
							</>
						}
					>
						<Stack direction="column" gap="2xl">
							{ ( problem || open.lockedBy ) && (
								<Notice.Root intent="error">
									<Notice.Description>
										{ problem ||
											sprintf(
												/* translators: %s: Name of a person. */
												__(
													'%s has this open in the editor, and would overwrite the change with the next save. You can publish it after that.'
												),
												open.lockedBy
											) }
									</Notice.Description>
								</Notice.Root>
							) }
							{ current.obstacle && (
								<Notice.Root intent="warning">
									<Notice.Description>
										{ current.obstacle }
									</Notice.Description>
								</Notice.Root>
							) }
							{ current.warning && (
								<Notice.Root intent="warning">
									<Notice.Description>
										{ current.warning }
									</Notice.Description>
								</Notice.Root>
							) }
							{ current.isOutdated && (
								<Notice.Root intent="warning">
									<Notice.Description>
										{ __(
											'This has changed since the proposal was made. Publishing it also takes back these newer changes. They are at the end.'
										) }
									</Notice.Description>
								</Notice.Root>
							) }
							{ open.others && <p>{ open.others }</p> }
							{ current.reason && (
								<p className="admin-app__proposal-reason">
									{ `${ current.from }: ${ current.reason }` }
								</p>
							) }
							<p className="admin-app__proposal-links">
								{ open.viewUrl && (
									<Link href={ open.viewUrl } openInNewTab>
										{ __( 'What visitors see now' ) }
									</Link>
								) }
								<Link href={ current.url || open.editUrl }>
									{ current.url
										? __( 'Show the changes on the page' )
										: __( 'Edit it yourself' ) }
								</Link>
							</p>
							{ open.changes.length > 0 ? (
								<Differences fields={ open.changes } />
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
									<Differences fields={ open.since } />
								</section>
							) }
						</Stack>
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
			<div
				className="admin-app__list admin-app__changes-list"
				tabIndex={ -1 }
			>
				<DoContext.Provider value={ undo }>
					<AdminList
						data={ shown }
						fields={ fields }
						view={ view }
						onChangeView={ setView }
						actions={ actions }
						paginationInfo={ paginationInfo }
						defaultLayouts={ { table: {} } }
						getItemId={ ( { id } ) => id }
						renderItemLink={ ( { item, children, ...props } ) =>
							getOpenUrl( item ) ? (
								<a { ...props } href={ getOpenUrl( item ) }>
									{ children }
								</a>
							) : (
								<span className={ props.className }>
									{ children }
								</span>
							)
						}
						phoneFields={ () => [ 'from', 'time', 'do' ] }
						emptyTitle={ __( 'No changes' ) }
						emptyText={ __(
							'When apps or AI work on this site, this is where you see what they did, undo it, and decide about what waits for you.'
						) }
						searchLabel={ __( 'Search changes' ) }
						itemWords={ [
							/* translators: %s: Number of changes. */
							__( '%s change' ),
							/* translators: %s: Number of changes. */
							__( '%s changes' ),
						] }
					/>
				</DoContext.Provider>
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
					label={
						current.isOutdated
							? __( 'Publish anyway' )
							: __( 'Publish change' )
					}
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
