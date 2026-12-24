import { store as blockEditorStore } from '@wordpress/block-editor';
import { useRefEffect } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	useShortcut,
	store as keyboardShortcutsStore,
} from '@wordpress/keyboard-shortcuts';

const SHORTCUT = 'core/editor/next-mark';

/**
 * Lists the pins in the order of their blocks. Leaves out those of blocks that
 * the canvas does not show.
 *
 * @param layer The element that contains the pins.
 * @return The pins with their blocks.
 */
function getPins( layer: HTMLElement ) {
	const groups = [
		...layer.querySelectorAll< HTMLElement >( '[data-marks]' ),
	];
	const blocks = layer.ownerDocument.querySelectorAll< HTMLElement >(
		groups.map( ( { dataset } ) => dataset.marks ).join()
	);
	return [ ...blocks ]
		.filter( ( block ) => block.getClientRects().length )
		.flatMap( ( block ) => {
			const group = groups.find( ( { dataset } ) =>
				block.matches( dataset.marks! )
			)!;
			return [ ...group.querySelectorAll( 'button' ) ].map( ( pin ) => ( {
				pin,
				block,
			} ) );
		} );
}

/**
 * Moves the focus to a block. Its text can be part of a larger editable
 * element, which gets the focus instead, with the caret in the block.
 *
 * @param block The element of the block.
 */
function focusBlock( block: HTMLElement ) {
	const editable = block.closest< HTMLElement >( '[contenteditable="true"]' );
	( editable ?? block ).focus();
	const selection = block.ownerDocument.getSelection();
	if ( editable && ! block.contains( selection?.anchorNode ?? null ) ) {
		selection?.collapse( block, 0 );
	}
}

/**
 * Lets people reach the pins with the keyboard. A shortcut goes to the next
 * one, from the selected block on. The arrow keys go through them, and Escape
 * returns to the block.
 *
 * @return The ref of the element that contains the pins.
 */
export function useMarkNavigation() {
	const layerRef = useRef< HTMLElement >( null );
	const { getSelectedBlockClientId } = useSelect( blockEditorStore );
	const { registerShortcut, unregisterShortcut } = useDispatch(
		keyboardShortcutsStore
	);

	useEffect( () => {
		registerShortcut( {
			name: SHORTCUT,
			category: 'global',
			description: __( 'Go to the next mark in the content.' ),
			keyCombination: { modifier: 'access', character: 'm' },
		} );
		return () => {
			unregisterShortcut( SHORTCUT );
		};
	}, [ registerShortcut, unregisterShortcut ] );

	const move = useCallback(
		( step: 1 | -1 ) => {
			const layer = layerRef.current!;
			const { ownerDocument } = layer;
			const pins = getPins( layer );
			if ( ! pins.length ) {
				return;
			}
			let index = pins.findIndex(
				( { pin } ) => pin === ownerDocument.activeElement
			);
			if ( index !== -1 ) {
				index += step;
			} else {
				const selected = ownerDocument.querySelector(
					`[data-block="${ getSelectedBlockClientId() }"]`
				);
				index = selected
					? pins.findIndex(
							( { block } ) =>
								selected.contains( block ) ||
								// eslint-disable-next-line no-bitwise
								selected.compareDocumentPosition( block ) &
									selected.DOCUMENT_POSITION_FOLLOWING
						)
					: 0;
			}
			// Firefox does not move the focus of the window by itself.
			ownerDocument.defaultView!.focus();
			pins.at( index % pins.length )!.pin.focus();
		},
		[ getSelectedBlockClientId ]
	);

	useShortcut( SHORTCUT, ( event ) => {
		event.preventDefault();
		move( 1 );
	} );

	// A native listener, because it has to run before those of the canvas.
	return useRefEffect< HTMLElement >(
		( layer ) => {
			layerRef.current = layer;
			function onKeyDown( event: KeyboardEvent ) {
				const { key } = event;
				if (
					key === 'Tab' ||
					event.altKey ||
					event.ctrlKey ||
					event.metaKey
				) {
					return;
				}
				// Otherwise Enter would also split the selected block.
				event.stopPropagation();
				if ( key === 'ArrowDown' || key === 'ArrowUp' ) {
					event.preventDefault();
					move( key === 'ArrowDown' ? 1 : -1 );
				} else if ( key === 'Escape' ) {
					event.preventDefault();
					const mark = getPins( layer ).find(
						( { pin } ) => pin === event.target
					);
					if ( mark ) {
						focusBlock( mark.block );
					}
				}
			}
			layer.addEventListener( 'keydown', onKeyDown );
			return () => layer.removeEventListener( 'keydown', onKeyDown );
		},
		[ move ]
	);
}
