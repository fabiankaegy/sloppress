import { useEffect, useReducer, useRef } from '@wordpress/element';
import type {
	FocusEvent,
	KeyboardEvent,
	MouseEvent,
	PointerEvent,
} from 'react';

const ROW = '[role="row"]';

/** The element of an item that gets the focus, in the list layout of `DataViews`. */
const ITEM = '.dataviews-view-list__item';

const FIELD =
	'form :is(input, textarea, select, button):not(:disabled, [aria-hidden="true"], [type="hidden"])';

const isVisible = ( element: HTMLElement | null ) =>
	!! element && element.offsetParent !== null;

/**
 * Connects the list layout of `DataViews` with a panel that shows the selected item. It does
 * not know what the items are, and calls them by their place in the list.
 *
 * The arrow keys move through the list, and the panel follows. Enter moves the focus into the
 * panel, and Escape moves it back.
 *
 * @param options
 * @param options.isDetailOpen Whether the panel shows when there is no room for both.
 * @param options.isLoading    Whether the panel still has the item before.
 * @param options.getUrl       Returns the address of an item, for a new tab.
 * @param options.onIntent     Called when someone may open an item soon, and with -1 when not.
 * @param options.onMove       Called when the arrow keys move to an item. Returns whether that is possible.
 * @param options.onEnter      Called when someone opens an item with the keyboard. Returns whether that is possible.
 * @return The properties for the elements around the list and around the item, and `focusDetail()`.
 */
export function useListAndDetail( {
	isDetailOpen,
	isLoading,
	getUrl,
	onIntent,
	onMove,
	onEnter,
}: {
	isDetailOpen: boolean;
	isLoading: boolean;
	getUrl: ( index: number ) => string;
	onIntent: ( index: number ) => void;
	onMove: ( index: number ) => boolean;
	onEnter: ( index: number ) => boolean;
} ) {
	const listRef = useRef< HTMLDivElement >( null );
	const detailRef = useRef< HTMLDivElement >( null );
	/** What gets the focus when the item has loaded. */
	const focusTargetRef = useRef< 'field' | 'panel' | null >( null );
	/** Whether an arrow key was the last thing that someone used in the list. */
	const isMovingRef = useRef( false );
	// The effect below also has to run for the item that is there already.
	const [ , checkFocus ] = useReducer( ( count: number ) => count + 1, 0 );

	const getIndex = (
		{ target }: { target: EventTarget },
		selector = ITEM
	) => {
		const row = ( target as Element ).closest( selector )?.closest( ROW );
		return row
			? Array.from( listRef.current!.querySelectorAll( ROW ) ).indexOf(
					row
				)
			: -1;
	};

	const focusList = () =>
		(
			listRef.current?.querySelector< HTMLElement >(
				`.is-selected ${ ITEM }`
			) ??
			listRef.current?.querySelector< HTMLElement >(
				`${ ITEM }[tabindex="0"]`
			)
		)?.focus();

	/** Moves the focus into the detail, when it is there. */
	const focusDetail = () => {
		focusTargetRef.current = 'field';
		checkFocus();
	};

	// Without room for both, what had the focus is gone after a change.
	const wasDetailOpenRef = useRef( isDetailOpen );
	useEffect( () => {
		if ( wasDetailOpenRef.current === isDetailOpen ) {
			return;
		}
		wasDetailOpenRef.current = isDetailOpen;
		if ( isDetailOpen && ! isVisible( listRef.current ) ) {
			// Not a field, because that would open the keyboard of a phone.
			focusTargetRef.current ??= 'panel';
		} else if ( ! isDetailOpen && ! isVisible( detailRef.current ) ) {
			focusList();
		}
	}, [ isDetailOpen ] );

	useEffect( () => {
		const target = focusTargetRef.current;
		const detail = detailRef.current;
		if ( target && detail && ! isLoading ) {
			focusTargetRef.current = null;
			const field =
				target === 'field' &&
				detail.querySelector< HTMLElement >( FIELD );
			( field || detail ).focus();
		}
	} );

	return {
		focusDetail,
		list: {
			ref: listRef,
			onPointerOver: ( event: PointerEvent ) =>
				onIntent( getIndex( event, ROW ) ),
			onPointerLeave: () => onIntent( -1 ),
			onPointerDown: () => {
				isMovingRef.current = false;
			},
			onFocus: ( event: FocusEvent ) => {
				const index = isMovingRef.current ? getIndex( event ) : -1;
				if (
					index !== -1 &&
					// It is not there yet while the page loads.
					( ! detailRef.current || isVisible( detailRef.current ) ) &&
					! onMove( index )
				) {
					focusList();
				}
			},
			onKeyDownCapture: ( event: KeyboardEvent ) => {
				isMovingRef.current = /^(Arrow|Page|Home|End)/.test(
					event.key
				);
				const index = event.key === 'Enter' ? getIndex( event ) : -1;
				if ( index !== -1 ) {
					event.preventDefault();
					event.stopPropagation();
					if ( onEnter( index ) ) {
						focusDetail();
					}
				}
			},
			onClickCapture: ( event: MouseEvent ) => {
				const index =
					event.metaKey || event.ctrlKey ? getIndex( event ) : -1;
				if ( index !== -1 ) {
					event.preventDefault();
					event.stopPropagation();
					window.open( getUrl( index ), '_blank' );
				}
			},
		},
		detail: {
			ref: detailRef,
			tabIndex: -1,
			onKeyDown: ( event: KeyboardEvent ) => {
				if (
					event.key === 'Escape' &&
					! event.defaultPrevented &&
					// Not in a popover or a dialog of the detail.
					event.currentTarget.contains( event.target as Node ) &&
					isVisible( listRef.current )
				) {
					focusList();
				}
			},
		},
	};
}
