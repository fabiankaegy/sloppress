/**
 * Where the offer shows: in the header of a panel, or on top of the canvas.
 */
export type Place = {
	/** The head of the document in the canvas, for the marks. */
	head?: HTMLHeadElement;
	panel?: Element;
	position?: ( typeof POSITIONS )[ number ];
	/** How many of the blocks are not visible without scrolling. */
	outside: number;
};

const POSITIONS = [
	'bottom-center',
	'bottom-end',
	'bottom-start',
	'top-center',
	'top-end',
	'top-start',
] as const;

// The size of the offer on top of the canvas, with the space around it.
const WIDTH = 380;
const HEIGHT = 80;

/**
 * Finds the header of the panel that someone just changed a setting in.
 *
 * @return The header, or undefined when the change came from somewhere else.
 */
function findPanel() {
	const quickStyles = document.querySelector(
		'.block-editor-quick-styles__header'
	);
	if ( quickStyles ) {
		return quickStyles;
	}
	const { activeElement } = document;
	const control = activeElement?.closest( '.components-popover' )
		? // A color is in a popover, and its button in the panel.
			document.querySelector(
				'.block-editor-block-inspector [aria-expanded="true"]'
			)
		: activeElement;
	return (
		control
			?.closest( '.components-tools-panel' )
			?.querySelector( '[data-wp-component="ToolsPanelHeader"]' ) ??
		undefined
	);
}

/**
 * Finds a place for the offer that does not cover any of the blocks.
 *
 * @param content   The content in the canvas.
 * @param clientId  Client ID of the changed block.
 * @param clientIds Client IDs of the matching blocks.
 * @return The place.
 */
export function findPlace(
	content: HTMLElement | null | undefined,
	clientId: string,
	clientIds: string[]
): Place {
	const canvas = content?.ownerDocument;
	const view = canvas?.defaultView;
	if ( ! view ) {
		return { outside: 0, position: 'bottom-center' };
	}
	const { innerHeight: height, innerWidth: width } = view;
	const getRect = ( id: string ) =>
		canvas.getElementById( `block-${ id }` )?.getBoundingClientRect();
	const rects = clientIds.map( getRect ).filter( ( rect ) => !! rect );
	const outside = rects.filter(
		( rect ) => rect.bottom <= 0 || rect.top >= height
	).length;

	const changed = getRect( clientId );
	const all = changed ? [ ...rects, changed ] : rects;
	const isRTL = document.dir === 'rtl';
	const isFree = ( position: string ) => {
		const [ block, inline ] = position.split( '-' );
		const top = block === 'top' ? 0 : height - HEIGHT;
		const isLeft = ( inline === 'start' ) !== isRTL;
		const end = isLeft ? 0 : width - WIDTH;
		const left = inline === 'center' ? ( width - WIDTH ) / 2 : end;
		return ! all.some(
			( rect ) =>
				rect.top < top + HEIGHT &&
				rect.bottom > top &&
				rect.left < left + WIDTH &&
				rect.right > left
		);
	};
	return {
		head: canvas.head,
		panel: findPanel(),
		position: POSITIONS.find( isFree ) ?? 'bottom-center',
		outside,
	};
}
