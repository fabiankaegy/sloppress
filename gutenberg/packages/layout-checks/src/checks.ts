/**
 * Checks of how blocks look: they need a browser that has laid out the page, so PHP can not do
 * them. The editor runs them for each version of a component, and a page of the site runs them for
 * agents. They only read, and know nothing about the editor.
 */
import { __, sprintf } from '@wordpress/i18n';
import { colord, extend, type Colord } from 'colord';
import a11yPlugin from 'colord/plugins/a11y';

extend( [ a11yPlugin ] );

export type ProblemType =
	'overflow' | 'cut-text' | 'contrast' | 'small-target' | 'only-color';

export interface LayoutProblem {
	type: ProblemType;
	/** The element of the block. */
	block: Element;
	/** What is wrong, in one sentence. */
	message: string;
}

export interface CheckOptions {
	/** Finds the elements of blocks. */
	blockSelector: string;
	/** What visitors do not see, such as a hint in the editor. */
	ignoredSelector?: string;
}

// Rounding, and what nobody sees.
const TOLERANCE = 2;
// WCAG 2.2, 2.5.8.
const TARGET_SIZE = 24;
const TARGETS =
	'a[href], button, input:not([type="hidden"]), select, textarea, summary, [role="button"], [role="tab"], .wp-block-button__link';
// What is closed or there for screen readers only.
const UNSEEN = '[hidden], [inert], details:not([open]) > :not(summary)';

const getExcerpt = ( element: Element ) => {
	const text = ( element.textContent ?? '' ).trim().replace( /\s+/g, ' ' );
	return text.length > 40 ? `${ text.slice( 0, 39 ).trim() }…` : text;
};

const isClipped = ( value: string ) => value !== 'visible';

interface Context {
	view: Window;
	getStyle: ( element: Element ) => CSSStyleDeclaration;
	isSeen: ( element: Element ) => boolean;
}

function createContext(
	root: Element,
	{ ignoredSelector }: CheckOptions
): Context {
	const view = root.ownerDocument.defaultView!;
	const styles = new Map< Element, CSSStyleDeclaration >();
	const getStyle = ( element: Element ) => {
		let style = styles.get( element );
		if ( ! style ) {
			style = view.getComputedStyle( element );
			styles.set( element, style );
		}
		return style;
	};
	const unseen = [ UNSEEN, ignoredSelector ].filter( Boolean ).join();
	const isSeen = ( element: Element ) => {
		const { width, height } = element.getBoundingClientRect();
		return (
			// Text for screen readers is 1 pixel large.
			width > 1 &&
			height > 1 &&
			getStyle( element ).visibility === 'visible' &&
			Number( getStyle( element ).opacity ) > 0 &&
			! element.closest( unseen )
		);
	};
	return { view, getStyle, isSeen };
}

// Elements that have text of their own, and not only in others.
const getTexts = ( root: Element ) =>
	[ root, ...root.querySelectorAll( '*' ) ].filter(
		( element ) =>
			! [ 'STYLE', 'SCRIPT', 'NOSCRIPT', 'TEMPLATE' ].includes(
				element.tagName
			) &&
			[ ...element.childNodes ].some(
				( node ) =>
					node.nodeType === node.TEXT_NODE && node.nodeValue?.trim()
			)
	);

// Something is wider than the screen, so people scroll to the side.
function findOverflow(
	root: Element,
	{ getStyle, isSeen, view }: Context,
	{ blockSelector }: CheckOptions
) {
	const width = view.document.documentElement.clientWidth;
	const isScroller = ( element: Element ) =>
		isClipped( getStyle( element ).overflowX );
	const found: Element[] = [];
	for ( const block of root.querySelectorAll( blockSelector ) ) {
		const { left, right } = block.getBoundingClientRect();
		if ( right <= width + TOLERANCE && left >= -TOLERANCE ) {
			continue;
		}
		let parent = block.parentElement;
		while ( parent && parent !== root && ! isScroller( parent ) ) {
			parent = parent.parentElement;
		}
		if (
			isSeen( block ) &&
			( ! parent || parent === root ) &&
			// The one inside is what does not fit.
			! [ ...block.querySelectorAll( blockSelector ) ].some(
				( inner ) =>
					inner.getBoundingClientRect().right > width + TOLERANCE
			)
		) {
			found.push( block );
		}
	}
	return found.map( ( block ) => ( {
		type: 'overflow' as const,
		block,
		message: sprintf(
			/* translators: %d: A number of pixels. */
			__(
				'This is %d px wider than the screen, so the page scrolls to the side.'
			),
			Math.ceil( block.getBoundingClientRect().right - width )
		),
	} ) );
}

// A text is cut off, or goes over the edge of the box around it.
function findCutText( element: Element, root: Element, context: Context ) {
	const { getStyle } = context;
	const range = element.ownerDocument.createRange();
	range.selectNodeContents( element );
	const style = getStyle( element );
	// Someone wants it to end with dots.
	if (
		style.textOverflow === 'ellipsis' ||
		( style.webkitLineClamp && style.webkitLineClamp !== 'none' )
	) {
		return undefined;
	}
	const text = range.getBoundingClientRect();
	for (
		let box: Element | null = element;
		box && root.contains( box );
		box = box.parentElement
	) {
		const { overflowX, overflowY, position } = getStyle( box );
		const { left, right, top, bottom } = box.getBoundingClientRect();
		const isOver = {
			x: text.right > right + TOLERANCE || text.left < left - TOLERANCE,
			// Glyphs are often taller than a tight line.
			y:
				text.bottom > bottom + parseFloat( style.fontSize ) / 2 ||
				text.top < top - parseFloat( style.fontSize ) / 2,
		};
		if (
			( isOver.x && [ 'hidden', 'clip' ].includes( overflowX ) ) ||
			( isOver.y && [ 'hidden', 'clip' ].includes( overflowY ) )
		) {
			return sprintf(
				/* translators: %s: The start of a text. */
				__( 'The text “%s” is cut.' ),
				getExcerpt( element )
			);
		}
		if ( isClipped( overflowX ) || isClipped( overflowY ) ) {
			return undefined;
		}
		if ( isOver.x || isOver.y ) {
			return sprintf(
				/* translators: %s: The start of a text. */
				__( 'The text “%s” runs out of its box.' ),
				getExcerpt( element )
			);
		}
		if ( position === 'absolute' || position === 'fixed' ) {
			return undefined;
		}
	}
	return undefined;
}

/**
 * Returns the color behind an element, or nothing when only a person can say it, such as for a
 * text on an image.
 * @param element
 * @param root0
 * @param root0.getStyle
 */
function getBackground( element: Element, { getStyle }: Context ) {
	const layers: Colord[] = [];
	for (
		let current: Element | null = element;
		current;
		current = current.parentElement
	) {
		const { backgroundColor, backgroundImage, opacity, position } =
			getStyle( current );
		if (
			backgroundImage !== 'none' ||
			Number( opacity ) < 1 ||
			current.classList.contains( 'wp-block-cover' )
		) {
			return undefined;
		}
		const color = colord( backgroundColor );
		// Browsers return new color spaces as they are.
		if ( ! color.isValid() ) {
			return undefined;
		}
		if ( color.alpha() > 0 ) {
			layers.push( color );
		}
		if ( color.alpha() === 1 ) {
			break;
		}
		if (
			current !== current.ownerDocument.body &&
			[ 'absolute', 'fixed' ].includes( position )
		) {
			// It can be on top of anything.
			return undefined;
		}
	}
	return layers.reduceRight( blend, colord( '#fff' ) );
}

const blend = ( below: Colord, above: Colord ) => {
	const { r, g, b, a } = above.toRgb();
	const base = below.toRgb();
	const mix = ( top: number, bottom: number ) =>
		Math.round( top * a + bottom * ( 1 - a ) );
	return colord( {
		r: mix( r, base.r ),
		g: mix( g, base.g ),
		b: mix( b, base.b ),
	} );
};

// A text is hard to read on its background.
function findLowContrast( element: Element, context: Context ) {
	const { color, fontSize, fontWeight } = context.getStyle( element );
	const text = colord( color );
	const background = text.isValid() && getBackground( element, context );
	if ( ! background ) {
		return undefined;
	}
	const size = parseFloat( fontSize );
	const isLarge = size >= 24 || ( size >= 18.66 && +fontWeight >= 700 );
	const needed = isLarge ? 3 : 4.5;
	const contrast = blend( background, text ).contrast( background );
	return contrast < needed
		? sprintf(
				/* translators: 1: The start of a text. 2: A number, such as 2.9. 3: The number it should be at least. */
				__(
					'“%1$s” is hard to read: its contrast is %2$s, and should be %3$s.'
				),
				getExcerpt( element ),
				// Never rounded up to what is enough.
				( Math.floor( contrast * 10 ) / 10 ).toFixed( 1 ),
				String( needed )
			)
		: undefined;
}

// Something to tap is small, and so close to another one that people hit the wrong one.
function findSmallTargets( root: Element, context: Context ) {
	const targets = [ ...root.querySelectorAll( TARGETS ) ].filter(
		context.isSeen
	);
	const rects = targets.map( ( target ) => target.getBoundingClientRect() );
	const isSmall = ( { width, height }: DOMRect ) =>
		width < TARGET_SIZE - 0.5 || height < TARGET_SIZE - 0.5;
	return targets.flatMap( ( target, index ) => {
		const rect = rects[ index ];
		// A link in a sentence has the height of its line.
		const isInText =
			context.getStyle( target ).display === 'inline' &&
			( target.parentElement?.textContent ?? '' ).trim() !==
				( target.textContent ?? '' ).trim();
		if ( ! isSmall( rect ) || isInText ) {
			return [];
		}
		const x = rect.left + rect.width / 2;
		const y = rect.top + rect.height / 2;
		const isClose = rects.some( ( other, otherIndex ) => {
			if (
				otherIndex === index ||
				target.contains( targets[ otherIndex ] ) ||
				targets[ otherIndex ].contains( target )
			) {
				return false;
			}
			if ( isSmall( other ) ) {
				return (
					Math.hypot(
						other.left + other.width / 2 - x,
						other.top + other.height / 2 - y
					) < TARGET_SIZE
				);
			}
			return (
				Math.hypot(
					Math.max( other.left - x, 0, x - other.right ),
					Math.max( other.top - y, 0, y - other.bottom )
				) <
				TARGET_SIZE / 2
			);
		} );
		return isClose
			? {
					element: target,
					message: sprintf(
						/* translators: 1: Width in pixels. 2: Height in pixels. */
						__(
							'This is hard to tap: it is %1$d by %2$d px, and right next to another one.'
						),
						Math.round( rect.width ),
						Math.round( rect.height )
					),
				}
			: [];
	} );
}

/**
 * Finds what is broken in how the blocks look.
 *
 * @param root    The element around the blocks.
 * @param options What a block is.
 * @return The problems, in the order of the page. A block has each type once.
 */
export function findLayoutProblems(
	root: Element,
	options: CheckOptions
): LayoutProblem[] {
	const context = createContext( root, options );
	const blocks: Element[] = [
		...root.querySelectorAll( options.blockSelector ),
	];
	const getBlock = ( element: Element ) =>
		element.closest( options.blockSelector );
	const problems: ( Omit< LayoutProblem, 'block' > & {
		block: Element | null;
	} )[] = findOverflow( root, context, options );
	const add = ( type: ProblemType, element: Element, message?: string ) => {
		if ( message ) {
			problems.push( { type, block: getBlock( element ), message } );
		}
	};
	for ( const element of getTexts( root ) ) {
		if ( context.isSeen( element ) ) {
			add( 'cut-text', element, findCutText( element, root, context ) );
			add( 'contrast', element, findLowContrast( element, context ) );
		}
	}
	for ( const { element, message } of findSmallTargets( root, context ) ) {
		add( 'small-target', element, message );
	}
	return (
		problems.filter(
			( { block, type }, index ) =>
				block &&
				problems.findIndex(
					( other ) => other.block === block && other.type === type
				) === index
		) as LayoutProblem[]
	 ).sort(
		( a, b ) => blocks.indexOf( a.block ) - blocks.indexOf( b.block )
	);
}

// Everything about the look of an element that is not a color.
const SHAPE = [
	'display',
	'visibility',
	'width',
	'height',
	'fontWeight',
	'fontStyle',
	'fontSize',
	'textDecorationLine',
	'textTransform',
	'borderTopWidth',
	'borderRightWidth',
	'borderBottomWidth',
	'borderLeftWidth',
	'borderTopStyle',
	'borderBottomStyle',
	'outlineStyle',
	'outlineWidth',
	'transform',
	'opacity',
	'backgroundImage',
] as const;
const COLORS = [ 'color', 'backgroundColor', 'borderBottomColor' ] as const;

/**
 * Finds a state that people only notice by its color. Someone who can not tell these colors apart
 * does not know that a tab is selected. Two colors that are very different in brightness are fine.
 *
 * @param block  The block in the state.
 * @param before The same block, without the state.
 * @return Whether there is a difference, and it is one of colors only.
 */
export function differsOnlyInColor( block: Element, before: Element ) {
	const all = ( element: Element ) => [
		element,
		...element.querySelectorAll( '*' ),
	];
	const [ elements, others ] = [ all( block ), all( before ) ];
	if ( elements.length !== others.length ) {
		return false;
	}
	let hasDifference = false;
	for ( const [ index, element ] of elements.entries() ) {
		for ( const pseudo of [ undefined, '::before', '::after' ] ) {
			const [ style, other ] = [ element, others[ index ] ].map(
				( item ) =>
					item.ownerDocument.defaultView!.getComputedStyle(
						item,
						pseudo
					)
			);
			if (
				( pseudo && style.content !== other.content ) ||
				SHAPE.some( ( name ) => style[ name ] !== other[ name ] )
			) {
				return false;
			}
			for ( const name of COLORS ) {
				if ( style[ name ] === other[ name ] ) {
					continue;
				}
				const [ now, then ] = [ style, other ].map( ( item ) =>
					blend( colord( '#fff' ), colord( item[ name ] ) )
				);
				if ( now.contrast( then ) >= 3 ) {
					return false;
				}
				hasDifference = true;
			}
		}
	}
	return hasDifference;
}

export const getOnlyColorMessage = ( state: string ) =>
	sprintf(
		/* translators: %s: Name of a state, such as "Current". */
		__(
			'“%s” only has another color. Add something that everybody can see, such as a line or bold text.'
		),
		state
	);

// An attribute with a value, or a class, in a selector.
const TOKEN = /\[([\w-]+)\s*=\s*["']?([^"'\]]+)["']?\]|\.([\w-]+)/g;

/**
 * Puts a block into a state, with what its selector asks for: an attribute such as
 * `aria-selected="true"`, or a class.
 *
 * @param block    The block.
 * @param selector The selector of the state.
 * @return Whether the block is in the state now.
 */
export function putIntoState( block: Element, selector: string ) {
	// Whatever is expanded shows what was hidden.
	if ( selector.includes( 'aria-expanded="true"' ) ) {
		block
			.querySelectorAll( '[hidden]' )
			.forEach( ( element ) => element.removeAttribute( 'hidden' ) );
	}
	const candidates = [ block, ...block.querySelectorAll( '*' ) ];
	const isInState = () =>
		candidates.some( ( element ) => element.matches( selector ) );
	if ( isInState() ) {
		return true;
	}
	for ( const [ , name, value, className ] of selector.matchAll( TOKEN ) ) {
		for ( const element of candidates ) {
			if ( name ? ! element.hasAttribute( name ) : ! className ) {
				continue;
			}
			const before = element.getAttribute( name ?? 'class' );
			if ( name ) {
				element.setAttribute( name, value );
			} else {
				element.classList.add( className );
			}
			if ( isInState() ) {
				return true;
			}
			if ( before === null ) {
				element.removeAttribute( name ?? 'class' );
			} else {
				element.setAttribute( name ?? 'class', before );
			}
		}
	}
	return false;
}
