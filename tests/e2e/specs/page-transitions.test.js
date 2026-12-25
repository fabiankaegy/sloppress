/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/**
 * Notes the place of the image that moves, and how much of the new page is visible, in each frame of a transition.
 */
function recordTransitions() {
	window.addEventListener( 'pagereveal', ( { viewTransition } ) => {
		const read = () => {
			const group = document
				.getAnimations()
				.map( ( { effect } ) => effect?.pseudoElement )
				.find( ( name ) =>
					name?.startsWith( '::view-transition-group(wp-post-' )
				);
			if ( group ) {
				const style = ( pseudo ) =>
					window.getComputedStyle( document.documentElement, pseudo );
				// Not in the storage: the one of a page can be behind, right after another one wrote to it.
				console.debug(
					'transition',
					JSON.stringify( {
						path: window.location.pathname + window.location.search,
						top: new window.DOMMatrix( style( group ).transform ).f,
						opacity: +style( '::view-transition-new(root)' )
							.opacity,
					} )
				);
			}
			window.requestAnimationFrame( read );
		};
		viewTransition?.ready.then(
			() => window.requestAnimationFrame( read ),
			() => {}
		);
	} );
}

const isStill = ( page ) =>
	expect
		.poll( () =>
			page.evaluate(
				() =>
					document
						.getAnimations()
						.filter( ( { effect } ) =>
							effect?.pseudoElement?.startsWith(
								'::view-transition'
							)
						).length
			)
		)
		.toBe( 0 );

/** The image of a post in the list. */
const getImage = ( page, title ) =>
	page
		.locator( 'main .wp-block-post', {
			has: page.getByRole( 'link', { name: title, exact: true } ),
		} )
		.locator( '.wp-block-post-featured-image img' );

test.describe( 'Transitions between pages', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.deleteAllPosts();
		const media = await requestUtils.uploadMedia(
			'tests/e2e/assets/test-image.jpg'
		);
		for ( const title of [ 'First story', 'Second story' ] ) {
			await requestUtils.createPost( {
				title,
				status: 'publish',
				featured_media: media.id,
			} );
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllMedia();
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	/** @type {{ path: string, top: number, opacity: number }[]} */
	let frames;

	test.beforeEach( async ( { page } ) => {
		frames = [];
		page.on( 'console', ( message ) => {
			const [ , frame ] = message.text().split( 'transition ' );
			if ( message.type() === 'debug' && frame ) {
				frames.push( JSON.parse( frame ) );
			}
		} );
		// The other tests prefer less motion.
		await page.emulateMedia( { reducedMotion: 'no-preference' } );
		await page.addInitScript( recordTransitions );
		await page.goto( '/' );
	} );

	test( 'move the image between the list and the post', async ( {
		page,
	} ) => {
		const image = getImage( page, 'First story' );
		await image.scrollIntoViewIfNeeded();
		const { y } = await image.boundingBox();
		await image.click();
		await expect(
			page.getByRole( 'heading', { level: 1, name: 'First story' } )
		).toBeVisible();
		// The heading can be there before the first frame.
		await expect.poll( () => frames.length ).toBeGreaterThan( 2 );
		await isStill( page );

		const own = await page
			.locator( 'main .wp-block-post-featured-image img' )
			.first()
			.boundingBox();
		const opening = [ ...frames ];
		expect( Math.abs( own.y - y ) ).toBeGreaterThan( 20 );
		expect( opening[ 0 ].top ).toBeCloseTo( y, 0 );
		expect( opening.at( -1 ).top ).toBeCloseTo( own.y, -1 );

		await page.goBack();
		await expect
			.poll( () => frames.length )
			.toBeGreaterThan( opening.length );
		await isStill( page );
		const closing = frames.slice( opening.length );
		expect( closing[ 0 ].top ).toBeCloseTo( own.y, 0 );
		expect( closing.at( -1 ).top ).toBeCloseTo( y, -1 );

		// The names are only there while something moves.
		expect(
			await page.locator( '[style*="view-transition"]' ).count()
		).toBe( 0 );
	} );

	test( 'turn around where they are', async ( { page } ) => {
		const start = new URL( page.url() ).pathname;
		await page.addInitScript( () => {
			// Slow enough to go back halfway on a busy computer.
			document.addEventListener( 'readystatechange', () => {
				document.head.insertAdjacentHTML(
					'beforeend',
					'<style>::view-transition-group(*),::view-transition-old(*),::view-transition-new(*){animation-duration:3s!important}</style>'
				);
			} );
		} );
		await page.goto( '/' );
		await getImage( page, 'First story' ).click();
		await page.waitForURL( '**/first-story/' );
		await expect
			.poll( () => frames.at( -1 )?.opacity )
			.toBeGreaterThan( 0.2 );
		await page.evaluate( () => {
			window.setTimeout( () => window.history.back() );
		} );

		await page.waitForURL( ( { pathname } ) => pathname === start );
		await expect.poll( () => frames.at( -1 )?.path ).toBe( start );
		const index = frames.findIndex( ( { path } ) => path === start );
		const last = frames[ index - 1 ];
		const next = frames[ index ];
		expect( last.opacity ).toBeLessThan( 0.95 );
		// What was visible of the post is what is still visible of it.
		expect( next.opacity ).toBeCloseTo( 1 - last.opacity, 1 );
		expect( Math.abs( next.top - last.top ) ).toBeLessThan( 30 );
	} );

	test( 'do not swallow a click', async ( { page } ) => {
		const first = getImage( page, 'First story' );
		await getImage( page, 'Second story' ).click();
		await isStill( page );
		await page.goBack();
		await first.scrollIntoViewIfNeeded();
		await isStill( page );
		const { x, y, width } = await first.boundingBox();

		await page.goForward();
		await isStill( page );
		await page.goBack();
		// The mouse and not the locator, because that one waits until nothing moves.
		await page.mouse.click( x + width / 2, Math.max( y, 0 ) + 20 );
		await expect(
			page.getByRole( 'heading', { level: 1, name: 'First story' } )
		).toBeVisible();
	} );

	test( 'do not move anything for people who prefer less motion', async ( {
		page,
	} ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		await getImage( page, 'Second story' ).click();
		await expect(
			page.getByRole( 'heading', { level: 1, name: 'Second story' } )
		).toBeVisible();
		expect( frames ).toEqual( [] );
	} );
} );
