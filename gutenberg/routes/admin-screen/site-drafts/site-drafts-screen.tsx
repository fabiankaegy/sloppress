'use client';

import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem as WCMenuItem,
	Modal,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { border, check, moreVertical } from '@wordpress/icons';
import {
	AdminPanel,
	AdminScreen,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Badge, InputControl, Notice } from '@wordpress/ui';
import { ActionDialog } from '../action-dialog';
import { ConfirmDialog } from '../confirm-dialog';
import { TitleMenu } from '../title-menu';
import { Comparison } from './comparison';
import { ConflictChoice } from './conflict';
import type { Action, Draft, Item, SiteDraftsData } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

type Run = (
	action: Action,
	args?: Record< string, string | number >
) => Promise< void >;

/**
 * Asks when to publish.
 *
 * @param props
 * @param props.onClose Closes the dialog.
 * @param props.run     Runs an action.
 */
function ScheduleDialog( { onClose, run }: { onClose: () => void; run: Run } ) {
	const [ date, setDate ] = useState( '' );
	return (
		<Modal
			title={ __( 'Publish later' ) }
			size="small"
			onRequestClose={ onClose }
		>
			<ActionDialog
				label={ __( 'Schedule' ) }
				isDisabled={ ! date }
				closeModal={ onClose }
				onConfirm={ () => run( 'schedule', { date } ) }
			>
				<InputControl
					type="datetime-local"
					label={ __( 'Date and time' ) }
					description={ __(
						'In the time zone of the site. If something does not fit to the live site by then, nothing is published and you get a notification.'
					) }
					value={ date }
					onValueChange={ setDate }
				/>
			</ActionDialog>
		</Modal>
	);
}

/**
 * The name of the site draft, which opens the list of all.
 *
 * @param props
 * @param props.draft  The one that is open.
 * @param props.drafts All of them.
 */
function DraftSwitcher( {
	draft,
	drafts,
}: {
	draft: Draft;
	drafts: SiteDraftsData[ 'drafts' ];
} ) {
	const renderGroup = ( label: string, isOpen: boolean ) => {
		const group = drafts.filter( ( item ) => item.isOpen === isOpen );
		return (
			group.length > 0 && (
				<MenuGroup label={ label }>
					{ group.map( ( { id, title, url, state } ) => (
						<WCMenuItem
							key={ id }
							href={ url }
							icon={ id === draft.id ? check : undefined }
							info={ state ?? undefined }
						>
							{ title }
						</WCMenuItem>
					) ) }
				</MenuGroup>
			)
		);
	};
	return (
		<TitleMenu
			title={ draft.title }
			label={ sprintf(
				/* translators: %s: Name of a site draft. */
				__( 'Site draft: %s' ),
				draft.title
			) }
		>
			{ () => (
				<>
					{ renderGroup( __( 'Not published' ), true ) }
					{ renderGroup( __( 'Published' ), false ) }
				</>
			) }
		</TitleMenu>
	);
}

/**
 * Reviews and publishes a site draft.
 *
 * @param props
 * @param props.screen    The data of the screen.
 * @param props.runAction The server function.
 */
export function SiteDraftsScreen( {
	screen,
	runAction,
}: {
	screen: SiteDraftsData;
	runAction: typeof import( './actions' ).runAction;
} ) {
	const admin = useAdminScreen( screen );
	const { draft, drafts, nonce } = screen;
	const [ itemId, setItemId ] = useState( draft?.items[ 0 ]?.id );
	const [ isPanelOpen, setIsPanelOpen ] = useState( false );
	const [ view, setView ] = useState< 'after' | 'before' >( 'after' );
	const [ dialog, setDialog ] = useState< 'schedule' | 'delete' | null >(
		null
	);
	const hintRef = useRef< string >( undefined );
	const [ hasMarks, setHasMarks ] = useState( true );

	if ( ! draft ) {
		return (
			<AdminScreen admin={ admin }>
				<p className="admin-app__site-draft-empty">
					{ __(
						'Nothing is waiting. To start a site draft, edit a page and open the menu next to “Save”.'
					) }
				</p>
			</AdminScreen>
		);
	}

	const { items, conflicts, isOpen, isScheduled, state, link } = draft;
	const item = items.find( ( { id } ) => id === itemId ) ?? items[ 0 ];
	const conflict = conflicts.find( ( { postId } ) => postId === item?.id );
	const run: Run = async ( action, args ) => {
		if ( hintRef.current ) {
			admin.removeMessage( hintRef.current );
		}
		return admin.change( async () => {
			const { message, error } = await runAction(
				nonce,
				draft.id,
				action,
				args
			);
			if ( error || action !== 'publish' ) {
				return error ?? message;
			}
			return {
				content: message!,
				actions: [
					{ label: __( 'Undo' ), onClick: () => run( 'undo' ) },
				],
			};
		} );
	};
	const publish = () => {
		const first = items.find( ( { id } ) =>
			conflicts.some( ( { postId } ) => postId === id )
		);
		if ( first ) {
			open( first );
			hintRef.current = admin.showMessage(
				__( 'Choose a version of this first. Then you can publish.' )
			);
			return;
		}
		run( 'publish' );
	};
	const open = ( { id }: Item ) => {
		setItemId( id );
		setIsPanelOpen( true );
		replaceAddress(
			`index.php?page=site-drafts&draft=${ draft.id }&item=${ id }`
		);
	};

	return (
		<AdminScreen
			admin={ admin }
			width="list"
			title={ <DraftSwitcher draft={ draft } drafts={ drafts } /> }
			actions={ [
				...( isOpen && draft.canPublish
					? [
							{
								id: 'publish',
								label: __( 'Publish' ),
								isPrimary: true,
								variant: 'primary' as const,
								disabled: ! items.length,
								onClick: publish,
							},
						]
					: [] ),
				...( ! isOpen
					? [
							{
								id: 'view',
								label: __( 'View site' ),
								isPrimary: true,
								onClick: () =>
									window.location.assign( draft.siteUrl ),
							},
						]
					: [] ),
				...( draft.canUndo && draft.canPublish
					? [
							{
								id: 'undo',
								label: __( 'Undo' ),
								isPrimary: true,
								onClick: () => run( 'undo' ),
							},
						]
					: [] ),
			] }
			menu={
				isOpen && (
					<DropdownMenu
						icon={ moreVertical }
						label={ __( 'More' ) }
						toggleProps={ { size: 'compact' } }
					>
						{ ( { onClose } ) => (
							<>
								<MenuGroup>
									{ draft.canPublish && (
										<WCMenuItem
											onClick={ () => {
												if ( isScheduled ) {
													run( 'unschedule' );
												} else {
													setDialog( 'schedule' );
												}
												onClose();
											} }
										>
											{ isScheduled
												? __( 'Cancel the schedule' )
												: __( 'Publish later…' ) }
										</WCMenuItem>
									) }
									<WCMenuItem
										info={ __(
											'Everyone with it sees the site like this.'
										) }
										onClick={ async () => {
											await window.navigator.clipboard.writeText(
												link!
											);
											admin.showMessage(
												__( 'Link copied.' )
											);
											onClose();
										} }
									>
										{ __( 'Copy link' ) }
									</WCMenuItem>
								</MenuGroup>
								<MenuGroup>
									<WCMenuItem
										isDestructive
										onClick={ () => {
											setDialog( 'delete' );
											onClose();
										} }
									>
										{ __( 'Delete site draft…' ) }
									</WCMenuItem>
								</MenuGroup>
							</>
						) }
					</DropdownMenu>
				)
			}
			panels={
				item && (
					<AdminPanel
						title={ item.title }
						isOpen={ isPanelOpen }
						onClose={ () => setIsPanelOpen( false ) }
						actions={
							<div className="admin-app__preview-actions">
								{ item.editUrl && (
									<WCButton
										size="compact"
										variant="tertiary"
										href={ item.editUrl }
									>
										{ __( 'Edit' ) }
									</WCButton>
								) }
								{ ! conflict && item.before && (
									<WCButton
										size="compact"
										icon={ border }
										isPressed={ hasMarks }
										label={ __( 'Mark the changes' ) }
										onClick={ () =>
											setHasMarks( ! hasMarks )
										}
									/>
								) }
								{ ! conflict && item.before && (
									<ToggleGroupControl
										label={ __( 'Version' ) }
										hideLabelFromVision
										isAdaptiveWidth
										value={ view }
										onChange={ ( value ) =>
											setView( value as typeof view )
										}
									>
										<ToggleGroupControlOption
											value="before"
											label={ __( 'Before' ) }
										/>
										<ToggleGroupControlOption
											value="after"
											label={ __( 'After' ) }
										/>
									</ToggleGroupControl>
								) }
							</div>
						}
					>
						{ conflict ? (
							<div className="admin-app__site-draft-conflicts">
								<Notice.Root intent="warning">
									<Notice.Title>
										{ __(
											'This also changed on the live site. Which version do you want?'
										) }
									</Notice.Title>
								</Notice.Root>
								<ConflictChoice
									key={ conflict.id }
									conflict={ conflict }
									editUrl={ item.editUrl }
									onChoose={ ( version, text ) =>
										run( 'resolve', {
											postId: item.id,
											conflictId: conflict.id,
											version,
											...( text !== undefined && {
												text,
											} ),
										} )
									}
								/>
							</div>
						) : (
							<Comparison
								key={ item.after }
								item={ item }
								version={ view }
								hasMarks={ hasMarks }
							/>
						) }
					</AdminPanel>
				)
			}
		>
			<p className="admin-app__site-draft-state">
				{ state ??
					sprintf(
						/* translators: %d: Number of changes. */
						_n(
							'%d change, not published',
							'%d changes, not published',
							items.length
						),
						items.length
					) }
				{ conflicts.length > 0 && (
					<strong>
						{ sprintf(
							/* translators: %d: Number of things that also changed on the live site. */
							_n(
								'Choose a version of %d change before you publish.',
								'Choose a version of %d changes before you publish.',
								conflicts.length
							),
							conflicts.length
						) }
					</strong>
				) }
			</p>
			<ul className="admin-app__site-draft-items">
				{ items.map( ( entry ) => (
					<li
						key={ entry.id }
						className={
							entry.id === item?.id ? 'is-selected' : undefined
						}
					>
						<button
							type="button"
							aria-current={ entry.id === item?.id || undefined }
							onClick={ () => open( entry ) }
						>
							<strong>{ entry.title }</strong>{ ' ' }
							{ entry.oldTitle && (
								<span>
									{ sprintf(
										/* translators: %s: Title of a page. */
										__( 'Before: %s' ),
										entry.oldTitle
									) }
								</span>
							) }
							<span>
								{ `${ entry.type } · ${ entry.changes.join(
									', '
								) }` }
							</span>
							{ conflicts.some(
								( { postId } ) => postId === entry.id
							) && (
								<Badge intent="medium">
									{ __( 'Also changed live' ) }
								</Badge>
							) }
						</button>
						{ isOpen && (
							<DropdownMenu
								icon={ moreVertical }
								label={ sprintf(
									/* translators: %s: Title of a page. */
									__( 'Actions for %s' ),
									entry.title
								) }
								toggleProps={ { size: 'compact' } }
							>
								{ ( { onClose } ) => (
									<MenuGroup>
										<WCMenuItem
											onClick={ () => {
												run( 'remove', {
													postId: entry.id,
												} );
												onClose();
											} }
										>
											{ __(
												'Take out of the site draft'
											) }
										</WCMenuItem>
									</MenuGroup>
								) }
							</DropdownMenu>
						) }
					</li>
				) ) }
			</ul>
			{ dialog === 'schedule' && (
				<ScheduleDialog
					run={ run }
					onClose={ () => setDialog( null ) }
				/>
			) }
			{ dialog === 'delete' && (
				<ConfirmDialog
					title={ __( 'Delete site draft' ) }
					text={ __(
						'Its changes are gone then. The live site stays as it is.'
					) }
					onClose={ () => setDialog( null ) }
					onConfirm={ () => run( 'delete' ) }
				/>
			) }
		</AdminScreen>
	);
}
