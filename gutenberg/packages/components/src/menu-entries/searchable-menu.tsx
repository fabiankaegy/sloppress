import * as Ariakit from '@ariakit/react';
import clsx from 'clsx';
import removeAccents from 'remove-accents';
import { speak } from '@wordpress/a11y';
import { useDebounce } from '@wordpress/compose';
import {
	createContext,
	useContext,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, isRTL, sprintf } from '@wordpress/i18n';
import { check, chevronRightSmall, search } from '@wordpress/icons';
import Icon from '../icon';
import styles from './style.module.scss';
import type { MenuEntryGroup, MenuEntryItem } from './types';

interface SearchableMenuProps {
	/** What the menu is called. */
	label: string;
	/** The button that opens the menu. It gets the focus back. */
	anchor: HTMLElement | null;
	onClose: () => void;
	groups: MenuEntryGroup[];
	/** The label of the search. Without it, there is no search. */
	searchLabel?: string;
	/** Whether the items have icons, and not only those of submenus. */
	hasIcons?: boolean;
}

interface MenuContextValue {
	/** Closes everything, and then does what the item is for. */
	select: ( item: MenuEntryItem ) => void;
	/** Items of a list with a search are options, because the focus stays in the search. */
	isListbox: boolean;
	hasIcons: boolean;
}

const MenuContext = createContext< MenuContextValue >( {
	select: () => {},
	isListbox: false,
	hasIcons: false,
} );

const normalize = ( text: string ) =>
	removeAccents( text ).toLowerCase().trim();

const getName = ( { name, label }: MenuEntryItem ) => name ?? label;

/**
 * Finds items by their words, also those in submenus.
 *
 * @param groups
 * @param query
 */
export function searchMenuItems(
	groups: MenuEntryGroup[],
	query: string
): MenuEntryItem[] {
	const words = normalize( query ).split( /\s+/ ).filter( Boolean );
	const starts: MenuEntryItem[] = [];
	const others: MenuEntryItem[] = [];

	function visit( items: MenuEntryItem[], parents: MenuEntryItem[] ) {
		for ( const item of items ) {
			const own = normalize( `${ item.label } ${ item.name ?? '' }` );
			const path = parents.map(
				( { label, name } ) => `${ label } ${ name ?? '' }`
			);
			const all = `${ normalize( path.join( ' ' ) ) } ${ own }`;
			if (
				words.every( ( word ) => all.includes( word ) ) &&
				words.some( ( word ) => own.includes( word ) )
			) {
				// Without the menu around it, nobody knows what "Center" is about.
				const about = parents.filter( ( { isFolder } ) => ! isFolder );
				( own.startsWith( words[ 0 ] ) ? starts : others ).push( {
					...item,
					id: [ ...parents, item ]
						.map( ( { id } ) => id )
						.join( '/' ),
					label: about.length
						? sprintf(
								/* translators: 1: What the option changes, for example "Align text". 2: The option, for example "Left". */
								__( '%1$s: %2$s' ),
								about.map( getName ).join( ': ' ),
								item.label
							)
						: getName( item ),
				} );
			}
			item.groups?.forEach( ( group ) =>
				visit( group.items, [ ...parents, item ] )
			);
		}
	}

	groups.forEach( ( group ) => visit( group.items, [] ) );
	return [ ...starts, ...others ];
}

/**
 * Shows an icon, or a copy of one that is on the page already.
 *
 * @param props
 * @param props.icon
 */
function ItemIcon( {
	icon,
}: {
	icon: NonNullable< MenuEntryItem[ 'icon' ] >;
} ) {
	const ref = useRef< HTMLSpanElement >( null );
	const element = icon instanceof window.Element ? icon : undefined;
	useEffect( () => {
		if ( element ) {
			ref.current?.replaceChildren( element.cloneNode( true ) );
		}
	}, [ element ] );
	return element ? (
		<span ref={ ref } className={ styles.icon } aria-hidden />
	) : (
		<span className={ styles.icon } aria-hidden>
			<Icon icon={ icon as Exclude< typeof icon, Element > } />
		</span>
	);
}

function ItemContent( {
	item,
	hasIcons,
}: {
	item: MenuEntryItem;
	hasIcons: boolean;
} ) {
	return (
		<>
			{ hasIcons && item.icon && <ItemIcon icon={ item.icon } /> }
			<span className={ styles.text }>
				{ item.label }
				{ item.description && (
					<span className={ styles.description }>
						{ item.description }
					</span>
				) }
			</span>
			{ item.value && (
				<span className={ styles.value }>{ item.value }</span>
			) }
			{ item.shortcut && (
				<span className={ styles.value } dir="ltr">
					{ item.shortcut }
				</span>
			) }
			{ item.isChecked && (
				<span className={ styles.icon } aria-hidden>
					<Icon icon={ check } />
				</span>
			) }
		</>
	);
}

function getRole( { isChecked, isRadio }: MenuEntryItem ) {
	if ( isChecked === undefined ) {
		return 'menuitem';
	}
	return isRadio ? 'menuitemradio' : 'menuitemcheckbox';
}

function Item( {
	item,
	hasIcons,
}: {
	item: MenuEntryItem;
	hasIcons: boolean;
} ) {
	const { select, isListbox } = useContext( MenuContext );

	if ( item.groups?.length || item.setContentElement ) {
		return <Submenu item={ item } hasIcons={ hasIcons } />;
	}

	const props = {
		className: styles.item,
		accessibleWhenDisabled: true,
		disabled: item.isDisabled,
		'aria-checked': item.isChecked,
		// The pointer moves the focus to the menu, and not to the item.
		onFocus: () => item.onHighlight?.( true ),
		onBlur: () => item.onHighlight?.( false ),
		onMouseEnter: () => item.onHighlight?.( true ),
		onMouseLeave: () => item.onHighlight?.( false ),
		style: item.depth
			? { paddingInlineStart: 8 + item.depth * 16 }
			: undefined,
		// The menu closes before the item does something, so that the focus is
		// on the button when a popover or a dialog opens.
		hideOnClick: false,
		onClick: () => select( item ),
		children: <ItemContent item={ item } hasIcons={ hasIcons } />,
	};

	if ( isListbox ) {
		return (
			<Ariakit.ComboboxItem
				{ ...props }
				setValueOnClick={ false }
				selectValueOnClick={ false }
				focusOnHover
			/>
		);
	}

	return <Ariakit.MenuItem { ...props } role={ getRole( item ) } />;
}

function Submenu( {
	item,
	hasIcons,
}: {
	item: MenuEntryItem;
	hasIcons: boolean;
} ) {
	const { select, isListbox } = useContext( MenuContext );
	const { groups, setContentElement } = item;
	const context = useMemo(
		() => ( { select, isListbox: false, hasIcons: true } ),
		[ select ]
	);
	return (
		<Ariakit.MenuProvider
			placement={ isRTL() ? 'left-start' : 'right-start' }
			rtl={ isRTL() }
			focusLoop
		>
			<Ariakit.MenuButton
				className={ styles.item }
				disabled={ item.isDisabled }
				accessibleWhenDisabled
				render={
					isListbox ? (
						<Ariakit.ComboboxItem
							setValueOnClick={ false }
							selectValueOnClick={ false }
							hideOnClick={ false }
							focusOnHover
						/>
					) : (
						<Ariakit.MenuItem hideOnClick={ false } />
					)
				}
			>
				<ItemContent item={ item } hasIcons={ hasIcons } />
				<span className={ styles.chevron } aria-hidden>
					<Icon icon={ chevronRightSmall } />
				</span>
			</Ariakit.MenuButton>
			<Ariakit.Menu
				className={ clsx( styles.menu, styles.submenu ) }
				aria-label={ item.name ?? item.label }
				portal
				unmountOnHide
				gutter={ 4 }
				shift={ -5 }
				fitViewport
			>
				<MenuContext.Provider value={ context }>
					{ setContentElement ? (
						<div
							ref={ setContentElement }
							className={ styles.content }
						/>
					) : (
						<Groups groups={ groups ?? [] } />
					) }
				</MenuContext.Provider>
			</Ariakit.Menu>
		</Ariakit.MenuProvider>
	);
}

function Groups( { groups }: { groups: MenuEntryGroup[] } ) {
	const { isListbox, hasIcons } = useContext( MenuContext );
	const Group = isListbox ? Ariakit.ComboboxGroup : Ariakit.MenuGroup;
	const GroupLabel = isListbox
		? Ariakit.ComboboxGroupLabel
		: Ariakit.MenuGroupLabel;
	return groups
		.filter( ( { items } ) => items.length )
		.map( ( { id, label, items } ) => (
			<Group key={ id } className={ styles.group }>
				{ label && (
					<GroupLabel className={ styles.label }>
						{ label }
					</GroupLabel>
				) }
				{ items.map( ( item ) => (
					<Item
						key={ item.id }
						item={ item }
						hasIcons={
							hasIcons && items.every( ( { icon } ) => !! icon )
						}
					/>
				) ) }
			</Group>
		) );
}

/**
 * The part of the menu below the search.
 *
 * @param props
 * @param props.label
 * @param props.groups
 */
function SearchableList( {
	label,
	groups,
}: {
	label: string;
	groups: MenuEntryGroup[];
} ) {
	const combobox = Ariakit.useComboboxContext();
	const query = Ariakit.useStoreState( combobox, 'value' ) ?? '';
	const isSearching = !! query.trim();
	const results = useMemo(
		() => ( isSearching ? searchMenuItems( groups, query ) : [] ),
		[ groups, isSearching, query ]
	);
	const debouncedSpeak = useDebounce( speak, 500 );
	useEffect( () => {
		if ( isSearching ) {
			debouncedSpeak(
				results.length
					? sprintf(
							/* translators: %d: number of results. */
							_n(
								'%d result found.',
								'%d results found.',
								results.length
							),
							results.length
						)
					: __( 'No results found.' )
			);
		}
	}, [ isSearching, results.length, debouncedSpeak ] );

	return (
		<Ariakit.ComboboxList
			alwaysVisible
			aria-label={ label }
			className={ styles.list }
		>
			{ isSearching ? (
				<Groups groups={ [ { id: 'results', items: results } ] } />
			) : (
				<Groups groups={ groups } />
			) }
			{ ! isSearching && ! groups.length && (
				<div className={ styles.empty }>
					{ __( 'There is nothing to change here.' ) }
				</div>
			) }
			{ isSearching && ! results.length && (
				<div className={ styles.empty }>
					{ __( 'No results found.' ) }
				</div>
			) }
		</Ariakit.ComboboxList>
	);
}

/**
 * Moves the focus into the menu. Ariakit does that on its own only for a menu
 * that has one of its buttons.
 *
 * @param props
 * @param props.isListbox
 */
function FocusOnOpen( { isListbox }: { isListbox: boolean } ) {
	const menu = Ariakit.useMenuContext();
	useLayoutEffect( () => {
		menu?.setInitialFocus( isListbox ? 'container' : 'first' );
		menu?.setAutoFocusOnShow( true );
	}, [ menu, isListbox ] );
	return null;
}

/**
 * A menu that can have a search, submenus, and values next to its items.
 *
 * @param props
 * @param props.label
 * @param props.anchor
 * @param props.onClose
 * @param props.groups
 * @param props.searchLabel
 * @param props.hasIcons
 */
export function SearchableMenu( {
	label,
	anchor,
	onClose,
	groups,
	searchLabel,
	hasIcons = false,
}: SearchableMenuProps ) {
	const [ isSelecting, setIsSelecting ] = useState( false );
	const isListbox = !! searchLabel;
	const context = useMemo(
		() => ( {
			isListbox,
			hasIcons,
			select( item: MenuEntryItem ) {
				setIsSelecting( true );
				onClose();
				anchor?.focus();
				item.onSelect?.();
			},
		} ),
		[ isListbox, hasIcons, onClose, anchor ]
	);

	const menu = (
		<Ariakit.Menu
			className={ styles.menu }
			aria-label={ label }
			// A menu cannot contain a search.
			role={ isListbox ? 'dialog' : undefined }
			portal
			gutter={ 4 }
			fitViewport
			getAnchorRect={ () => anchor?.getBoundingClientRect() ?? null }
			finalFocus={ anchor }
			// What the item opens can have the focus by then.
			autoFocusOnHide={ ! isSelecting }
			// The button closes the menu on its own.
			hideOnInteractOutside={ ( event ) =>
				! anchor?.contains( event.target as Node )
			}
			hideOnEscape={ ( event ) => {
				// Only closes the menu, and not what is below it.
				event.preventDefault();
				event.stopPropagation();
				return true;
			} }
		>
			<FocusOnOpen isListbox={ isListbox } />
			<MenuContext.Provider value={ context }>
				{ isListbox ? (
					<>
						<div className={ styles.search }>
							<Icon icon={ search } />
							<Ariakit.Combobox
								autoSelect
								aria-label={ searchLabel }
								placeholder={ searchLabel }
								className={ styles.input }
							/>
						</div>
						<SearchableList label={ label } groups={ groups } />
					</>
				) : (
					<Groups groups={ groups } />
				) }
			</MenuContext.Provider>
		</Ariakit.Menu>
	);

	const menuProps = {
		open: true,
		setOpen: ( isOpen: boolean ) => {
			if ( ! isOpen ) {
				onClose();
			}
		},
		placement: 'bottom-start' as const,
		rtl: isRTL(),
		focusLoop: true,
	};

	return isListbox ? (
		<Ariakit.ComboboxProvider>
			<Ariakit.MenuProvider { ...menuProps }>
				{ menu }
			</Ariakit.MenuProvider>
		</Ariakit.ComboboxProvider>
	) : (
		<Ariakit.MenuProvider { ...menuProps }>{ menu }</Ariakit.MenuProvider>
	);
}
