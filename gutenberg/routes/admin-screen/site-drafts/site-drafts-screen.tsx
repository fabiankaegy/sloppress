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
import { useEvent } from '@wordpress/compose';
import { useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { check, moreVertical } from '@wordpress/icons';
import {
	AdminPanel,
	AdminScreen,
	inOrder,
	replaceAddress,
	useAdminScreen,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { InputControl, Notice, SwitchControl } from '@wordpress/ui';
// eslint-disable-next-line @typescript-eslint/no-restricted-imports -- `@wordpress/element` does not have it yet.
import { useOptimistic } from 'react';
import { ActionDialog } from '../action-dialog';
import { ConfirmDialog } from '../confirm-dialog';
import { TitleMenu } from '../title-menu';
import { Comparison } from './comparison';
import { ConflictChoice } from './conflict';
import { DraftItem } from './draft-item';
import type {
	Action,
	Decision,
	Draft,
	Item,
	Part,
	SiteDraftsData,
} from './types';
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
	if ( ! screen.draft ) {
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
	return (
		<Review
			key={ screen.draft.id }
			admin={ admin }
			screen={ screen }
			draft={ screen.draft }
			runAction={ runAction }
		/>
	);
}

/**
 * The review of one site draft.
 *
 * @param props
 * @param props.admin     The state of the screen.
 * @param props.screen    The data of the screen.
 * @param props.draft     The site draft.
 * @param props.runAction The server function.
 */
function Review( {
	admin,
	screen: { drafts, nonce },
	draft,
	runAction,
}: {
	admin: AdminScreenState;
	screen: SiteDraftsData;
	draft: Draft;
	runAction: typeof import( './actions' ).runAction;
} ) {
	const [ itemId, setItemId ] = useState( draft.items[ 0 ]?.id );
	const [ isPanelOpen, setIsPanelOpen ] = useState( false );
	const [ view, setView ] = useState< 'after' | 'before' >( 'after' );
	const [ dialog, setDialog ] = useState< 'schedule' | 'delete' | null >(
		null
	);
	const hintRef = useRef< string >( undefined );
	const [ hasMarks, setHasMarks ] = useState( true );
	const [ active, setActive ] = useState< {
		postId: number;
		id: string;
		mark: string;
		count: number;
	} >();
	const [ isRejecting, setIsRejecting ] = useState( false );
	// The decision shows before the server knows it.
	const [ shownItems, showDecision ] = useOptimistic(
		draft.items,
		(
			all: Item[],
			{ postId, partId, state, reason }: Decision & { postId: number }
		) =>
			all.map( ( entry ) =>
				entry.id === postId
					? {
							...entry,
							parts: entry.parts.map( ( part ) =>
								partId === undefined || part.id === partId
									? {
											...part,
											state: state || null,
											reason: reason || null,
										}
									: part
							),
						}
					: entry
			)
	);

	const items = shownItems;
	const { conflicts, isOpen, isScheduled, state, link } = draft;
	const item = items.find( ( { id } ) => id === itemId ) ?? items[ 0 ];
	const conflict = conflicts.find( ( { postId } ) => postId === item?.id );
	const run: Run = async ( action, args ) => {
		if ( hintRef.current ) {
			admin.removeMessage( hintRef.current );
		}
		return admin.change( async () => {
			const { message, error } = await inOrder( () =>
				runAction( nonce, draft.id, action, args )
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
	const showPart = ( postId: number, { id, mark, kind }: Part ) => {
		setItemId( postId );
		setIsRejecting( false );
		// What is removed is only there before.
		setView( kind === 'removed' ? 'before' : 'after' );
		setActive( ( last ) => ( {
			postId,
			id,
			mark,
			count: ( last?.count ?? 0 ) + 1,
		} ) );
	};
	const focusPart = ( { postId, part }: { postId: number; part: Part } ) => {
		showPart( postId, part );
		document
			.querySelector< HTMLElement >(
				`[data-part="${ postId }-${ part.id }"]`
			)
			// The row scrolls into view on its own.
			?.focus( { preventScroll: true } );
	};
	// Two pages can have the same change, so the ID of the part is not enough.
	const allParts = items.flatMap( ( { id: postId, parts: list } ) =>
		list.map( ( part ) => ( { postId, part } ) )
	);
	const findPart = ( postId: number, partId?: string ) =>
		allParts.findIndex(
			( entry ) => entry.postId === postId && entry.part.id === partId
		);
	const onShow = useEvent(
		( postId: number, part: Part, isOnPhone?: boolean ) => {
			showPart( postId, part );
			if ( isOnPhone ) {
				setIsPanelOpen( true );
			}
		}
	);
	const onDecide = useEvent( ( postId: number, decision: Decision ) => {
		setIsRejecting( false );
		const index = findPart( postId, decision.partId );
		if ( decision.state && index !== -1 ) {
			// The next open one, also from the start again.
			const next = [
				...allParts.slice( index + 1 ),
				...allParts.slice( 0, index ),
			].find( ( { part } ) => ! part.state );
			focusPart( next ?? allParts[ index ] );
		}
		admin.change( async () => {
			showDecision( { postId, ...decision } );
			const { error } = await inOrder( () =>
				runAction( nonce, draft.id, 'decide', {
					postId,
					...decision,
				} )
			);
			return error;
		} );
	} );
	const onKeyDown = useEvent(
		( event: React.KeyboardEvent, postId: number, part: Part ) => {
			if ( event.metaKey || event.ctrlKey || event.altKey ) {
				return;
			}
			const move = { ArrowDown: 1, ArrowUp: -1 }[ event.key ];
			const key = event.key.toLowerCase();
			if ( move ) {
				event.preventDefault();
				const next = allParts[ findPart( postId, part.id ) + move ];
				if ( next ) {
					focusPart( next );
				}
			} else if ( ! draft.isPending || ! draft.canPublish ) {
				// Someone who can not decide can still look at all of them.
			} else if ( key === 'a' ) {
				event.preventDefault();
				onDecide( postId, {
					partId: part.id,
					state: part.state === 'accepted' ? '' : 'accepted',
				} );
			} else if ( key === 'r' ) {
				event.preventDefault();
				if ( part.state === 'rejected' ) {
					onDecide( postId, { partId: part.id, state: '' } );
				} else {
					showPart( postId, part );
					setIsRejecting( true );
				}
			}
		}
	);
	const parts = items.flatMap( ( entry ) => entry.parts );
	const acceptedCount = parts.filter(
		( { state: decision } ) => decision === 'accepted'
	).length;
	const rejectedCount = parts.filter(
		( { state: decision } ) => decision === 'rejected'
	).length;
	const open = useEvent( ( { id }: Item ) => {
		setItemId( id );
		setActive( undefined );
		setIsPanelOpen( true );
		replaceAddress(
			`index.php?page=site-drafts&draft=${ draft.id }&item=${ id }`
		);
	} );
	const onRemove = useEvent( ( postId: number ) =>
		run( 'remove', { postId } )
	);
	const handlers = useMemo(
		() => ( {
			onOpen: open,
			onRemove,
			onShow,
			onDecide,
			onKeyDown,
			setIsRejecting,
		} ),
		[ open, onRemove, onShow, onDecide, onKeyDown ]
	);

	return (
		<AdminScreen
			admin={ admin }
			width="list"
			title={ <DraftSwitcher draft={ draft } drafts={ drafts } /> }
			actions={ [
				...( isOpen && ! draft.isPending && ! draft.canPublish
					? [
							{
								id: 'suggest',
								label: __( 'Suggest' ),
								isPrimary: true,
								variant: 'primary' as const,
								disabled: ! items.length,
								onClick: () => run( 'suggest' ),
							},
						]
					: [] ),
				...( isOpen && ! draft.isPending && draft.canPublish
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
									{ draft.canPublish && ! draft.isPending && (
										<WCMenuItem
											info={ __(
												'Someone else accepts or rejects each change.'
											) }
											onClick={ () => {
												run( 'suggest' );
												onClose();
											} }
										>
											{ __( 'Suggest to others' ) }
										</WCMenuItem>
									) }
									{ draft.canPublish && ! draft.isPending && (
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
									<SwitchControl
										label={ __( 'Changes' ) }
										checked={ hasMarks }
										onCheckedChange={ setHasMarks }
									/>
								) }
								{ ! conflict && item.before && (
									<ToggleGroupControl
										className="admin-app__site-draft-versions"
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
								active={
									active?.postId === item.id
										? active
										: undefined
								}
							/>
						) }
					</AdminPanel>
				)
			}
		>
			<p className="admin-app__site-draft-state">
				{ draft.isPending
					? sprintf(
							/* translators: %s: Name of a person, or of an app and a person. */
							__( 'Suggested by %s' ),
							draft.author
						)
					: ( state ??
						sprintf(
							/* translators: %d: Number of changes. */
							_n(
								'%d change, not published',
								'%d changes, not published',
								items.length
							),
							items.length
						) ) }
				{ draft.isPending && (
					<span aria-live="polite">
						{ sprintf(
							/* translators: 1: Number of accepted changes. 2: Number of rejected ones. 3: Number of all. */
							__( '%1$d accepted, %2$d rejected, of %3$d' ),
							acceptedCount,
							rejectedCount,
							parts.length
						) }
					</span>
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
			{ draft.isPending && draft.canPublish && (
				<div className="admin-app__site-draft-decision">
					<WCButton
						variant="primary"
						size="compact"
						disabled={ ! acceptedCount }
						accessibleWhenDisabled
						onClick={ () => run( 'publish-accepted' ) }
					>
						{ sprintf(
							/* translators: %d: Number of accepted changes. */
							__( 'Publish %d accepted' ),
							acceptedCount
						) }
					</WCButton>
					{ rejectedCount > 0 && (
						<WCButton
							variant="secondary"
							size="compact"
							onClick={ () => run( 'send-back' ) }
						>
							{ __( 'Send back' ) }
						</WCButton>
					) }
					<span className="admin-app__site-draft-keys">
						{ __( 'Keys: ↑ ↓, A to accept, R to reject' ) }
					</span>
				</div>
			) }
			<ul className="admin-app__site-draft-items">
				{ items.map( ( entry ) => (
					<DraftItem
						key={ entry.id }
						item={ entry }
						isSelected={ entry.id === item?.id }
						isOpen={ isOpen }
						hasConflict={ conflicts.some(
							( { postId } ) => postId === entry.id
						) }
						canDecide={ draft.isPending && draft.canPublish }
						activeId={
							active?.postId === entry.id ? active.id : undefined
						}
						isRejecting={
							active?.postId === entry.id && isRejecting
						}
						handlers={ handlers }
					/>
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
