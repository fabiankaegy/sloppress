import { flushSync } from '@wordpress/element';
import { isRTL } from '@wordpress/i18n';

/**
 * All movements of the admin app. The real content is always in its last place and can
 * be used at once. What moves is only its picture, and a copy of the screen from before.
 *
 * The durations and curves are the design tokens, so this file has no numbers for them.
 */
const DURATIONS = {
	/** Something goes away. */
	leave: 'var(--wpds-motion-duration-sm)',
	/** Something comes in. */
	enter: 'var(--wpds-motion-duration-md)',
	/** A panel changes its size. */
	resize: 'var(--wpds-motion-duration-lg)',
};
const EASING = 'var(--wpds-motion-easing-expressive)';

/** How far content moves when the user goes into something, in pixels. */
const STEP = 24;

const APP = '#wp-admin-app';
const COPY_CLASS = 'admin-app-copy';
const PANEL = '.admin-app__panel';
const SURFACE = '.admin-app__surface';
/** What moves in a screen. The surface behind it stays. */
const CONTENT = '.admin-app__page > *';

/**
 * How one screen replaces another: the content fades, or it also moves a step, because the
 * user goes into something or comes back out of it.
 */
export type Movement = 'fade' | 'in' | 'out';

/** The copy of the screen that is about to go away. */
let nextCopy: HTMLElement | undefined;

/** How far the elements of a copy were scrolled. That only works on the page. */
const copyOffsets = new WeakMap<
	HTMLElement,
	[ HTMLElement, number, number ][]
>();

/** What moves now. */
let animations: Animation[] = [];

const canMove = () =>
	! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

/**
 * Returns the value of a token, because the Web Animations API does not read `var()` in the
 * options of an animation.
 *
 * @param token The token as `var()`. The build adds its default value as the second part.
 */
function getToken( token: string ) {
	const [ , name, defaultValue = '' ] =
		token.match( /^var\(\s*(--[\w-]+)\s*(?:,\s*(.+))?\)$/ ) ?? [];
	return (
		window
			.getComputedStyle( document.documentElement )
			.getPropertyValue( name )
			.trim() || defaultValue
	);
}

/**
 * Returns a duration in milliseconds.
 *
 * @param name The name of the duration.
 */
function getDuration( name: keyof typeof DURATIONS ) {
	const value = getToken( DURATIONS[ name ] );
	return ( parseFloat( value ) || 0 ) * ( value.endsWith( 'ms' ) ? 1 : 1000 );
}

function animate(
	element: Element,
	keyframes: Keyframe[],
	duration: keyof typeof DURATIONS,
	options: KeyframeAnimationOptions = {}
) {
	const animation = element.animate( keyframes, {
		duration: getDuration( duration ),
		easing: getToken( EASING ) || 'ease-out',
		...options,
	} );
	animations.push( animation );
	return animation;
}

/**
 * Copies the screen as it looks right now, also in the middle of a movement.
 *
 * @return The copy, which nobody can use.
 */
function copyScreen(): HTMLElement | undefined {
	const app = document.querySelector< HTMLElement >( APP );
	if ( ! app || ! canMove() ) {
		return undefined;
	}
	const copy = app.cloneNode( true ) as HTMLElement;
	const elements = Array.from( app.querySelectorAll< HTMLElement >( '*' ) );
	const copies = Array.from( copy.querySelectorAll< HTMLElement >( '*' ) );
	const offsets: [ HTMLElement, number, number ][] = [];
	elements.forEach( ( { scrollTop, scrollLeft }, index ) => {
		if ( scrollTop || scrollLeft ) {
			offsets.push( [ copies[ index ], scrollTop, scrollLeft ] );
		}
	} );
	for ( const { effect } of app.getAnimations( { subtree: true } ) ) {
		const { target, pseudoElement } = effect as KeyframeEffect;
		const index = elements.indexOf( target as HTMLElement );
		if ( index >= 0 && ! pseudoElement ) {
			const { opacity, transform, clipPath } = window.getComputedStyle(
				target!
			);
			Object.assign( copies[ index ].style, {
				opacity,
				transform,
				clipPath,
			} );
		}
	}
	copy.querySelectorAll(
		'script, iframe, video, audio, .admin-app__progress, .admin-app__snackbars'
	).forEach( ( element ) => element.remove() );
	// Otherwise the buttons of the new screen with the same name would lose their choice.
	copy.querySelectorAll( '[type="radio"]' ).forEach( ( element ) =>
		element.removeAttribute( 'name' )
	);
	copy.classList.add( COPY_CLASS );
	copy.inert = true;
	copy.setAttribute( 'aria-hidden', 'true' );
	copyOffsets.set( copy, offsets );
	// Reading it later would make the browser calculate the new screen twice.
	copy.style.top = `${ app.offsetTop }px`;
	return copy;
}

/**
 * Shows a copy over the app.
 *
 * @param copy The copy.
 */
function showCopy( copy: HTMLElement ) {
	const app = document.querySelector< HTMLElement >( APP )!;
	// After the app, so that scripts that look for an ID find the one of the new screen. And after
	// everything else, because plugins have styles that depend on what is before an element. The
	// browser would calculate all that comes after the copy again. An older copy stays on top.
	app.parentElement!.insertBefore(
		copy,
		app.parentElement!.querySelector( `:scope > .${ COPY_CLASS }` )
	);
	copyOffsets.get( copy )?.forEach( ( [ element, top, left ] ) => {
		element.scrollTop = top;
		element.scrollLeft = left;
	} );
}

const fadeOut = ( element: Element ) =>
	animate( element, [ { opacity: 0 } ], 'leave', {
		easing: 'linear',
		fill: 'forwards',
	} );

/**
 * Shows content after the old one is gone.
 *
 * @param element The content.
 * @param step    How far it comes from, in pixels.
 */
const fadeIn = ( element: Element, step = 0 ) =>
	animate(
		element,
		[ { opacity: 0, ...( step && { transform: moveBy( step ) } ) }, {} ],
		'enter',
		{ delay: getDuration( 'leave' ), fill: 'backwards' }
	);

function stopMovement() {
	animations.forEach( ( animation ) => animation.cancel() );
	animations = [];
}

const moveBy = ( distance: number ) =>
	`translateX(${ isRTL() ? -distance : distance }px)`;

/** Keeps a copy of the current screen for `showMovement()`. Call it before the app changes. */
export function rememberScreen() {
	nextCopy = copyScreen();
}

/** Tells whether the page of the last screen was scrolled. Without a copy, it could be. */
export const wasScrolled = () =>
	! nextCopy ||
	copyOffsets
		.get( nextCopy )!
		.some( ( [ element ] ) => element.matches( '.admin-app__page' ) );

/**
 * Moves from the content of a copy to the one that is on the page now. The surface stays,
 * and the old content is gone before the new one is readable.
 *
 * @param copy The copy of what was there before.
 * @param step How far the new content comes from, in pixels.
 */
function replaceContent( copy: HTMLElement, step: number ) {
	const remove = () => copy.remove();
	showCopy( copy );
	fadeOut( copy ).finished.then( remove, remove );
	if ( step ) {
		copy.querySelectorAll( CONTENT ).forEach( ( element ) =>
			animate( element, [ { transform: moveBy( -step ) } ], 'leave', {
				fill: 'forwards',
			} )
		);
	}
	document
		.querySelectorAll( `${ APP }:not(.${ COPY_CLASS }) ${ CONTENT }` )
		.forEach( ( element ) => fadeIn( element, step ) );
}

/**
 * Moves from the screen that `rememberScreen()` kept to the one that is on the page now.
 *
 * @param movement How to move.
 */
export function showMovement( movement: Movement ) {
	const copy = nextCopy;
	nextCopy = undefined;
	stopMovement();
	if ( copy ) {
		replaceContent( copy, { fade: 0, in: STEP, out: -STEP }[ movement ] );
	}
}

const getPanels = ( parent: ParentNode ) =>
	Array.from( parent.querySelectorAll< HTMLElement >( PANEL ) );

/** Where a panel starts and ends in the surface, in the direction of the text. */
interface Edges {
	start: number;
	end: number;
}

function getEdges( panel: HTMLElement ): Edges {
	const { offsetLeft, offsetWidth, offsetParent } = panel;
	const start = isRTL()
		? ( offsetParent?.clientWidth ?? 0 ) - offsetLeft - offsetWidth
		: offsetLeft;
	return { start, end: start + offsetWidth };
}

/**
 * Returns the edges that a panel has right now, also while they move.
 *
 * @param panel The panel.
 */
function getVisibleEdges( panel: HTMLElement ): Edges {
	const { start, end } = getEdges( panel );
	const [ inset ] = window
		.getComputedStyle( panel )
		.clipPath.split( 'round' );
	const [ , right = 0, , left = right ] = (
		inset.match( /-?[\d.]+(?=px)/g ) ?? []
	).map( Number );
	return isRTL()
		? { start: start + right, end: end - left }
		: { start: start + left, end: end - right };
}

/**
 * Moves the edges of a panel. Its content stays where it is.
 *
 * @param panel The panel.
 * @param from  The edges at the beginning.
 * @param to    The edges at the end.
 */
function moveEdges( panel: HTMLElement, from: Edges, to: Edges ) {
	const { start, end } = getEdges( panel );
	return animate(
		panel,
		[ from, to ].map( ( edges ) => ( {
			clipPath: getClip( edges.start - start, end - edges.end ),
		} ) ),
		'resize',
		{ fill: panel.closest( `.${ COPY_CLASS }` ) ? 'forwards' : 'none' }
	);
}

const getClip = ( start: number, end: number ) =>
	`inset(0 ${ isRTL() ? start : end }px 0 ${
		isRTL() ? end : start
	}px round var(--wpds-border-radius-xl))`;

/**
 * Changes the panels of a screen: a panel opens or closes, or the frame splits into panels.
 *
 * The edge between two panels moves, and a panel that opens or closes is on the other side
 * of it. The surfaces never fade. The old content does, and then the new one comes in.
 * Without room for more than one panel, they replace each other like screens. When all
 * panels stay as they are, nothing moves.
 *
 * @param update Changes the state of the components.
 */
export function movePanels( update: () => void ) {
	const app = document.querySelector( APP );
	const copy = copyScreen();
	if ( ! app || ! copy ) {
		update();
		return;
	}
	const surface = copy.querySelector< HTMLElement >( SURFACE )!;
	const copies = getPanels( copy );
	const gap =
		parseFloat(
			window.getComputedStyle( app.querySelector( SURFACE )! ).columnGap
		) || 0;
	const isOpen = ( panel: HTMLElement ) => !! panel.offsetWidth;
	const before = getPanels( app )
		.map( ( panel, index ) => ( {
			panel,
			copy: copies[ index ],
			edges: getEdges( panel ),
			visible: getVisibleEdges( panel ),
		} ) )
		.filter( ( { panel } ) => isOpen( panel ) );
	before.forEach( ( { visible }, index ) => {
		// While the edge moves, there is a part of the last movement between two panels.
		const next = before[ index + 1 ]?.visible.start ?? 0;
		visible.end = Math.max( visible.end, next - gap );
	} );
	flushSync( update );

	const panels = getPanels( app );
	const after = panels
		.filter( isOpen )
		.map( ( panel ) => ( { panel, edges: getEdges( panel ) } ) );
	const getOld = ( panel?: HTMLElement ) =>
		before.find( ( old ) => old.panel === panel );
	const getNew = ( panel?: HTMLElement ) =>
		after.find( ( item ) => item.panel === panel );
	const hasMoved = ( panel: HTMLElement ) => {
		const [ a, b ] = [ getOld( panel )?.edges, getNew( panel )?.edges ];
		return a?.start !== b?.start || a?.end !== b?.end;
	};
	if (
		! [ ...before, ...after ].some( ( { panel } ) => hasMoved( panel ) )
	) {
		return;
	}

	stopMovement();
	if ( ! after.some( ( { panel } ) => getOld( panel ) ) ) {
		const isBack =
			panels.indexOf( after.at( -1 )?.panel! ) <
			panels.indexOf( before.at( -1 )?.panel! );
		replaceContent( copy, isBack ? -STEP : STEP );
		return;
	}

	showCopy( copy );
	const fades: Animation[] = [];
	const moves: Animation[] = [];
	after.forEach( ( { panel, edges }, index ) => {
		const old = getOld( panel );
		if ( hasMoved( panel ) ) {
			panel
				.querySelectorAll( CONTENT )
				.forEach( ( element ) => fadeIn( element ) );
		}
		let { start, end } = edges;
		if ( old ) {
			end = Math.min( end, start + old.visible.end - old.visible.start );
		} else {
			const previous = getOld( after[ index - 1 ]?.panel );
			const next = getOld( after[ index + 1 ]?.panel );
			if ( previous ) {
				start = previous.visible.end + gap;
			} else if ( next ) {
				end = next.visible.start - gap;
			}
		}
		if ( start !== edges.start || end !== edges.end ) {
			moveEdges( panel, { start, end }, edges );
		}
	} );

	// The copy of the surface that gets smaller, after its content is gone.
	let restStart = 0;
	const hidden: HTMLElement[] = [];
	before.forEach( ( old, index ) => {
		if ( ! hasMoved( old.panel ) ) {
			old.copy.style.visibility = 'hidden';
			return;
		}
		old.copy
			.querySelectorAll( CONTENT )
			.forEach( ( element ) => fades.push( fadeOut( element ) ) );
		const current = getNew( old.panel );
		let { start, end } = old.visible;
		if ( current ) {
			const width = current.edges.end - current.edges.start;
			if ( width >= end - start ) {
				hidden.push( old.copy );
				return;
			}
			end = start + width;
			restStart = current.edges.end;
		} else {
			const previous = getNew( before[ index - 1 ]?.panel );
			const next = getNew( before[ index + 1 ]?.panel );
			if ( previous ) {
				start = previous.edges.end + gap;
			} else if ( next ) {
				end = next.edges.start - gap;
			}
		}
		moves.push( moveEdges( old.copy, old.visible, { start, end } ) );
	} );

	const getFinished = ( list: Animation[] ) =>
		Promise.all( list.map( ( { finished } ) => finished ) );
	const remove = () => copy.remove();
	getFinished( fades ).then( () => {
		// The new content is below it.
		hidden.forEach( ( { style } ) => ( style.visibility = 'hidden' ) );
		if ( restStart ) {
			surface.style.clipPath = isRTL()
				? `inset(0 ${ restStart }px 0 0)`
				: `inset(0 0 0 ${ restStart }px)`;
		}
	}, remove );
	getFinished( moves ).then( remove, remove );
}
