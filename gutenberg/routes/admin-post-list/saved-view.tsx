import {
	Button as WCButton,
	Dropdown,
	DropdownMenu,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { chevronDownSmall, moreHorizontal } from '@wordpress/icons';
import { inOrder, type AdminScreenState } from '@wordpress/routes-admin-app';
import { InputControl, Stack, SwitchControl } from '@wordpress/ui';
import { saveAsView, trashView } from './functions';
import type { SavedView, Screen, View, ViewListEntry } from './types';

/** How many saved views are tabs. The others are in a menu, which is the last tab. */
const MAX_TABS = 3;

/** Whether the next view is the answer to a button that is gone by then, so that the focus needs a new place. */
let needsFocus = false;
const setNeedsFocus = ( value: boolean ) => {
	needsFocus = value;
};

const popoverProps = { placement: 'bottom-start' } as const;

/**
 * The form for the name of a view.
 *
 * @param props
 * @param props.title    The name so far.
 * @param props.isShared Whether others have it.
 * @param props.canShare Whether the user can share it.
 * @param props.onSave   Saves it. The form stays open when that does not work.
 * @param props.onClose  Closes the form.
 */
function ViewForm( {
	title: initialTitle,
	isShared: isInitiallyShared,
	canShare,
	onSave,
	onClose,
}: {
	title: string;
	isShared: boolean;
	canShare: boolean;
	onSave: ( title: string, isShared: boolean ) => Promise< boolean >;
	onClose: () => void;
} ) {
	const [ title, setTitle ] = useState( initialTitle );
	const [ isShared, setIsShared ] = useState( isInitiallyShared );
	const [ isBusy, setIsBusy ] = useState( false );
	return (
		<form
			className="admin-post-list__view-form"
			onSubmit={ async ( event ) => {
				event.preventDefault();
				if ( ! title.trim() || isBusy ) {
					return;
				}
				setIsBusy( true );
				if ( await onSave( title.trim(), isShared ) ) {
					onClose();
				}
				setIsBusy( false );
			} }
		>
			<Stack direction="column" gap="lg">
				<InputControl
					label={ __( 'Name' ) }
					value={ title }
					onValueChange={ setTitle }
					autoComplete="off"
					maxLength={ 60 }
				/>
				{ canShare && (
					<SwitchControl
						label={ __( 'Share with the team' ) }
						description={
							isShared
								? __(
										'Everyone who can open this list has the tab.'
									)
								: __( 'Only you have the tab.' )
						}
						checked={ isShared }
						onCheckedChange={ setIsShared }
					/>
				) }
				<Stack direction="row" justify="flex-end" gap="sm">
					<WCButton
						variant="tertiary"
						size="compact"
						onClick={ onClose }
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						variant="primary"
						size="compact"
						type="submit"
						isBusy={ isBusy }
						disabled={ ! title.trim() }
						accessibleWhenDisabled
					>
						{ __( 'Save' ) }
					</WCButton>
				</Stack>
			</Stack>
		</form>
	);
}

/**
 * What someone can do with the view that is open: keep it, or change the one that is kept.
 *
 * @param props
 * @param props.admin   What `useAdminScreen()` returned.
 * @param props.screen  The data of the screen.
 * @param props.view    What the list shows.
 * @param props.onReset Takes back what the user changed.
 */
export function ViewControls( {
	admin: { navigate, showMessage },
	screen: { postType, viewList, activeView, layers, missing, canShareViews },
	view,
	onReset,
}: {
	admin: AdminScreenState;
	screen: Screen;
	view: View;
	onReset: () => void;
} ) {
	const [ isEditing, setIsEditing ] = useState( false );
	useEffect( () => {
		if ( needsFocus ) {
			setNeedsFocus( false );
			document
				.querySelector< HTMLElement >(
					'.admin-app__page-navigation [aria-current="page"]'
				)
				?.focus();
		}
	}, [] );
	const tab = viewList.find( ( { slug } ) => slug === activeView );
	const saved = tab?.saved;
	const isChanged = !! saved && !! layers.persistedView;
	const canChange = !! saved?.canChange;
	// Not the filter of a tab such as "Drafts", which that tab has already.
	const hasOwnFilter = !! view.filters?.some(
		( { field, value } ) =>
			value !== undefined &&
			! layers.activeViewOverrides?.filters?.some(
				( filter ) => filter.field === field && filter.isLocked
			)
	);

	/**
	 * Opens the address that the server answers with.
	 *
	 * @param request The request.
	 * @return Whether it worked.
	 */
	const open = async ( request: Promise< { url: string } > ) => {
		try {
			const { url } = await request;
			setNeedsFocus( ! url.endsWith( `view=${ activeView }` ) );
			navigate( url );
			return true;
		} catch ( error ) {
			showMessage( ( error as Error ).message );
			return false;
		}
	};
	// After the changes that are on their way.
	const save = ( title: string, isShared: boolean, id = 0 ) =>
		open(
			inOrder( () => saveAsView( postType, title, isShared, view, id ) )
		);
	const trash = async ( { id }: SavedView ) => {
		if ( await open( trashView( postType, id ) ) ) {
			showMessage( {
				content: __( 'The view is in the trash.' ),
				actions: [
					{
						label: __( 'Undo' ),
						onClick: () => open( trashView( postType, id, true ) ),
					},
				],
			} );
		}
	};

	if ( missing.length ) {
		return null;
	}
	return (
		<div className="admin-post-list__view-controls">
			{ canChange && isChanged && (
				<WCButton
					variant="secondary"
					size="compact"
					onClick={ () =>
						void save( tab!.title, saved.isShared, saved.id )
					}
				>
					{ __( 'Save changes' ) }
				</WCButton>
			) }
			{ ( saved ? isChanged : hasOwnFilter ) && (
				<Dropdown
					popoverProps={ popoverProps }
					renderToggle={ ( { isOpen, onToggle } ) => (
						<WCButton
							variant={ canChange ? 'tertiary' : 'secondary' }
							size="compact"
							aria-expanded={ isOpen }
							aria-haspopup="dialog"
							onClick={ onToggle }
						>
							{ saved
								? __( 'Save as new view' )
								: __( 'Save as view' ) }
						</WCButton>
					) }
					renderContent={ ( { onClose } ) => (
						<ViewForm
							title=""
							isShared={ false }
							canShare={ canShareViews }
							onSave={ save }
							onClose={ onClose }
						/>
					) }
				/>
			) }
			{ ( saved ? isChanged : hasOwnFilter ) && (
				<WCButton variant="tertiary" size="compact" onClick={ onReset }>
					{ saved ? __( 'Undo changes' ) : __( 'Reset' ) }
				</WCButton>
			) }
			{ canChange && ! isChanged && (
				<Dropdown
					open={ isEditing }
					onToggle={ setIsEditing }
					popoverProps={ popoverProps }
					renderToggle={ () => (
						<DropdownMenu
							icon={ moreHorizontal }
							label={ __( 'Options of this view' ) }
							toggleProps={ { size: 'compact' } }
							popoverProps={ popoverProps }
						>
							{ ( { onClose } ) => (
								<MenuGroup>
									<MenuItem
										onClick={ () => {
											onClose();
											setIsEditing( true );
										} }
									>
										{ canShareViews
											? __( 'Rename or share…' )
											: __( 'Rename…' ) }
									</MenuItem>
									<MenuItem
										onClick={ () => {
											onClose();
											void trash( saved );
										} }
									>
										{ __( 'Move to trash' ) }
									</MenuItem>
								</MenuGroup>
							) }
						</DropdownMenu>
					) }
					renderContent={ ( { onClose } ) => (
						<ViewForm
							title={ tab!.title }
							isShared={ saved.isShared }
							canShare={ canShareViews || saved.isShared }
							onSave={ ( title, isShared ) =>
								save( title, isShared, saved.id )
							}
							onClose={ onClose }
						/>
					) }
				/>
			) }
			{ saved?.by && (
				<span className="admin-post-list__view-author">
					{ sprintf(
						/* translators: %s: Name of a person. */
						__( 'Shared by %s' ),
						saved.by
					) }
				</span>
			) }
		</div>
	);
}

/**
 * Divides the views into those that are tabs, and those in the menu behind them. The tabs stay the same, no matter
 * which view is open.
 *
 * @param viewList All views.
 */
export function divideViews( viewList: ViewListEntry[] ) {
	const saved = viewList.filter( ( entry ) => entry.saved );
	// A menu with one item would only hide it.
	const inMenu = saved.length > MAX_TABS + 1 ? saved.slice( MAX_TABS ) : [];
	return {
		tabs: viewList.filter( ( entry ) => ! inMenu.includes( entry ) ),
		inMenu,
	};
}

/**
 * The last tab, with the views that have no tab of their own. It has the name of the one that is open.
 *
 * @param props
 * @param props.views      The views.
 * @param props.activeView The slug of the view that is open.
 */
export function MoreViews( {
	views,
	activeView,
}: {
	views: ViewListEntry[];
	activeView: string;
} ) {
	const active = views.find( ( { slug } ) => slug === activeView );
	const text =
		active?.title ??
		/* translators: %s: Number of saved views. */
		sprintf( __( '%s more' ), views.length.toLocaleString() );
	return (
		<DropdownMenu
			className="admin-post-list__more-views"
			icon={ chevronDownSmall }
			text={ text }
			label={ __( 'More saved views' ) }
			toggleProps={ {
				size: 'compact',
				iconPosition: 'right',
				showTooltip: false,
				'aria-current': active ? 'page' : undefined,
			} }
			popoverProps={ popoverProps }
		>
			{ ( { onClose } ) => (
				<MenuGroup>
					{ views.map( ( { slug, title, url } ) => (
						<MenuItem
							key={ slug }
							href={ url }
							onClick={ onClose }
							aria-current={
								slug === activeView ? 'page' : undefined
							}
						>
							{ title }
						</MenuItem>
					) ) }
				</MenuGroup>
			) }
		</DropdownMenu>
	);
}

/**
 * Returns why a list is closed, when one of its filters does not work.
 *
 * @param screen         The data of the screen.
 * @param screen.missing The filters.
 */
export function getMissingText( { missing }: Pick< Screen, 'missing' > ) {
	if ( ! missing.length ) {
		return undefined;
	}
	const names = missing.map( ( { label } ) => label ).join( ', ' );
	return missing.every( ( { isSlow } ) => isSlow )
		? sprintf(
				/* translators: %s: Names of filters, such as "Visits". */
				__(
					'Your site has too many posts to filter them by “%s”. It would be too slow.'
				),
				names
			)
		: sprintf(
				/* translators: %s: Names of filters, such as "Sign-ups". */
				__(
					'It needs “%s”, which is not there anymore. Somebody deleted it, or a plugin is off.'
				),
				names
			);
}
