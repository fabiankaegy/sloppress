import clsx from 'clsx';
import type { ComponentProps, Ref } from 'react';
import { useInstanceId, useMergeRefs } from '@wordpress/compose';
import {
	createPortal,
	useCallback,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Button from '../button';
import type { DropdownMenuProps, DropdownOption } from '../dropdown-menu/types';
import getNodeText from '../utils/get-node-text';
import { useIsMenuOpen, useMenuEntryInfo } from './context';
import { isListOfMenuItems, readMenuItems } from './read-menu-items';
import styles from './style.module.scss';
import type {
	MenuEntriesStore,
	MenuEntry,
	MenuEntryGroup,
	MenuEntryInfo,
	MenuEntryItem,
} from './types';

function useEntry(
	store: MenuEntriesStore,
	getEntry: ( id: string ) => MenuEntry | undefined
) {
	const id = useInstanceId( useEntry, 'menu-entry' );
	const latestEntryRef = useRef< MenuEntry | undefined >( undefined );

	// Always up to date, because the callbacks of a control change with it.
	useLayoutEffect( () => {
		const entry = getEntry( id );
		if ( ! entry ) {
			return;
		}
		const previous = latestEntryRef.current;
		latestEntryRef.current = entry;
		if ( ! previous || ! isSameEntry( previous, entry ) ) {
			store.setEntry( entry );
		}
	} );

	useLayoutEffect(
		() => () => {
			latestEntryRef.current = undefined;
			store.removeEntry( id );
		},
		[ store, id ]
	);
}

function isSameEntry( a: MenuEntry, b: MenuEntry ) {
	return ( Object.keys( { ...a, ...b } ) as ( keyof MenuEntry )[] ).every(
		( key ) => Object.is( a[ key ], b[ key ] )
	);
}

type ButtonEntryProps = ComponentProps< typeof Button > & {
	store: MenuEntriesStore;
	isActive?: boolean;
	buttonRef?: Ref< any >;
};

/**
 * A button of a toolbar that a menu shows. The button is still there, but
 * nobody sees it: choosing the item clicks it. So everything keeps working that
 * code does with the button, such as opening a popover next to it.
 *
 * @param props
 * @param props.store
 * @param props.isActive
 * @param props.buttonRef
 * @param props.className
 * @param props.label
 * @param props.text
 * @param props.children
 */
export function MenuEntryButton( {
	store,
	isActive,
	buttonRef,
	className,
	label,
	text,
	children,
	...props
}: ButtonEntryProps ) {
	const elementRef = useRef< HTMLElement >( null );
	const { section, label: shortLabel, value } = useMenuEntryInfo();
	const { icon, shortcut, disabled } = props;
	// The same function each time, so that the entry stays the same too.
	const onSelect = useCallback( () => elementRef.current?.click(), [] );

	useEntry( store, ( id ) => {
		const element = elementRef.current!;
		const name =
			label ||
			text ||
			element.getAttribute( 'aria-label' ) ||
			element.textContent?.trim();
		return name
			? {
					id,
					element,
					section,
					label: shortLabel ?? name,
					name,
					value,
					icon:
						icon ??
						element.querySelector( 'svg, .dashicon' ) ??
						undefined,
					shortcut:
						typeof shortcut === 'object'
							? shortcut?.display
							: shortcut,
					isChecked: isActive,
					isDisabled: !! disabled,
					onSelect,
				}
			: undefined;
	} );
	return (
		<Button
			__next40pxDefaultSize
			{ ...( props as ComponentProps< typeof Button > ) }
			ref={ useMergeRefs( [ elementRef, buttonRef ?? null ] ) }
			className={ clsx( className, styles.entry ) }
			text={ text }
			aria-label={ label }
			aria-hidden
			showTooltip={ false }
			tabIndex={ -1 }
		>
			{ children }
		</Button>
	);
}

/**
 * Turns the options of a dropdown menu into the items of a submenu.
 *
 * @param controls
 * @param info
 * @param info.value
 * @param info.optionLabels
 */
function getGroupsFromControls(
	controls: DropdownMenuProps[ 'controls' ],
	{ value, optionLabels }: MenuEntryInfo
): MenuEntryGroup[] {
	const sets = (
		Array.isArray( controls?.[ 0 ] ) ? controls : [ controls ]
	) as DropdownOption[][];
	return sets.map( ( set, setIndex ) => ( {
		id: `${ setIndex }`,
		items: set.map( ( control, index ): MenuEntryItem => {
			// Some plugins have an element as the title.
			const name = getNodeText( control.title ) || control.label || '';
			const optionLabel = optionLabels?.[ name ] ?? name;
			return {
				id: `${ setIndex }-${ index }`,
				name,
				label: optionLabel,
				icon: control.icon,
				isChecked:
					control.role === 'menuitemradio' ||
					control.role === 'menuitemcheckbox' ||
					typeof control.isActive === 'boolean'
						? // The value says what applies when nobody chose an option.
							!! control.isActive || optionLabel === value
						: undefined,
				isRadio: control.role === 'menuitemradio',
				isDisabled: control.isDisabled,
				onSelect: () => control.onClick?.(),
			};
		} ),
	} ) );
}

/**
 * Returns the label of the option that is chosen, if there is only one.
 *
 * @param groups
 */
function getChosenLabel( groups: MenuEntryGroup[] ) {
	const chosen = groups
		.flatMap( ( { items } ) => items )
		.filter( ( { isChecked } ) => isChecked );
	return chosen.length === 1 ? chosen[ 0 ].label : undefined;
}

type DropdownEntryProps = Pick<
	DropdownMenuProps,
	'controls' | 'children' | 'icon' | 'label' | 'toggleProps'
> & {
	store: MenuEntriesStore;
};

const noop = () => {};

// The menu around the content closes on its own.
const CALLBACKS = { isOpen: true, onToggle: noop, onClose: noop };

/**
 * A dropdown menu of a toolbar that shows up as a submenu instead.
 *
 * @param props
 * @param props.store
 * @param props.controls
 * @param props.children
 * @param props.icon
 * @param props.label
 * @param props.toggleProps
 */
export function MenuEntryDropdown( {
	store,
	controls,
	children,
	icon,
	label,
	toggleProps,
}: DropdownEntryProps ) {
	const elementRef = useRef< HTMLSpanElement >( null );
	const {
		section,
		label: shortLabel,
		value,
		optionLabels,
	} = useMenuEntryInfo();
	const isOpen = useIsMenuOpen( store );
	// Content that is not a list, such as a form, is shown as it is.
	const [ isList, setIsList ] = useState( true );
	const [ content, setContent ] = useState< HTMLElement | null >( null );

	useEntry( store, ( id ) => {
		const element = elementRef.current!;
		const hasContent = typeof children === 'function';
		if ( hasContent && isOpen && isList && element.childElementCount ) {
			setIsList( isListOfMenuItems( element ) );
		}
		const groups = [
			...( hasContent && isList ? readMenuItems( element ) : [] ),
			...( controls?.length
				? getGroupsFromControls( controls, { value, optionLabels } )
				: [] ),
		];
		const chosen = value ?? getChosenLabel( groups );
		// Some plugins have no label, so what is chosen has to say it.
		const name = label || chosen || __( 'Settings' );
		return {
			id,
			element,
			section,
			label: shortLabel ?? name,
			name,
			icon: icon ?? undefined,
			value: name === chosen ? undefined : chosen,
			isDisabled: !! toggleProps?.disabled,
			groups,
			setContentElement: hasContent && ! isList ? setContent : undefined,
		};
	} );

	return (
		<>
			<span ref={ elementRef } hidden>
				{ isOpen && isList && children?.( CALLBACKS ) }
			</span>
			{ content && createPortal( children?.( CALLBACKS ), content ) }
		</>
	);
}
