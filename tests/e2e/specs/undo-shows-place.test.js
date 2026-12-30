/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const paragraph = ( text, attributes ) =>
	`<!-- wp:paragraph${
		attributes ? ` ${ JSON.stringify( attributes ) }` : ''
	} --><p>${ text }</p><!-- /wp:paragraph -->`;

const CONTENT = Array.from( { length: 60 }, ( _, index ) =>
	paragraph( `Paragraph ${ index + 1 }.` )
).join( '\n' );

/**
 * Works with the blocks as a control in the sidebar does, without a caret.
 *
 * @param {Object} page The page.
 */
const getUtils = ( page ) => ( {
	change: ( index, attributes ) =>
		page.evaluate(
			( [ i, attrs ] ) => {
				const { select, dispatch } = window.wp.data;
				dispatch( 'core/block-editor' ).updateBlockAttributes(
					select( 'core/block-editor' ).getBlockOrder()[ i ],
					attrs
				);
			},
			[ index, attributes ]
		),
	insert: ( index, text ) =>
		page.evaluate(
			( [ i, content ] ) =>
				window.wp.data.dispatch( 'core/block-editor' ).insertBlock(
					window.wp.blocks.createBlock( 'core/paragraph', {
						content,
					} ),
					i,
					'',
					false
				),
			[ index, text ]
		),
	remove: ( ...indexes ) =>
		page.evaluate( ( list ) => {
			const { select, dispatch } = window.wp.data;
			const order = select( 'core/block-editor' ).getBlockOrder();
			dispatch( 'core/block-editor' ).removeBlocks(
				list.map( ( index ) => order[ index ] ),
				false
			);
		}, indexes ),
	scrollTo: async ( top ) => {
		await getCanvas( page ).evaluate(
			( y ) => window.scrollTo( { top: y, behavior: 'instant' } ),
			top
		);
	},
	getScroll: () => getCanvas( page ).evaluate( () => window.scrollY ),
} );
const getCanvas = ( page ) => page.frame( { name: 'editor-canvas' } );
const spoken = ( page ) => page.locator( '#a11y-speak-polite' );

const open = async ( admin, postFactory ) => {
	const { id } = await postFactory.create( {
		title: 'Long',
		content: CONTENT,
		status: 'draft',
	} );
	await admin.editPost( id );
};

test.describe( 'The place of an undone change', () => {
	test.beforeEach( async ( { admin, editor, page, postFactory } ) => {
		await open( admin, postFactory );
		await expect(
			editor.canvas.getByText( 'Paragraph 60.' )
		).toBeAttached();
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/block-editor' ).clearSelectedBlock()
		);
	} );

	test( 'comes into view, is marked, and is read out', async ( {
		editor,
		page,
		pageUtils,
	} ) => {
		const { change, scrollTo } = getUtils( page );
		await change( 50, {
			content: `New text. ${ 'Very long. '.repeat( 30 ) }`,
		} );
		await scrollTo( 0 );
		await page.getByRole( 'button', { name: 'Undo', exact: true } ).click();

		const block = editor.canvas.getByText( 'Paragraph 51.' );
		await expect( block ).toBeInViewport();
		await expect( block ).toHaveClass( /is-highlighted/ );
		await expect( block ).not.toHaveClass( /is-highlighted/ );
		await expect( spoken( page ) ).toContainText(
			/Undone: Paragraph Block\. Paragraph 51\./
		);

		await scrollTo( 0 );
		await pageUtils.pressKeys( 'primaryShift+z' );
		await expect( editor.canvas.getByText( 'New text.' ) ).toBeInViewport();
		await expect( spoken( page ) ).toContainText(
			/Redone: Paragraph Block\. New text\. .{40,80}…$/
		);
	} );

	test( 'does not move the page when it is visible', async ( {
		editor,
		page,
		pageUtils,
	} ) => {
		const { change, scrollTo, getScroll } = getUtils( page );
		await change( 10, { content: 'New text.' } );
		await editor.canvas.getByText( 'New text.' ).scrollIntoViewIfNeeded();
		await scrollTo( ( await getScroll() ) + 40 );
		const before = await getScroll();
		await pageUtils.pressKeys( 'primary+z' );

		await expect( spoken( page ) ).toContainText( /Undone/ );
		expect( await getScroll() ).toBe( before );
		await expect(
			editor.canvas.getByText( 'Paragraph 11.' )
		).not.toHaveClass( /is-highlighted/ );
	} );

	test( 'is the first one of several blocks', async ( {
		editor,
		page,
		pageUtils,
	} ) => {
		const { remove, scrollTo } = getUtils( page );
		await remove( 40, 41, 42 );
		await scrollTo( 0 );
		await pageUtils.pressKeys( 'primary+z' );
		await expect(
			editor.canvas.getByText( 'Paragraph 41.' )
		).toBeInViewport();
		await expect( spoken( page ) ).toContainText( 'Undone: 3 blocks' );
	} );

	test( 'is where a block was', async ( { editor, page, pageUtils } ) => {
		const { insert, scrollTo } = getUtils( page );
		await insert( 45, 'One more.' );
		await scrollTo( 0 );
		await pageUtils.pressKeys( 'primary+z' );
		await expect( editor.canvas.getByText( 'One more.' ) ).toHaveCount( 0 );
		await expect(
			editor.canvas.getByText( 'Paragraph 46.' )
		).toBeInViewport();
		await expect( spoken( page ) ).toContainText( '1 block removed.' );
	} );

	test( 'is the title', async ( { editor, page, pageUtils } ) => {
		const { scrollTo } = getUtils( page );
		const title = editor.canvas.getByRole( 'textbox', {
			name: 'Add title',
		} );
		await title.fill( 'Another title' );
		await scrollTo( 1500 );
		await expect( title ).not.toBeInViewport();
		await pageUtils.pressKeys( 'primary+z' );
		await expect( title ).toHaveText( 'Long' );
		await expect( title ).toBeInViewport();
		await expect( spoken( page ) ).toContainText( 'Undone: Title' );
	} );

	test( 'is not on the page for a setting', async ( { page, pageUtils } ) => {
		const { scrollTo, getScroll } = getUtils( page );
		await page.evaluate( () =>
			window.wp.data
				.dispatch( 'core/editor' )
				.editPost( { excerpt: 'Short' } )
		);
		await scrollTo( 700 );
		await pageUtils.pressKeys( 'primary+z' );
		await expect( spoken( page ) ).toContainText(
			'Undone: Settings of the post'
		);
		expect( await getScroll() ).toBe( 700 );
	} );

	test( 'only comes after the last one of quick steps', async ( {
		editor,
		page,
	} ) => {
		// With a caret, because the browser goes to where it comes back.
		for ( const number of [ 6, 56, 31 ] ) {
			await editor.canvas.getByText( `Paragraph ${ number }.` ).click();
			await page.keyboard.press( 'End' );
			await page.keyboard.type( ' New.' );
		}
		await getUtils( page ).scrollTo( 1000 );
		await getCanvas( page ).evaluate( () => {
			window.positions = [];
			const look = () => {
				window.positions.push( window.scrollY );
				window.requestAnimationFrame( look );
			};
			look();
		} );
		await page.evaluate( () => {
			const { undo } = window.wp.data.dispatch( 'core/editor' );
			undo();
			setTimeout( undo, 40 );
			setTimeout( undo, 80 );
		} );
		await expect(
			editor.canvas.getByText( 'Paragraph 6.' )
		).toBeInViewport();
		const positions = await getCanvas( page ).evaluate(
			() => window.positions
		);
		// The first place is above, so the page never goes down on its way.
		expect( Math.max( ...positions ) ).toBe( positions[ 0 ] );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	test( 'is found in the template around the post', async ( {
		editor,
		page,
		pageUtils,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await page.reload();
		await expect(
			editor.canvas.getByText( 'Paragraph 60.' )
		).toBeAttached();
		await page.evaluate( () =>
			window.wp.data
				.dispatch( 'core/editor' )
				.setRenderingMode( 'template-locked' )
		);
		await expect(
			editor.canvas.locator( '.wp-block-post-content' )
		).toBeVisible();
		const last = editor.canvas.getByText( 'Paragraph 55.' );
		await last.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' And more.' );
		await getUtils( page ).scrollTo( 0 );
		await expect(
			editor.canvas.getByText( 'Paragraph 55.' )
		).not.toBeInViewport();
		await pageUtils.pressKeys( 'primary+z' );
		await expect(
			editor.canvas.getByText( 'Paragraph 55.' )
		).toBeInViewport();
		await expect( spoken( page ) ).toContainText( /Paragraph 55\./ );
	} );
} );

test( 'With less motion, undo jumps to its place at once', async ( {
	admin,
	editor,
	page,
	pageUtils,
	postFactory,
} ) => {
	await page.emulateMedia( { reducedMotion: 'reduce' } );
	await open( admin, postFactory );
	const { change, scrollTo } = getUtils( page );
	await change( 50, { content: 'New text.' } );
	await scrollTo( 0 );
	await getCanvas( page ).evaluate( () => {
		window.positions = new Set();
		window.addEventListener( 'scroll', () =>
			window.positions.add( window.scrollY )
		);
	} );
	await pageUtils.pressKeys( 'primary+z' );
	await expect( editor.canvas.getByText( 'Paragraph 51.' ) ).toBeInViewport();
	expect(
		await getCanvas( page ).evaluate( () => window.positions.size )
	).toBe( 1 );
} );
