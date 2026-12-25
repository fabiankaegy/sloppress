import { Button as WCButton } from '@wordpress/components';
import {
	DataViews,
	filterSortAndPaginate,
	type Action,
	type Field,
	type View,
} from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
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
import type { FieldDiff, Proposal, ProposalsData } from './types';

/** The markup. The page with the changes is in the editor. */
const getMarkupUrl = ( id: number ) =>
	`index.php?page=proposals&view=markup&proposal=${ id }`;

const getOpenUrl = ( { id, editorUrl }: Proposal ) =>
	editorUrl || getMarkupUrl( id );

const VIEW: View = {
	type: 'table',
	titleField: 'title',
	descriptionField: 'reason',
	fields: [ 'from', 'time', 'state' ],
	perPage: 100,
	page: 1,
	layout: { enableMoving: false },
};

function getQuestionTitle( { isOutdated, isRemoved }: Proposal ) {
	if ( isOutdated ) {
		return __( 'Publish over the newer changes?' );
	}
	return isRemoved
		? __( 'Publish without this code?' )
		: __( 'Publish this code?' );
}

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

/**
 * What agents want to change for visitors. A proposal opens in the editor, and here with its markup.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_proposals_screen()` returned.
 */
export function ProposalsScreen( { screen }: { screen: ProposalsData } ) {
	const { proposals, open, isMissing } = screen;
	const admin = useAdminScreen( screen );
	const [ view, setView ] = useState( VIEW );
	const [ problem, setProblem ] = useState( '' );
	const [ isAsking, setIsAsking ] = useState( false );
	const current = proposals.find( ( { id } ) => id === open?.id );

	const close = () => void admin.navigate( 'index.php?page=proposals' );
	const decide = ( action: 'publish' | 'decline', { title }: Proposal ) =>
		admin.change( async () => {
			setProblem( '' );
			const { error } = await callFunction< { error: string } >(
				`proposals/${ action }`,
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
		}, __( 'That did not work. Nothing changed.' ) );

	const fields = useMemo(
		(): Field< Proposal >[] => [
			{ id: 'title', label: __( 'Title' ), filterBy: false },
			{
				id: 'reason',
				label: __( 'Reason' ),
				filterBy: false,
				enableSorting: false,
			},
			{
				id: 'from',
				label: __( 'From' ),
				filterBy: false,
				getValue: ( { item: { app, person } } ) =>
					sprintf(
						/* translators: 1: Name of an app. 2: Name of the person that it works for. */
						__( '%1$s for %2$s' ),
						app,
						person
					),
			},
			{
				id: 'time',
				label: __( 'Proposed' ),
				filterBy: false,
				enableSorting: false,
				getValue: ( { item: { timeAgo } } ) => timeAgo,
			},
			{
				id: 'state',
				label: __( 'To check' ),
				filterBy: false,
				getValue: ( { item: { isOutdated, note } } ) =>
					[ note, isOutdated && __( 'Page has changed' ) ]
						.filter( Boolean )
						.join( ' · ' ),
			},
		],
		[]
	);
	const actions = useMemo(
		(): Action< Proposal >[] => [
			{
				id: 'open',
				label: __( 'Look at it' ),
				isPrimary: true,
				callback: ( [ item ] ) =>
					window.location.assign( getOpenUrl( item ) ),
			},
			{
				id: 'markup',
				label: __( 'Show the markup' ),
				isEligible: ( { editorUrl } ) => !! editorUrl,
				callback: ( [ { id } ] ) =>
					void admin.navigate( getMarkupUrl( id ) ),
			},
		],
		[ admin ]
	);
	const { data: shown, paginationInfo } = useMemo(
		() => filterSortAndPaginate( proposals, view, fields ),
		[ proposals, view, fields ]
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
										admin.isChanging || !! open.lockedBy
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
							{ current.reason && (
								<p className="admin-app__proposal-reason">
									{ current.reason }
								</p>
							) }
							<p className="admin-app__proposal-links">
								{ open.viewUrl && (
									<Link href={ open.viewUrl } openInNewTab>
										{ __( 'What visitors see now' ) }
									</Link>
								) }
								<Link
									href={ current.editorUrl || open.editUrl }
								>
									{ current.editorUrl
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
			{ isMissing && (
				<div className="admin-app__proposal-gone">
					<Notice.Root intent="info">
						<Notice.Description>
							{ __(
								'This proposal is gone. Somebody has decided about it, or it is about something that you can not publish.'
							) }
						</Notice.Description>
					</Notice.Root>
				</div>
			) }
			<div className="admin-app__list">
				<AdminList
					data={ shown }
					fields={ fields }
					view={ view }
					onChangeView={ setView }
					actions={ actions }
					paginationInfo={ paginationInfo }
					defaultLayouts={ { table: {} } }
					getItemId={ ( { id } ) => String( id ) }
					renderItemLink={ ( { item, children, ...props } ) => (
						<a { ...props } href={ getOpenUrl( item ) }>
							{ children }
						</a>
					) }
					phoneFields={ () => [ 'from', 'time' ] }
					emptyTitle={ __( 'No proposals' ) }
					emptyText={ __(
						'When an app or an AI may only propose changes to what visitors see, they wait here for a person.'
					) }
				>
					<DataViews.Layout />
				</AdminList>
			</div>
			{ isAsking && current && (
				<ConfirmDialog
					title={ getQuestionTitle( current ) }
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
		</AdminScreen>
	);
}
