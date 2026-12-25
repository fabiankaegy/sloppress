import type { FocusEvent, PointerEvent, RefObject } from 'react';
import { hasBlockSupport } from '@wordpress/blocks';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useRef } from '@wordpress/element';
import { __unstableUseShortcutEventMatch as useShortcutEventMatch } from '@wordpress/keyboard-shortcuts';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';

const MODIFIERS = [ 'Alt', 'Control', 'Meta', 'Shift' ];

/**
 * Whether a type of block has styles that can be changed next to it.
 *
 * @param name Name of the block.
 * @return Whether there are any.
 */
export function hasQuickStyles( name: string ) {
	return [ 'color', 'typography', 'spacing', '__experimentalBorder' ].some(
		( support ) => hasBlockSupport( name, support )
	);
}

/**
 * Opens the most used styles with the keyboard: of the block below the pointer
 * when that was used last, and otherwise of the selected block.
 *
 * @param contentRef Ref of the content in the canvas.
 * @return Props for the element around the canvas.
 */
export default function useQuickStylesShortcut(
	contentRef?: RefObject< HTMLElement | null >
) {
	const isMatch = useShortcutEventMatch();
	const {
		canEditBlock,
		getBlockEditingMode,
		getBlockName,
		getQuickStyles,
		getSelectedBlockClientId,
		isZoomOut,
	} = unlock( useSelect( blockEditorStore ) );
	const { closeQuickStyles, openQuickStyles, selectBlock } = unlock(
		useDispatch( blockEditorStore )
	);
	// It closes with the selection, also when the block goes away.
	const isOutdated = useSelect( ( select ) => {
		const store = unlock( select( blockEditorStore ) );
		const current = store.getQuickStyles();
		return !! current && ! store.isBlockSelected( current.clientId );
	}, [] );
	useEffect( () => {
		if ( isOutdated ) {
			closeQuickStyles();
		}
	}, [ isOutdated, closeQuickStyles ] );

	// Only written while the pointer moves, so that this costs nothing.
	const pointerRef = useRef< { x: number; y: number } | null >( null );

	const onKeyDown = ( event: KeyboardEvent ) => {
		if ( ! isMatch( 'core/block-editor/quick-styles', event ) ) {
			if ( ! MODIFIERS.includes( event.key ) ) {
				pointerRef.current = null;
			}
			return;
		}
		if ( event.defaultPrevented || isZoomOut() ) {
			return;
		}

		const canStyle = ( clientId: string ) =>
			canEditBlock( clientId ) &&
			getBlockEditingMode( clientId ) === 'default' &&
			hasQuickStyles( getBlockName( clientId ) );
		const canvas = contentRef?.current?.ownerDocument;
		const frame = canvas?.defaultView?.frameElement;
		const selected = getSelectedBlockClientId();

		// Rather the block around it than nothing, such as for a synced pattern.
		let element =
			pointerRef.current && ( ! frame || frame.matches( ':hover' ) )
				? canvas
						?.elementFromPoint(
							pointerRef.current.x,
							pointerRef.current.y
						)
						?.closest< HTMLElement >( '[data-block]' )
				: null;
		while ( element && ! canStyle( element.dataset.block! ) ) {
			element = element.parentElement?.closest( '[data-block]' );
		}

		const clientId =
			element?.dataset.block ??
			( selected && canStyle( selected ) ? selected : undefined );
		if ( ! clientId ) {
			return;
		}

		// The key does nothing else, such as adding a line to the text.
		event.preventDefault();
		event.stopPropagation();

		if ( getQuickStyles() ) {
			closeQuickStyles();
			return;
		}
		if ( clientId !== selected ) {
			selectBlock( clientId, null );
		}
		const rect = frame?.getBoundingClientRect();
		openQuickStyles(
			clientId,
			element && pointerRef.current
				? {
						x: pointerRef.current.x + ( rect?.x ?? 0 ),
						y: pointerRef.current.y + ( rect?.y ?? 0 ),
					}
				: undefined
		);
	};

	const onKeyDownRef = useRef( onKeyDown );
	useEffect( () => {
		onKeyDownRef.current = onKeyDown;
	} );

	// The text in a block listens on the document, and would add a line. So this
	// has to be on the window of the canvas, which is there from the first time
	// that someone points at something or focuses it. The focus can also still
	// be in the sidebar while someone points at a block.
	const viewsRef = useRef( new Map< Window, () => void >() );
	const listen = useCallback( ( view: Window | null ) => {
		if ( ! view || viewsRef.current.has( view ) ) {
			return;
		}
		const listener = ( event: KeyboardEvent ) =>
			onKeyDownRef.current( event );
		view.addEventListener( 'keydown', listener, true );
		viewsRef.current.set( view, () =>
			view.removeEventListener( 'keydown', listener, true )
		);
	}, [] );
	useEffect( () => {
		const views = viewsRef.current;
		listen( window );
		return () => {
			views.forEach( ( stop ) => stop() );
			views.clear();
		};
	}, [ listen ] );

	const onFocus = useCallback(
		( event: FocusEvent ) =>
			listen( event.target.ownerDocument.defaultView ),
		[ listen ]
	);
	const onPointerMove = useCallback(
		( event: PointerEvent ) => {
			listen( ( event.target as Element ).ownerDocument.defaultView );
			if ( event.pointerType !== 'touch' ) {
				pointerRef.current = { x: event.clientX, y: event.clientY };
			}
		},
		[ listen ]
	);

	return { onFocusCapture: onFocus, onPointerMoveCapture: onPointerMove };
}
