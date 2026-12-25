import { Button as WCButton } from '@wordpress/components';
import { DataViews, type Field, type View } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminPanel,
	AdminScreen,
	callFunction,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import { AdminList } from '@wordpress/routes-admin-app/list';
import { Link, Notice, Stack } from '@wordpress/ui';
import { useListAndDetail } from '../../admin-post-list/use-list-and-detail';
import type { FieldDiff, Proposal, ProposalsData } from './types';

const getUrl = ( id: number ) => `index.php?page=proposals&proposal=${ id }`;

const VIEW: View = {
	type: 'list',
	titleField: 'title',
	fields: [ 'about' ],
	perPage: 100,
	page: 1,
};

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
 * What agents want to change for visitors. A person publishes or declines it.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_proposals_screen()` returned.
 */
export function ProposalsScreen( { screen }: { screen: ProposalsData } ) {
	const { proposals, open, isMissing } = screen;
	const admin = useAdminScreen( screen );
	const [ isOpen, setIsOpen ] = useState( !! open );
	const [ view, setView ] = useState( VIEW );
	const [ problem, setProblem ] = useState( '' );
	const current = proposals.find( ( { id } ) => id === open?.id );

	const show = ( id: number ) => {
		setProblem( '' );
		setIsOpen( true );
		if ( id !== open?.id ) {
			void admin.navigate( getUrl( id ) );
		}
		return true;
	};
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
			setIsOpen( false );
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
				id: 'about',
				label: __( 'From' ),
				filterBy: false,
				getValue: ( { item: { app, person, timeAgo } } ) =>
					sprintf(
						/* translators: 1: Name of an app. 2: Name of the person that it works for. 3: Time, such as "5 minutes ago". */
						__( '%1$s for %2$s · %3$s' ),
						app,
						person,
						timeAgo
					),
			},
		],
		[]
	);
	const split = useListAndDetail( {
		isDetailOpen: isOpen,
		isLoading: false,
		getUrl: ( index ) => getUrl( proposals[ index ].id ),
		onIntent: () => {},
		onMove: ( index ) => show( proposals[ index ].id ),
		onEnter: ( index ) => show( proposals[ index ].id ),
	} );

	return (
		<AdminScreen
			admin={ admin }
			width="list"
			panels={
				open && current ? (
					<AdminPanel
						title={ current.title }
						hasPadding
						isOpen={ isOpen }
						onClose={ () => setIsOpen( false ) }
						panelProps={ split.detail }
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
									variant="primary"
									accessibleWhenDisabled
									disabled={
										admin.isChanging || !! open.lockedBy
									}
									onClick={ () =>
										decide( 'publish', current )
									}
								>
									{ __( 'Publish change' ) }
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
							{ current.isOutdated && (
								<Notice.Root intent="warning">
									<Notice.Description>
										{ __(
											'This has changed since the proposal was made. Publishing it also takes back these newer changes. They are at the end.'
										) }
									</Notice.Description>
								</Notice.Root>
							) }
							<p className="admin-app__proposal-links">
								{ open.viewUrl && (
									<Link href={ open.viewUrl } openInNewTab>
										{ __( 'What visitors see now' ) }
									</Link>
								) }
								<Link href={ open.editUrl }>
									{ __( 'Edit it yourself' ) }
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
				) : (
					<AdminPanel
						title={ __( 'Proposal' ) }
						isEmpty
						isOpen={ isMissing }
						onClose={ () => setIsOpen( false ) }
					>
						<Empty
							title={
								isMissing
									? __( 'This proposal is gone' )
									: __( 'Nothing to decide' )
							}
							text={
								isMissing
									? __(
											'Somebody has decided about it, or it is about something that you can not publish.'
										)
									: undefined
							}
						/>
					</AdminPanel>
				)
			}
		>
			<div { ...split.list } className="admin-app__list">
				<AdminList
					data={ proposals }
					fields={ fields }
					view={ view }
					onChangeView={ setView }
					paginationInfo={ {
						totalItems: proposals.length,
						totalPages: 1,
					} }
					defaultLayouts={ { list: {} } }
					getItemId={ ( { id } ) => String( id ) }
					selection={ open ? [ String( open.id ) ] : [] }
					onChangeSelection={ ( [ id ] ) =>
						id && show( Number( id ) )
					}
					emptyTitle={ __( 'No proposals' ) }
					emptyText={ __(
						'When an agent may only propose changes to what visitors see, they wait here for a person.'
					) }
				>
					<DataViews.Layout />
				</AdminList>
			</div>
		</AdminScreen>
	);
}
