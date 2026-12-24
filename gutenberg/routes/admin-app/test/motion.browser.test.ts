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
	getApp().innerHTML = `<div class="admin-app__surface" style="position: relative; display: flex; width: 600px">
		<div class="admin-app__page admin-app__panel is-main" style="flex-shrink: 0; height: 100px; width: 600px; overflow: auto">
			<div class="content" style="height: 500px">${ text }</div>
		</div>
		<div class="admin-app__panel second" style="flex-shrink: 0; height: 100px; width: 200px" hidden></div>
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

	/**
	 * Returns where a panel starts and ends, with what is cut off.
	 *
	 * @param panel The panel.
	 */
	const getVisible = ( panel: HTMLElement ) => {
		const { clipPath } = getComputedStyle( panel );
		const [ top, right = top, , left = right ] = (
			clipPath.split( 'round' )[ 0 ].match( /[\d.]+(?=px)/g ) ?? [ '0' ]
		).map( Number );
		const { offsetLeft, offsetWidth } = panel;
		return [
			Math.round( offsetLeft + left ),
			Math.round( offsetLeft + offsetWidth - right ),
		];
	};
	const getOldMain = () =>
		Array.from( getCopies() )
			.at( 0 )!
			.querySelector< HTMLElement >( '.is-main' )!;

	it( 'splits the surface into panels', () => {
		movePanels( () => setPreview( true ) );
		const [ main, second ] = getPanels();

		// The new panels are in place, and nobody sees them yet.
		expect( main.offsetWidth ).toBe( 400 );
		expect( main ).toHaveStyle( { clipPath: 'none' } );
		holdAt( 0 );
		expect( getVisible( getOldMain() ) ).toEqual( [ 0, 600 ] );
		expect( getVisible( second )[ 0 ] ).toBe( 600 );

		// The edge between them is at the same place for both.
		holdAt( 100 );
		const [ , end ] = getVisible( getOldMain() );
		expect( end ).toBeGreaterThan( 400 );
		expect( end ).toBeLessThan( 600 );
		expect( getVisible( second ) ).toEqual( [ end, 600 ] );
	} );

	it( 'does not show the text of both layouts at once', () => {
		movePanels( () => setPreview( true ) );
		holdAt( 50 );
		expect( getContent() ).toHaveStyle( { opacity: '0' } );

		holdAt( 150 );
		expect( getOldMain().querySelector( '.content' ) ).toHaveStyle( {
			opacity: '0',
		} );
		expect( getOpacity( getContent() ) ).toBeGreaterThan( 0 );
	} );

	it( 'does nothing when all panels stay as they are', () => {
		setPreview( true );
		movePanels( () => {
			getContent().textContent = 'Pages';
		} );

		expect( getContent() ).toHaveTextContent( 'Pages' );
		expect( getCopies() ).toHaveLength( 0 );
		expect( document.getAnimations() ).toHaveLength( 0 );
	} );

	it( 'does not stop a movement when the next change keeps the panels', () => {
		movePanels( () => setPreview( true ) );
		const animations = document.getAnimations();
		movePanels( () => {} );

		expect( document.getAnimations() ).toEqual( animations );
	} );

	it( 'goes in and out like a screen when there is only room for one', () => {
		const [ main, second ] = getPanels();
		second.classList.add( 'admin-app__page' );
		second.innerHTML = '<div class="form">Add Category</div>';
		const setForm = ( isOpen: boolean ) => {
			main.hidden = isOpen;
			main.style.display = isOpen ? 'none' : '';
			second.hidden = ! isOpen;
		};

		movePanels( () => setForm( true ) );
		holdAt( 50 );
		const form = second.querySelector( '.form' )!;
		expect( getOffset( form ) ).toBeGreaterThan( 0 );
		expect( form ).toHaveStyle( { opacity: '0' } );
		expect(
			getOffset( getCopies()[ 0 ].querySelector( '.content' )! )
		).toBeLessThan( 0 );

		movePanels( () => setForm( false ) );
		holdAt( 50 );
		expect( getOffset( getContent() ) ).toBeLessThan( 0 );
		const copy = Array.from( getCopies() ).at( 0 )!;
		expect( getOffset( copy.querySelector( '.form' )! ) ).toBeGreaterThan(
			0
		);
	} );

	it( 'turns around from where it is', () => {
		setPreview( true );
		movePanels( () => setPreview( false ) );
		holdAt( 60 );
		const [ , end ] = getVisible( getPanels()[ 0 ] );
		expect( end ).toBeGreaterThan( 400 );
		expect( end ).toBeLessThan( 600 );

		movePanels( () => setPreview( true ) );
		holdAt( 0 );
		expect( getVisible( getPanels()[ 1 ] )[ 0 ] ).toBe( end );

		holdAt( 60 );
		const [ start ] = getVisible( getPanels()[ 1 ] );
		movePanels( () => setPreview( false ) );
		holdAt( 0 );
		expect( getVisible( getPanels()[ 0 ] )[ 1 ] ).toBe( start );
	} );
} );
