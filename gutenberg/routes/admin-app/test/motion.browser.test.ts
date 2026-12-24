import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '../../../packages/theme/prebuilt/css/design-tokens.css';
import { movePanels, rememberScreen, showMovement } from '../motion';

const getApp = () => document.getElementById( 'wp-admin-app' )!;
const getCopies = () =>
	document.querySelectorAll< HTMLElement >( '.admin-app-copy' );
const getContent = () => getApp().querySelector( '.content' )!;
const getOpacity = ( element: Element ) =>
	Number( getComputedStyle( element ).opacity );
/**
 * Returns how far an element is to the side.
 *
 * @param element The element.
 */
const getOffset = ( element: Element ) =>
	new DOMMatrix( getComputedStyle( element ).transform ).e;

/**
 * Holds all movements at a point in time.
 *
 * @param time The time since they started, in milliseconds.
 */
const holdAt = ( time: number ) =>
	document.getAnimations().forEach( ( animation ) => {
		animation.pause();
		animation.currentTime = time;
	} );

const show = ( text: string ) => {
	getApp().innerHTML = `<div class="admin-app__surface">
		<div class="admin-app__page admin-app__panel is-main" style="height: 100px; width: 600px; overflow: auto">
			<div class="content" style="height: 500px">${ text }</div>
		</div>
		<div class="admin-app__panel second" style="height: 100px; width: 200px" hidden></div>
	</div>`;
};

beforeEach( () => {
	document.body.innerHTML = '<div id="wp-admin-app"></div>';
	show( 'Posts' );
} );

afterEach( () => {
	vi.restoreAllMocks();
	document.getAnimations().forEach( ( animation ) => animation.cancel() );
	document.body.innerHTML = '';
} );

describe( 'showMovement', () => {
	const open = ( text: string, movement: 'fade' | 'in' | 'out' = 'fade' ) => {
		rememberScreen();
		show( text );
		showMovement( movement );
	};

	it( 'does not show the text of both screens at once', () => {
		open( 'Users' );
		holdAt( 50 );

		expect( getCopies() ).toHaveLength( 1 );
		expect( getCopies()[ 0 ] ).toHaveTextContent( 'Posts' );
		expect( getContent() ).toHaveStyle( { opacity: '0' } );

		holdAt( 150 );
		expect( getCopies()[ 0 ] ).toHaveStyle( { opacity: '0' } );
		expect( getOpacity( getContent() ) ).toBeGreaterThan( 0 );
	} );

	it( 'keeps the copy away from everyone, and removes it', async () => {
		open( 'Users' );
		const [ copy ] = getCopies();

		expect( copy.inert ).toBe( true );
		expect( copy ).toHaveAttribute( 'aria-hidden', 'true' );
		expect( document.getElementById( 'wp-admin-app' ) ).toHaveTextContent(
			'Users'
		);
		await expect.poll( () => getCopies().length ).toBe( 0 );
	} );

	it( 'shows the old screen where it was scrolled to', () => {
		getApp().querySelector( '.admin-app__page' )!.scrollTop = 40;
		open( 'Users' );

		expect(
			getCopies()[ 0 ].querySelector( '.admin-app__page' )!.scrollTop
		).toBe( 40 );
	} );

	it( 'only moves the content when the user goes into something', () => {
		open( 'Users' );
		holdAt( 50 );
		expect( getOffset( getContent() ) ).toBe( 0 );

		open( 'Ada', 'in' );
		holdAt( 50 );
		expect( getOffset( getContent() ) ).toBeGreaterThan( 0 );

		open( 'Users', 'out' );
		holdAt( 50 );
		expect( getOffset( getContent() ) ).toBeLessThan( 0 );
	} );

	it( 'goes on from where a movement is when the next one starts', () => {
		open( 'Users' );
		holdAt( 130 );
		const opacity = getOpacity( getContent() );
		open( 'Tools' );

		const copy = Array.from( getCopies() ).find( ( { textContent } ) =>
			textContent?.includes( 'Users' )
		)!;
		expect( opacity ).toBeGreaterThan( 0 );
		expect( opacity ).toBeLessThan( 1 );
		expect( getOpacity( copy.querySelector( '.content' )! ) ).toBeCloseTo(
			opacity
		);
	} );

	it( 'does nothing for users who want less motion', () => {
		vi.spyOn( window, 'matchMedia' ).mockReturnValue( {
			matches: true,
		} as MediaQueryList );
		open( 'Users' );

		expect( getCopies() ).toHaveLength( 0 );
		expect( document.getAnimations() ).toHaveLength( 0 );
	} );
} );

describe( 'movePanels', () => {
	const getPanels = () => [
		...getApp().querySelectorAll< HTMLElement >( '.admin-app__panel' ),
	];
	const setPreview = ( isOpen: boolean ) => {
		const [ main, second ] = getPanels();
		main.style.width = isOpen ? '400px' : '600px';
		second.hidden = ! isOpen;
	};

	it( 'splits the surface into panels', () => {
		movePanels( () => setPreview( true ) );
		const [ main, second ] = getPanels();
		const oldMain = getCopies()[ 0 ].querySelector( '.is-main' )!;

		// The new panels are in place, and the old surface gets as small as the first one.
		expect( main.offsetWidth ).toBe( 400 );
		expect( main.getAnimations() ).toHaveLength( 0 );
		holdAt( 0 );
		expect( getOffset( second ) ).toBeGreaterThan( 0 );
		holdAt( 100 );
		expect( oldMain ).toHaveStyle( {
			clipPath: 'inset(0px 200px 0px 0px round 12px)',
		} );
	} );

	it( 'turns around from where it is', () => {
		setPreview( true );
		movePanels( () => setPreview( false ) );
		holdAt( 60 );
		const { clipPath } = getComputedStyle( getPanels()[ 0 ] );
		expect( clipPath ).toMatch(
			/^inset\(0px [\d.]+px 0px 0px round 12px\)$/
		);

		movePanels( () => setPreview( true ) );
		expect(
			Array.from(
				getCopies(),
				( copy ) =>
					copy.querySelector< HTMLElement >( '.is-main' )!.style
						.clipPath
			)
		).toContain( clipPath );
	} );
} );
