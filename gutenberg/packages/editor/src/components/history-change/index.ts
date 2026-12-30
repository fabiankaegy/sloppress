import { speak } from '@wordpress/a11y';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { getAccessibleBlockLabel, getBlockType } from '@wordpress/blocks';
import { useRegistry } from '@wordpress/data';
import { useEffect } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import { findChange, type BlockChange, type BlockNode } from './find-change';

// With the keys held down, a step follows after about 30 to 90 milliseconds.
const SETTLED = 150;

const TITLE_SELECTOR =
	'.editor-post-title, .wp-block-post-title:not(.wp-block-post-template *)';

function getCanvas(): Document {
	return (
		document.querySelector< HTMLIFrameElement >(
			'iframe[name="editor-canvas"]'
		)?.contentDocument ?? document
	);
}

/**
 * Finds the element of a block. Without a place on the page, for example in a
 * closed Details block, it is the closest block around it that has one.
 *
 * @param clientId The client ID of the block.
 * @return The element.
 */
function getBlockElement( clientId?: string ): Element | null {
	let element =
		( clientId &&
			getCanvas().querySelector( `[data-block="${ clientId }"]` ) ) ||
		null;
	while ( element && ! element.getClientRects().length ) {
		element = element.parentElement?.closest( '[data-block]' ) ?? null;
	}
	return element;
}

/**
 * Whether enough of an element is on the screen to notice a change in it.
 *
 * @param element The element.
 * @return Whether it is visible.
 */
function isVisible( element: Element ): boolean {
	const { top, bottom, height } = element.getBoundingClientRect();
	const { innerHeight } = element.ownerDocument.defaultView!;
	const visible = Math.min( bottom, innerHeight ) - Math.max( top, 0 );
	return visible > 0 && visible >= Math.min( height, 48 );
}

function getMessage( isUndo: boolean, change: string ): string {
	// The start of a long text is enough to know which one it is.
	const what =
		change.length > 100 ? `${ change.slice( 0, 100 ).trimEnd() }…` : change;
	return isUndo
		? /* translators: %s: What has changed, such as "Title". */
			sprintf( __( 'Undone: %s' ), what )
		: /* translators: %s: What has changed, such as "Title". */
			sprintf( __( 'Redone: %s' ), what );
}

/**
 * Shows what undo and redo have changed. When it is not on the screen, the
 * canvas scrolls there and marks it for a moment. When it is, nothing moves.
 * Screen readers hear what it was in both cases.
 */
export default function HistoryChange() {
	const registry = useRegistry();

	useEffect( () => {
		const { getHistoryStep, getEditedPostAttribute } = unlock(
			registry.select( editorStore )
		);
		const { getBlockOrder, getBlockName, getBlockAttributes } =
			registry.select( blockEditorStore );
		const { flashBlock } = registry.dispatch( blockEditorStore );

		// `getBlocks()` leaves out the blocks of other entities.
		const getTree = ( rootClientId?: string ): BlockNode[] =>
			getBlockOrder( rootClientId ).map( ( clientId ) => ( {
				clientId,
				name: getBlockName( clientId )!,
				attributes: getBlockAttributes( clientId )!,
				innerBlocks: getTree( clientId ),
			} ) );

		let step = getHistoryStep();
		let timeout: number | undefined;
		let stopLooking: ( () => void ) | undefined;
		let release: ( () => void ) | undefined;

		// The caret comes back with a step, and the browser jumps to it. With
		// the keys held down, the canvas would jump with each step. So it stays
		// where it is until the last one, and then moves once.
		function hold() {
			const view = getCanvas().defaultView!;
			const { scrollX: left, scrollY: top } = view;
			const stay = () =>
				view.scrollTo( { left, top, behavior: 'instant' } );
			view.addEventListener( 'scroll', stay );
			release = () => {
				release = undefined;
				view.removeEventListener( 'scroll', stay );
				stay();
			};
		}

		function show(
			{ clientIds, removed, neighbor }: BlockChange,
			hasTitle: boolean,
			isUndo: boolean
		) {
			release?.();

			let elements: ( Element | null )[] = [];
			let message: string;
			if ( clientIds.length ) {
				const [ clientId ] = clientIds;
				elements = clientIds.map( getBlockElement );
				message = getMessage(
					isUndo,
					clientIds.length > 1
						? sprintf(
								/* translators: %d: The number of blocks. */
								_n( '%d block', '%d blocks', clientIds.length ),
								clientIds.length
							)
						: getAccessibleBlockLabel(
								getBlockType( getBlockName( clientId )! ),
								getBlockAttributes( clientId )!
							)
				);
			} else if ( removed ) {
				elements = [ getBlockElement( neighbor ) ];
				message = sprintf(
					/* translators: %d: The number of blocks. */
					_n( '%d block removed.', '%d blocks removed.', removed ),
					removed
				);
			} else if ( hasTitle ) {
				elements = [ getCanvas().querySelector( TITLE_SELECTOR ) ];
				message = getMessage( isUndo, __( 'Title' ) );
			} else {
				message = getMessage( isUndo, __( 'Settings of the post' ) );
			}
			speak( message );

			const places = elements.filter( ( element ) => !! element );
			if ( ! places.length || places.some( isVisible ) ) {
				return;
			}
			const [ place ] = places;
			const view = place.ownerDocument.defaultView!;
			place.scrollIntoView( {
				block:
					place.getBoundingClientRect().height > view.innerHeight
						? 'start'
						: 'center',
				behavior: view.matchMedia( '(prefers-reduced-motion: reduce)' )
					.matches
					? 'instant'
					: 'smooth',
			} );
			const marked = place.getAttribute( 'data-block' );
			// Next to a block that is gone, there is nothing to mark.
			if ( marked && clientIds.length ) {
				flashBlock( marked, 1200 );
			}
		}

		const unsubscribe = registry.subscribe( () => {
			const nextStep = getHistoryStep();
			if ( nextStep === step || ! nextStep ) {
				return;
			}
			step = nextStep;
			// The step is announced before it happens, so this is the old state.
			const blocks = getTree();
			const title = getEditedPostAttribute( 'title' );
			// Compares as soon as the step is there. A moment later, other
			// blocks can be different too, such as a menu that has loaded.
			let change = findChange( blocks, blocks );
			stopLooking?.();
			stopLooking = registry.subscribe( () => {
				change = findChange( blocks, getTree() );
				if ( change.clientIds.length || change.removed ) {
					stopLooking?.();
				}
			}, blockEditorStore );
			if ( ! release ) {
				hold();
			}
			window.clearTimeout( timeout );
			timeout = window.setTimeout( () => {
				stopLooking?.();
				show(
					change,
					title !== getEditedPostAttribute( 'title' ),
					nextStep.type === 'undo'
				);
			}, SETTLED );
		}, editorStore );

		return () => {
			unsubscribe();
			stopLooking?.();
			window.clearTimeout( timeout );
			release?.();
		};
	}, [ registry ] );

	return null;
}
