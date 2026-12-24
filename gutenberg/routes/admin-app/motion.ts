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
	const app = document.querySelector( APP );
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
	return copy;
}

/**
 * Shows a copy over the app, until it has faded.
 *
 * @param copy The copy.
 */
function showCopy( copy: HTMLElement ) {
	// After the app, so that scripts that look for an ID find the one of the new screen.
	document.querySelector( APP )?.after( copy );
	copyOffsets.get( copy )?.forEach( ( [ element, top, left ] ) => {
		element.scrollTop = top;
		element.scrollLeft = left;
	} );
	animate( copy, [ { opacity: 0 } ], 'leave', {
		easing: 'linear',
		fill: 'forwards',
	} ).finished.then(
		() => copy.remove(),
		() => copy.remove()
	);
}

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

/**
 * Moves from the screen that `rememberScreen()` kept to the one that is on the page now.
 *
 * The old content is gone before the new one is readable.
 *
 * @param movement How to move.
 */
export function showMovement( movement: Movement ) {
	const copy = nextCopy;
	nextCopy = undefined;
	stopMovement();
	if ( ! copy ) {
		return;
	}
	const step = { fade: 0, in: STEP, out: -STEP }[ movement ];
	showCopy( copy );
	if ( step ) {
		copy.querySelectorAll( CONTENT ).forEach( ( element ) =>
			animate( element, [ { transform: moveBy( -step ) } ], 'leave', {
				fill: 'forwards',
			} )
		);
	}
	document
		.querySelectorAll( `${ APP }:not(.${ COPY_CLASS }) ${ CONTENT }` )
		.forEach( ( element ) =>
			animate(
				element,
				[
					{
						opacity: 0,
						...( step && { transform: moveBy( step ) } ),
					},
					{},
				],
				'enter',
				{ delay: getDuration( 'leave' ), fill: 'backwards' }
			)
		);
}

const getPanels = ( parent: ParentNode ) =>
	Array.from( parent.querySelectorAll< HTMLElement >( PANEL ) );

/**
 * Returns how much of a panel shows, also while it is changing.
 *
 * @param panel The panel.
 * @return The width, or 0 for a panel that is closed.
 */
function getVisibleWidth( panel: HTMLElement ) {
	const [ , right = 0, , left = right ] = (
		window.getComputedStyle( panel ).clipPath.match( /[\d.]+(?=px)/g ) ?? []
	).map( Number );
	return panel.offsetWidth && panel.offsetWidth - ( isRTL() ? left : right );
}

/**
 * Cuts a panel off at its end side.
 *
 * @param panel The panel.
 * @param width How much of it stays.
 */
const cutTo = ( panel: HTMLElement, width: number ) => {
	const rest = Math.max( 0, panel.offsetWidth - width );
	const sides = isRTL() ? `0 0 0 ${ rest }px` : `0 ${ rest }px 0 0`;
	return {
		clipPath: `inset(${ sides } round var(--wpds-border-radius-xl))`,
	};
};

/**
 * Changes the panels of a screen: a panel opens or closes, or the frame splits into panels.
 * The panels that stay change their size, and the others come from the end side.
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
	const before = new Map(
		getPanels( app ).map( ( panel ) => [ panel, getVisibleWidth( panel ) ] )
	);
	const oldPanels = getPanels( copy );
	const order = getPanels( app );
	flushSync( update );
	stopMovement();
	showCopy( copy );

	for ( const panel of getPanels( app ) ) {
		const oldWidth = before.get( panel ) ?? 0;
		const width = panel.offsetWidth;
		const oldPanel = oldPanels[ order.indexOf( panel ) ];
		if ( ! oldWidth && width ) {
			animate(
				panel,
				[ { opacity: 0, transform: moveBy( width / 6 ) }, {} ],
				'resize'
			);
		} else if ( oldWidth && ! width ) {
			animate(
				oldPanel,
				[ { transform: moveBy( oldPanel.offsetWidth / 12 ) } ],
				'leave',
				{ fill: 'forwards' }
			);
		} else if ( width > oldWidth ) {
			animate(
				panel,
				[ cutTo( panel, oldWidth ), cutTo( panel, width ) ],
				'resize'
			);
		} else if ( width < oldWidth ) {
			animate( oldPanel, [ cutTo( oldPanel, width ) ], 'leave', {
				fill: 'forwards',
			} );
		}
	}
}
