'use client';

import { speak } from '@wordpress/a11y';
import {
	Button as WCButton,
	Modal,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { useEvent } from '@wordpress/compose';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AdminPanel,
	AdminScreen,
	replaceAddress,
	useAdminScreen,
	type HeaderAction,
} from '@wordpress/routes-admin-app';
import {
	BlockForm,
	getReach,
	ItemForm,
	MenuForm,
	type ItemValues,
} from './item-form';
import { getStored, showMenu } from './menu-preview';
import { ItemPicker } from './item-picker';
import { MenuSwitcher } from './menu-switcher';
import { MenuTree, type Action, type Focus, type Place } from './menu-tree';
import { changeBlock, changeItem, copyItem } from './new-items';
import { SelectionBar } from './selection-bar';
import { getItemId, showHeader, showSelection } from './selection';
import { SiteFrame } from '../site-frame';
import {
	canGoTo,
	canNest,
	findRow,
	getOutermost,
	getRows,
	insert,
	move,
	moveAll,
	remove,
	unwrap,
	update,
	type Row,
} from './tree';
import type { MenuItem, MenuState, NavigationData, PanelView } from './types';
import { useMenuHistory } from './use-menu-history';

declare global {
	interface Window {
		/** Remembers a choice of the user in a cookie, which PHP reads. */
		setUserSetting?: ( name: string, value: string ) => void;
	}
}

const EMPTY_ITEM = { children: [] as MenuItem[] } as MenuItem;

/** What the URL calls an item. Only links, folders and blocks have no other name than their ID. */
const getKey = ( { info, uid }: MenuItem ) => info.identity ?? uid;

const getUrl = ( key: string ) =>
	`themes.php?page=navigation${ key && `&menu=${ key }` }`;

const isPage = ( { info }: MenuItem ) => !! info.identity;

/**
 * Asks what happens to the submenu of an item that goes away.
 *
 * @param props
 * @param props.item     The item.
 * @param props.onRemove Removes it, with its submenu or without.
 * @param props.onClose  Closes the dialog.
 */
function RemoveModal( {
	item,
	onRemove,
	onClose,
}: {
	item: MenuItem;
	onRemove: ( hasSubmenu: boolean ) => void;
	onClose: () => void;
} ) {
	const count = getRows( item.children ).length;
	return (
		<Modal
			title={ sprintf(
				/* translators: %s: Name of a page or link. */
				__( 'Remove “%s”?' ),
				item.info.label
			) }
			size="medium"
			onRequestClose={ onClose }
		>
			<div className="admin-app__menu-dialog">
				<p>
					{ sprintf(
						/* translators: %d: Number of items. */
						_n(
							'It has %d item in its submenu.',
							'It has %d items in its submenu.',
							count
						),
						count
					) }
				</p>
				<footer>
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ onClose }
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="secondary"
						isDestructive
						onClick={ () => onRemove( true ) }
					>
						{ __( 'Remove all' ) }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						onClick={ () => onRemove( false ) }
					>
						{ count === 1
							? __( 'Keep the item' )
							: __( 'Keep the items' ) }
					</WCButton>
				</footer>
			</div>
		</Modal>
	);
}

/**
 * Asks before a menu goes away.
 *
 * @param props
 * @param props.name      The name of the menu.
 * @param props.reach     Where visitors see it.
 * @param props.isClassic Whether it is a classic menu, which has no trash.
 * @param props.onDelete  Deletes it.
 * @param props.onClose   Closes the dialog.
 */
function DeleteModal( {
	name,
	reach,
	isClassic,
	onDelete,
	onClose,
}: {
	name: string;
	reach: string;
	isClassic: boolean;
	onDelete: () => void;
	onClose: () => void;
} ) {
	return (
		<Modal
			title={ sprintf(
				/* translators: %s: Name of a menu. */
				__( 'Delete “%s”?' ),
				name
			) }
			size="medium"
			onRequestClose={ onClose }
		>
			<div className="admin-app__menu-dialog">
				<p>
					{ sprintf(
						/* translators: %s: Where a menu shows, such as "Shown in Header". */
						__( '%s.' ),
						reach
					) }
					{ isClassic && ` ${ __( 'You cannot undo this.' ) }` }
				</p>
				<footer>
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ onClose }
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						isDestructive
						onClick={ onDelete }
					>
						{ __( 'Delete' ) }
					</WCButton>
				</footer>
			</div>
		</Modal>
	);
}

const NO_ITEMS: ReadonlySet< string > = new Set();

/** Where the browser keeps the height of the header of the site. */
const STRIP_KEY = 'wp-admin-menu-strip';

const getState = ( screen: NavigationData ): MenuState => ( {
	name: screen.title,
	items: screen.menu,
	locations: screen.locations,
	hasNewPages: screen.hasNewPages,
} );

/** What the server gets, and what tells whether something changed. */
const toStored = ( { items, locations, ...menu }: MenuState ) => ( {
	...menu,
	locations: [ ...locations ].sort(),
	items: getStored( items ),
} );

/**
 * The screen with a navigation menu. Changes stay here and in the preview until someone saves them.
 *
 * @param props
 * @param props.screen          What the server knows about the menu.
 * @param props.serverFunctions The functions of `actions.ts`.
 */
export function NavigationScreen( {
	screen,
	serverFunctions: {
		saveMenu,
		deleteMenu,
		findItems,
		createPage,
		getItemFields,
		getPageItems,
	},
}: {
	screen: NavigationData;
	serverFunctions: Pick<
		typeof import( './actions' ),
		| 'saveMenu'
		| 'deleteMenu'
		| 'findItems'
		| 'createPage'
		| 'getItemFields'
		| 'getPageItems'
	>;
} ) {
	const admin = useAdminScreen( screen );
	const [ draft ] = useState( screen.draft );

	/** Where the picker is open, and the item that gets the focus after it. */
	const [ picker, setPicker ] = useState< {
		place: Place | null;
		opener: string | null;
	} | null >( null );

	const [ saved, setSaved ] = useState( screen );
	const {
		state,
		change: changeMenu,
		undo,
		reset,
		canUndo,
		canRedo,
	} = useMenuHistory( getState( screen ) );
	const { name, items: menu } = state;
	const { isClassic, isNew } = screen;
	// Someone can also move an item back to where it was.
	const isDirty = useMemo(
		() =>
			isNew ||
			( canUndo &&
				JSON.stringify( toStored( state ) ) !==
					JSON.stringify( toStored( getState( screen ) ) ) ),
		[ state, canUndo, isNew, screen ]
	);
	const setMenu = useCallback(
		( items: MenuItem[] ) => changeMenu( { items } ),
		[ changeMenu ]
	);

	const menuRows = useMemo( () => getRows( menu ), [ menu ] );
	const menuRef = useRef( menu );
	useEffect( () => {
		menuRef.current = menu;
	}, [ menu ] );

	/* What is open. */

	/** The ID of an item, or nothing for the settings of the menu. */
	const [ selectedId, setSelectedId ] = useState< string | null >( () => {
		const find = ( identity: string | null ) =>
			menuRows.find( ( { item } ) => getKey( item ) === identity );
		const row = find( screen.selected ) ?? find( 'front' ) ?? menuRows[ 0 ];
		return row?.item.uid ?? null;
	} );
	const selected = menuRows.find( ( { item } ) => item.uid === selectedId );
	const [ chosenView, setChosenView ] = useState( screen.view );
	const view =
		chosenView ??
		( selected?.item.info.fields?.length === 0 ? 'visual' : 'fields' );
	const changeView = ( next: PanelView ) => {
		setChosenView( next );
		window.setUserSetting?.( 'site_menu_view', next );
	};
	// A link or a folder has no page, so the one from before stays.
	const [ shown, setShown ] = useState( () =>
		selected && isPage( selected.item )
			? selected.item
			: menuRows.find( ( { item } ) => isPage( item ) )?.item
	);

	if ( saved !== screen ) {
		// The items have new IDs after saving, but the same places.
		const index = menuRows.findIndex( ( row ) => row === selected );
		setSaved( screen );
		reset( getState( screen ) );
		setSelectedId( getRows( screen.menu )[ index ]?.item.uid );
		setPicker( null );
	}

	const getPreviewUrl = ( item?: MenuItem ) => {
		const url = item?.info.viewUrl ?? '/';
		return `${ url }${
			url.includes( '?' ) ? '&' : '?'
		}wp-menu-preview=${ draft }&wp-menu=${ screen.key }`;
	};
	const [ firstUrl ] = useState( () => getPreviewUrl( shown ) );
	const [ frame, setFrame ] = useState< HTMLIFrameElement | null >( null );
	/** Counts the pages in the frame, and their new versions of the menu. */
	const [ version, setVersion ] = useState( 0 );

	const [ isPageOpen, setIsPageOpen ] = useState( false );
	/** The link that someone has just added, and names now. */
	const [ namedId, setNamedId ] = useState< string | null >( null );
	const select = useEvent( ( { item }: Row ) => {
		setSelectedId( item.uid );
		setPicker( null );
		setNamedId( null );
		replaceAddress(
			`${ getUrl( screen.key ) }&item=${ encodeURIComponent(
				getKey( item )
			) }`
		);
		if ( isPage( item ) ) {
			setShown( item );
		}
		setIsPageOpen( true );
	} );

	// The header is the same on each page, so only the larger view needs another one.
	const pageRef = useRef( shown );
	useEffect( () => {
		if ( view === 'visual' && frame && shown !== pageRef.current ) {
			pageRef.current = shown;
			frame.contentWindow?.location.replace( getPreviewUrl( shown ) );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- The address of a page does not change.
	}, [ view, frame, shown ] );

	const onFrameLoad = useCallback(
		( doc: Document ) => {
			setVersion( ( old ) => old + 1 );
			doc.addEventListener(
				'click',
				( event ) => {
					const uid = getItemId( event.target );
					const row = uid && findRow( menuRef.current, uid );
					// The buttons of submenus still open them.
					if (
						row &&
						! ( event.target as Element ).closest( 'button' )
					) {
						event.preventDefault();
						event.stopPropagation();
						select( row );
					}
				},
				true
			);
		},
		[ select ]
	);

	const isStrip = view === 'fields';
	const [ stripHeight, setStripHeight ] = useState( 96 );
	// The header usually has the height of the last time, so nothing below it moves when it is there.
	useLayoutEffect( () => {
		const last = Number( window.localStorage.getItem( STRIP_KEY ) );
		if ( last ) {
			setStripHeight( last );
		}
	}, [] );
	useEffect( () => {
		if ( ! frame ) {
			return;
		}
		const path: string[] = [];
		let row = selectedId ? findRow( menu, selectedId ) : undefined;
		while ( row ) {
			path.push( row.item.uid );
			row = row.parent ? findRow( menu, row.parent.uid ) : undefined;
		}
		const show = () => {
			showSelection( frame, path, isStrip );
			if ( isStrip ) {
				const height = showHeader( frame );
				if ( height !== null ) {
					setStripHeight( height );
					window.localStorage.setItem( STRIP_KEY, String( height ) );
				}
			}
		};
		show();
		window.addEventListener( 'resize', show );
		return () => window.removeEventListener( 'resize', show );
	}, [ frame, version, menu, selectedId, isStrip ] );

	/* The menu in the page. */

	const { locations } = state;
	const [ shownMenu, setShownMenu ] = useState( { items: menu, locations } );
	const requestRef = useRef< AbortController >( null );
	useEffect( () => {
		if (
			( menu === shownMenu.items && locations === shownMenu.locations ) ||
			! frame?.contentWindow
		) {
			return;
		}
		const next = { items: menu, locations };
		setShownMenu( next );
		requestRef.current?.abort();
		const request = new AbortController();
		requestRef.current = request;
		showMenu(
			frame.contentWindow,
			next,
			screen.previewNonce,
			request.signal
		)
			.then( () => setVersion( ( old ) => old + 1 ) )
			.catch( ( error ) => {
				if ( ! request.signal.aborted ) {
					// eslint-disable-next-line no-console
					console.error( error );
				}
			} );
	}, [ menu, locations, shownMenu, frame, screen.previewNonce ] );

	/* Changes. */

	const [ focus, setFocus ] = useState< Focus | null >( null );
	const changeSelected = useCallback(
		( changes: Partial< ItemValues > ) => {
			if ( selectedId ) {
				changeMenu(
					{
						items: update( menu, selectedId, ( item ) =>
							changeItem( item, changes )
						),
					},
					`${ selectedId } ${ Object.keys( changes ) }`
				);
			}
		},
		[ changeMenu, menu, selectedId ]
	);
	const changePluginFields = useCallback(
		( fields: string ) => {
			if ( selectedId ) {
				changeMenu(
					{
						items: update( menu, selectedId, ( item ) => ( {
							...item,
							fields,
						} ) ),
					},
					`${ selectedId } fields`
				);
			}
		},
		[ changeMenu, menu, selectedId ]
	);
	const { nonce } = screen;
	const loadPluginFields = useCallback(
		( id: number ) => getItemFields( nonce, id ),
		[ getItemFields, nonce ]
	);

	/* Several items at once. */

	const [ checked, setChecked ] = useState( NO_ITEMS );
	const lastCheckedRef = useRef< string >( null );
	const check = useEvent( ( { item }: Row, isRange: boolean ) => {
		const ids = menuRows.map( ( row ) => row.item.uid );
		// The first range starts at the item that is open.
		const last = lastCheckedRef.current ?? selectedId;
		const from = last ? ids.indexOf( last ) : -1;
		const to = ids.indexOf( item.uid );
		const next = new Set( checked );
		if ( isRange && from >= 0 ) {
			ids.slice( Math.min( from, to ), Math.max( from, to ) + 1 ).forEach(
				( id ) => next.add( id )
			);
		} else if ( ! next.delete( item.uid ) ) {
			next.add( item.uid );
		}
		lastCheckedRef.current = next.size ? item.uid : null;
		setPicker( null );
		setChecked( next );
	} );
	const clearChecked = useCallback( () => {
		lastCheckedRef.current = null;
		setChecked( NO_ITEMS );
	}, [] );
	const moveChecked = ( target: 'start' | 'end' | MenuItem ) => {
		const items = getOutermost( menu, checked );
		if ( target === 'start' ) {
			setMenu( [
				...items,
				...moveAll( menu, items, null ).slice( 0, -items.length ),
			] );
		} else if ( target === 'end' ) {
			setMenu( moveAll( menu, items, null ) );
		} else {
			setMenu( moveAll( menu, items, target.uid, 'inside' ) );
		}
		clearChecked();
		setFocus( { uid: items[ 0 ].uid, part: 'row' } );
	};

	const [ dragged, setDragged ] = useState< string | null >( null );
	const draggedItems = useMemo( () => {
		if ( ! dragged ) {
			return null;
		}
		return getOutermost(
			menu,
			checked.has( dragged ) ? checked : new Set( [ dragged ] )
		);
	}, [ dragged, checked, menu ] );
	const [ drop, setDrop ] = useState< Place | null >( null );
	const [ isOverEnd, setIsOverEnd ] = useState( false );

	/** The message with "Undo", and the menu that it is about. After another change, it goes away. */
	const { removeMessage } = admin;
	const undoMessageRef = useRef< { id: string; items: MenuItem[] } >( null );
	useEffect( () => {
		if ( undoMessageRef.current && undoMessageRef.current.items !== menu ) {
			removeMessage( undoMessageRef.current.id );
			undoMessageRef.current = null;
		}
	}, [ menu, removeMessage ] );
	useEffect(
		() => () => {
			if ( undoMessageRef.current ) {
				removeMessage( undoMessageRef.current.id );
			}
		},
		[ removeMessage ]
	);

	const showUndo = ( content: string, items: MenuItem[] ) => {
		const id = admin.showMessage( {
			content,
			actions: [ { label: __( 'Undo' ), onClick: () => undo( -1 ) } ],
		} );
		undoMessageRef.current = { id, items };
	};

	/** The item that goes away when someone has decided about its submenu. */
	const [ removed, setRemoved ] = useState< Row | null >( null );
	const takeOut = (
		{ item, index, siblings, parent }: Row,
		hasSubmenu: boolean
	) => {
		const next =
			( hasSubmenu ? undefined : item.children[ 0 ] ) ??
			siblings[ index + 1 ] ??
			siblings[ index - 1 ] ??
			parent;
		const items = ( hasSubmenu ? remove : unwrap )( menu, item.uid );
		setRemoved( null );
		setMenu( items );
		setFocus( next && { uid: next.uid, part: 'row' } );
		showUndo(
			sprintf(
				/* translators: %s: Name of a page or link. */
				__( '“%s” removed.' ),
				item.info.label
			),
			items
		);
	};
	const removeChecked = () => {
		const items = getOutermost( menu, checked ).reduce(
			( rest, { uid } ) => remove( rest, uid ),
			menu
		);
		setMenu( items );
		clearChecked();
		showUndo(
			sprintf(
				/* translators: %d: Number of items. */
				_n( '%d item removed.', '%d items removed.', checked.size ),
				checked.size
			),
			items
		);
	};

	const addBelow = useEvent( ( { item }: Row ) => {
		const child = item.children[ 0 ];
		setPicker( {
			place: child
				? { uid: child.uid, position: 'before' }
				: { uid: item.uid, position: 'after' },
			opener: item.uid,
		} );
	} );
	const add = useEvent( ( items: MenuItem[] ) => {
		const copies = items.map( copyItem );
		let place = picker?.place ?? null;
		const next = copies.reduce( ( current, item ) => {
			const changed = insert(
				current,
				item,
				place?.uid ?? null,
				place?.position
			);
			place &&= { uid: item.uid, position: 'after' };
			return changed;
		}, menu );
		setMenu( next );
		const [ first ] = copies;
		if ( copies.length === 1 && first.info.kind === 'link' && isStrip ) {
			// It only has an address, so its name comes next.
			setPicker( null );
			setSelectedId( first.uid );
			setNamedId( first.uid );
			setIsPageOpen( true );
		} else {
			setPicker( { place, opener: copies.at( -1 )!.uid } );
		}
		speak(
			copies.length === 1
				? sprintf(
						/* translators: %s: Name of a page or link. */
						__( '“%s” added.' ),
						copies[ 0 ].info.label
					)
				: sprintf(
						/* translators: %d: Number of items. */
						_n(
							'%d item added.',
							'%d items added.',
							copies.length
						),
						copies.length
					)
		);
	} );
	const closePicker = useEvent( () => {
		setFocus( picker?.opener ? { uid: picker.opener, part: 'row' } : null );
		setPicker( null );
	} );

	/** Replaces the list of all pages with links that someone can change. */
	const expandPages = async ( { item }: Row ) => {
		const pages = await getPageItems(
			screen.nonce,
			Number( item.attrs.parentPageID ?? 0 )
		).catch( () => null );
		if ( ! pages?.length ) {
			admin.showMessage(
				pages
					? __( 'There are no pages yet.' )
					: __( 'That did not work. Please try again.' )
			);
			return;
		}
		const copies = pages.map( copyItem );
		setMenu(
			remove(
				copies.reduce(
					( items, copy ) =>
						insert( items, copy, item.uid, 'before' ),
					menuRef.current
				),
				item.uid
			)
		);
		setSelectedId( copies[ 0 ].uid );
		setFocus( { uid: copies[ 0 ].uid, part: 'row' } );
	};

	const applyAction = useEvent( ( id: string, row: Row ) => {
		const { item, index, siblings, parent } = row;
		let next = menu;
		switch ( id ) {
			case 'add-below':
				addBelow( row );
				return;
			case 'add-inside':
				setPicker( {
					place: { uid: item.uid, position: 'inside' },
					opener: item.uid,
				} );
				return;
			case 'select':
				check( row, false );
				return;
			case 'expand':
				void expandPages( row );
				return;
			case 'duplicate':
				next = insert( menu, copyItem( item ), item.uid );
				break;
			case 'remove':
				if ( item.children.length ) {
					setRemoved( row );
				} else {
					takeOut( row, true );
				}
				return;
			case 'move-up':
				next = move(
					menu,
					item.uid,
					siblings[ index - 1 ].uid,
					'before'
				);
				break;
			case 'move-down':
				next = move( menu, item.uid, siblings[ index + 1 ].uid );
				break;
			case 'move-into':
				next = move(
					menu,
					item.uid,
					siblings[ index - 1 ].uid,
					'inside'
				);
				break;
			case 'move-to-top':
				next = move( menu, item.uid, menu[ 0 ].uid, 'before' );
				break;
			case 'move-out':
				next = move( menu, item.uid, parent!.uid );
				break;
			default:
				return;
		}
		setMenu( next );
		setFocus( { uid: item.uid, part: 'actions' } );
		const place = findRow( next, item.uid )!;
		speak(
			sprintf(
				/* translators: 1: Name of a page or link, 2: Position, 3: Number of items, 4: Level. */
				__( '%1$s is item %2$d of %3$d on level %4$d now.' ),
				item.info.label,
				place.index + 1,
				place.siblings.length,
				place.level + 1
			)
		);
	} );

	const getActions = useEvent( ( row: Row ): Action[][] => {
		const { item, index, siblings, parent } = row;
		const { info } = item;
		const groups: Action[][] = [
			[
				...( info.editUrl
					? [
							{
								id: 'edit',
								label: __( 'Edit' ),
								href: info.editUrl,
							},
						]
					: [] ),
				...( info.templateUrl
					? [
							{
								id: 'edit-template',
								label: __( 'Edit template' ),
								href: info.templateUrl,
							},
						]
					: [] ),
				...( info.viewUrl
					? [
							{
								id: 'view',
								label: __( 'View' ),
								href: info.viewUrl,
							},
						]
					: [] ),
			],
		];
		const previous = siblings[ index - 1 ];
		return [
			...groups,
			[
				{ id: 'add-below', label: __( 'Add below' ) },
				...( canNest( EMPTY_ITEM, row )
					? [ { id: 'add-inside', label: __( 'Add to submenu' ) } ]
					: [] ),
				...( item.name === 'core/page-list'
					? [ { id: 'expand', label: __( 'Turn into items' ) } ]
					: [] ),
				{ id: 'duplicate', label: __( 'Duplicate' ) },
			],
			[
				{
					id: 'move-up',
					label: __( 'Move up' ),
					disabled: index === 0,
				},
				{
					id: 'move-down',
					label: __( 'Move down' ),
					disabled: index === siblings.length - 1,
				},
				...( previous && canNest( item, { ...row, item: previous } )
					? [
							{
								id: 'move-into',
								label: sprintf(
									/* translators: %s: Name of a page or link. */
									__( 'Move into “%s”' ),
									previous.info.label
								),
							},
						]
					: [] ),
				...( parent
					? [
							{
								id: 'move-out',
								label: sprintf(
									/* translators: %s: Name of a page or link. */
									__( 'Move out of “%s”' ),
									parent.info.label
								),
							},
						]
					: [] ),
				{
					id: 'move-to-top',
					label: __( 'Move to the top' ),
					disabled: index === 0 && ! parent,
				},
			],
			[
				{ id: 'select', label: __( 'Select' ) },
				{
					id: 'remove',
					label: item.children.length
						? __( 'Remove…' )
						: __( 'Remove' ),
					isDestructive: true,
				},
			],
		];
	} );

	const onDrag = useCallback( ( row: Row | null ) => {
		setDragged( row?.item.uid ?? null );
		setDrop( null );
		setIsOverEnd( false );
		setPicker( null );
	}, [] );
	const onDrop = useEvent( () => {
		if ( draggedItems && ( drop || isOverEnd ) ) {
			setMenu(
				moveAll( menu, draggedItems, drop?.uid ?? null, drop?.position )
			);
			clearChecked();
		}
		onDrag( null );
	} );
	const onDragOver = useCallback( ( next: Place | null ) => {
		setIsOverEnd( false );
		setDrop( ( old ) =>
			old?.uid === next?.uid && old?.position === next?.position
				? old
				: next
		);
	}, [] );

	/* Saving. */

	const { change, navigate } = admin;
	/** Whether the menu is gone or saved, so that nobody loses changes. */
	const isDoneRef = useRef( false );
	const requestSave = useCallback( () => {
		if ( ! isDirty ) {
			return;
		}
		change( async () => {
			const { error, key } = await saveMenu(
				screen.nonce,
				screen.key,
				screen.version,
				toStored( state )
			);
			if ( error ) {
				return error;
			}
			if ( isNew ) {
				isDoneRef.current = true;
				navigate( getUrl( key! ) );
			}
			return __( 'Navigation saved.' );
		}, __( 'The navigation could not be saved. Please try again.' ) );
	}, [ change, navigate, saveMenu, screen, isDirty, isNew, state ] );
	const [ isDeleting, setIsDeleting ] = useState( false );
	const deleteNow = () => {
		setIsDeleting( false );
		change( async () => {
			if ( ! ( await deleteMenu( screen.nonce, screen.key ) ) ) {
				return __( 'The menu could not be deleted. Please try again.' );
			}
			isDoneRef.current = true;
			navigate( getUrl( '' ) );
			return sprintf(
				/* translators: %s: Name of a menu. */
				__( '“%s” deleted.' ),
				screen.title
			);
		}, __( 'The menu could not be deleted. Please try again.' ) );
	};

	useEffect( () => {
		const onBeforeUnload = ( event: BeforeUnloadEvent ) => {
			if ( isDirty && ! isDoneRef.current ) {
				event.preventDefault();
			}
		};
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( event.key === 'Escape' && ! event.defaultPrevented ) {
				clearChecked();
			}
			if ( ! ( event.metaKey || event.ctrlKey ) || event.altKey ) {
				return;
			}
			const key = event.key.toLowerCase();
			if ( key === 's' && ! event.shiftKey ) {
				event.preventDefault();
				requestSave();
			} else if (
				key === 'z' &&
				! ( event.target as Element ).closest( 'input, textarea' )
			) {
				event.preventDefault();
				undo( event.shiftKey ? 1 : -1 );
			}
		};
		window.addEventListener( 'beforeunload', onBeforeUnload );
		window.addEventListener( 'keydown', onKeyDown );
		return () => {
			window.removeEventListener( 'beforeunload', onBeforeUnload );
			window.removeEventListener( 'keydown', onKeyDown );
		};
	}, [ isDirty, requestSave, undo, clearChecked ] );

	const openSettings = () => {
		setSelectedId( null );
		changeView( 'fields' );
		setIsPageOpen( true );
	};

	const actions: HeaderAction[] = [
		{
			id: 'preview',
			label: __( 'Preview' ),
			opensPanel: true,
			variant: 'secondary',
			onClick: () => {
				changeView( 'visual' );
				setIsPageOpen( true );
			},
		},
		{
			id: 'undo',
			label: __( 'Undo' ),
			disabled: ! canUndo,
			onClick: () => undo( -1 ),
		},
		{
			id: 'redo',
			label: __( 'Redo' ),
			disabled: ! canRedo,
			onClick: () => undo( 1 ),
		},
		{
			id: 'settings',
			label: __( 'Menu settings' ),
			onClick: openSettings,
		},
		{
			id: 'new',
			label: __( 'New menu' ),
			onClick: () => navigate( getUrl( 'new' ) ),
		},
		...( screen.key && ! isNew
			? [
					{
						id: 'duplicate',
						label: screen.convertUrl
							? __( 'Convert to blocks' )
							: __( 'Duplicate menu' ),
						onClick: () =>
							navigate(
								`${ getUrl( 'new' ) }&from=${ screen.key }`
							),
					},
					{
						id: 'delete',
						label: __( 'Delete menu' ),
						onClick: () => setIsDeleting( true ),
					},
				]
			: [] ),
	];

	const menuNames = useMemo(
		() =>
			new Map(
				screen.menus.map( ( choice ) => [ choice.key, choice.name ] )
			),
		[ screen.menus ]
	);
	/** Where the menu shows with the changes that nobody saved. */
	const shownIn = useMemo( () => {
		const chosen = screen.places
			.filter(
				( { name: place, menu: key } ) =>
					locations.includes( place ) &&
					( isClassic || key !== screen.key )
			)
			.map( ( { label } ) => ( {
				label,
				url: '',
				isEverywhere: false,
				templates: [],
			} ) );
		return isClassic ? chosen : [ ...screen.shownIn, ...chosen ];
	}, [ screen, locations, isClassic ] );
	const reach = getReach( shownIn );
	const inMenu = useMemo(
		() => new Set( menuRows.map( ( { item } ) => item.info.identity ) ),
		[ menuRows ]
	);
	const place = picker?.place;
	const canAdd = useCallback(
		( item: MenuItem ) => {
			const target = place && findRow( menuRef.current, place.uid );
			return (
				! target ||
				( place.position === 'inside'
					? canNest( item, target )
					: canGoTo( item, target.level ) )
			);
		},
		[ place ]
	);
	const find = useCallback(
		( ...args: [ string, string, number, string[] ] ) =>
			findItems( nonce, ...args, ! isClassic ),
		[ findItems, nonce, isClassic ]
	);
	const create = useCallback(
		( title: string ) => createPage( nonce, title ),
		[ createPage, nonce ]
	);

	const active = isStrip ? selected?.item : shown;
	const editUrl = active?.info.editUrl ?? active?.info.templateUrl;
	const path = active?.info.path;
	return (
		<AdminScreen
			admin={ admin }
			title={
				<MenuSwitcher
					name={ name }
					current={ screen.key }
					menus={ screen.menus }
				/>
			}
			actions={ actions }
			footer={
				<WCButton
					variant="primary"
					__next40pxDefaultSize
					disabled={ ! isDirty || admin.isChanging }
					accessibleWhenDisabled
					onClick={ requestSave }
				>
					{ __( 'Save' ) }
				</WCButton>
			}
			width="navigation"
			panels={
				<AdminPanel
					title={
						active?.info.label ??
						( isStrip ? __( 'Menu settings' ) : __( 'Preview' ) )
					}
					badges={
						! isStrip &&
						path &&
						path !== '/' && (
							<span className="admin-app__site-path">
								{ path }
							</span>
						)
					}
					actions={
						<div className="admin-app__preview-actions">
							<ToggleGroupControl
								label={ __( 'Editor' ) }
								hideLabelFromVision
								isAdaptiveWidth
								value={ view }
								onChange={ ( next ) =>
									changeView( next as PanelView )
								}
							>
								<ToggleGroupControlOption
									value="fields"
									label={ __( 'Fields' ) }
								/>
								<ToggleGroupControlOption
									value="visual"
									label={ __( 'Visual' ) }
								/>
							</ToggleGroupControl>
							{ editUrl && (
								<WCButton
									size="compact"
									variant="secondary"
									href={ editUrl }
								>
									{ active?.info.editUrl
										? __( 'Edit' )
										: __( 'Edit template' ) }
								</WCButton>
							) }
						</div>
					}
					isOpen={ isPageOpen }
					onClose={ () => setIsPageOpen( false ) }
				>
					<div
						className={ `admin-app__canvas ${
							isStrip ? 'is-strip' : ''
						}` }
						data-device="desktop"
						style={ isStrip ? { height: stripHeight } : undefined }
					>
						<SiteFrame
							url={ firstUrl }
							setFrame={ setFrame }
							onLoad={ onFrameLoad }
						/>
					</div>
					{ isStrip && selected?.item.info.kind === 'block' && (
						<BlockForm
							key={ selected.item.uid }
							item={ selected.item }
							onChange={ ( attribute, value ) =>
								changeMenu(
									{
										items: update(
											menu,
											selected.item.uid,
											( item ) =>
												changeBlock(
													item,
													attribute,
													value
												)
										),
									},
									`${ selected.item.uid } ${ attribute }`
								)
							}
						>
							{ selected.item.name === 'core/page-list' ? (
								<WCButton
									variant="secondary"
									size="compact"
									onClick={ () => expandPages( selected ) }
								>
									{ __( 'Turn into items' ) }
								</WCButton>
							) : (
								screen.editUrl && (
									<WCButton
										variant="secondary"
										size="compact"
										href={ screen.editUrl }
									>
										{ __( 'Edit block' ) }
									</WCButton>
								)
							) }
						</BlockForm>
					) }
					{ isStrip &&
						selected &&
						selected.item.info.kind !== 'block' && (
							<ItemForm
								key={ selected.item.uid }
								item={ selected.item }
								isClassic={ isClassic }
								hasNameFocus={ namedId === selected.item.uid }
								onChange={ changeSelected }
								loadPluginFields={ loadPluginFields }
								onChangePluginFields={ changePluginFields }
								classicUrl={ screen.fieldsUrl ?? undefined }
								onDone={ () => {
									setNamedId( null );
									setIsPageOpen( false );
									setFocus( {
										uid: selected.item.uid,
										part: 'row',
									} );
								} }
							/>
						) }
					{ isStrip && ! selected && (
						<MenuForm
							menu={ state }
							shownIn={ shownIn }
							places={ screen.places }
							ownKey={ screen.key }
							menus={ menuNames }
							isClassic={ isClassic }
							convertUrl={ screen.convertUrl ?? undefined }
							onChange={ changeMenu }
						/>
					) }
				</AdminPanel>
			}
		>
			{ checked.size ? (
				<SelectionBar
					count={ checked.size }
					targets={ menu.filter(
						( item, index ) =>
							! checked.has( item.uid ) &&
							getOutermost( menu, checked ).every( ( child ) =>
								canNest( child, {
									item,
									index,
									level: 0,
									siblings: menu,
									parent: null,
								} )
							)
					) }
					onMove={ moveChecked }
					onRemove={ removeChecked }
					onClose={ clearChecked }
				/>
			) : (
				<div className="admin-app__menu-reach">
					<button type="button" onClick={ openSettings }>
						{ reach }
					</button>
				</div>
			) }
			{ ! menu.length && ! picker && (
				<p className="admin-app__menu-empty">
					{ __(
						'This menu is empty. Add pages, archives or links.'
					) }
				</p>
			) }
			<MenuTree
				label={ name }
				rows={ menuRows }
				selected={ selected?.item.uid ?? null }
				dragged={ draggedItems }
				checked={ checked }
				drop={ drop }
				isOver={ isOverEnd }
				onOver={ () => {
					setDrop( null );
					setIsOverEnd( true );
				} }
				focus={ focus }
				place={ picker?.place ?? null }
				picker={
					picker && (
						<ItemPicker
							sources={ screen.sources }
							suggestions={ screen.suggestions }
							canCreatePage={ screen.canCreatePage }
							inMenu={ inMenu }
							canAdd={ canAdd }
							findItems={ find }
							createPage={ create }
							onAdd={ add }
							onClose={ closePicker }
						/>
					)
				}
				onAdd={ () => setPicker( { place: null, opener: null } ) }
				getActions={ getActions }
				onSelect={ select }
				onCheck={ check }
				onAddBelow={ addBelow }
				onAction={ applyAction }
				onDrag={ onDrag }
				onDragOver={ onDragOver }
				onDrop={ onDrop }
			/>
			{ isDeleting && (
				<DeleteModal
					name={ screen.title }
					reach={ getReach( screen.shownIn ) }
					isClassic={ isClassic }
					onDelete={ deleteNow }
					onClose={ () => setIsDeleting( false ) }
				/>
			) }
			{ removed && (
				<RemoveModal
					item={ removed.item }
					onRemove={ ( hasSubmenu ) =>
						takeOut( removed, hasSubmenu )
					}
					onClose={ () => setRemoved( null ) }
				/>
			) }
		</AdminScreen>
	);
}
