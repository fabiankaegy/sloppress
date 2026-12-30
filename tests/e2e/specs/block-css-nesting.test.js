/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const CSS = `color: rgb(1, 2, 3);
@media (width < 700px) {
	color: rgb(4, 5, 6);
	& strong { color: rgb(7, 8, 9); }
}
& a, & em {
	color: rgb(10, 11, 12);
	&:first-child { text-transform: uppercase; }
}`;

test.describe( 'The CSS of a block', () => {
	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'can have media queries, and rules in rules', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { title: 'Nested' } );
		await editor.insertBlock( {
			name: 'core/paragraph',
			attributes: { content: '<em>One</em> two <strong>three</strong> <em>four</em>' },
		} );
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'button', { name: 'Advanced' } ).click();
		await settings.getByRole( 'textbox', { name: 'Additional CSS', exact: true } ).fill( CSS );

		const getLook = ( paragraph ) =>
			paragraph.evaluate( ( element ) => {
				const [ first, second ] = element.querySelectorAll( 'em' );
				const get = ( node ) => getComputedStyle( node );
				return [
					get( element ).color,
					get( element.querySelector( 'strong' ) ).color,
					get( first ).color,
					get( first ).textTransform,
					get( second ).textTransform,
				];
			} );
		const wide = [ 'rgb(1, 2, 3)', 'rgb(1, 2, 3)', 'rgb(10, 11, 12)', 'uppercase', 'none' ];
		const narrow = [ 'rgb(4, 5, 6)', 'rgb(7, 8, 9)', 'rgb(10, 11, 12)', 'uppercase', 'none' ];

		const inEditor = editor.canvas.locator( '[data-type="core/paragraph"]' );
		await expect.poll( () => getLook( inEditor ) ).toEqual( wide );
		await page.getByRole( 'button', { name: 'View', exact: true } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Mobile' } ).click();
		await page.keyboard.press( 'Escape' );
		await expect.poll( () => getLook( inEditor ) ).toEqual( narrow );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		const onSite = page.locator( 'p', { hasText: 'One two' } );
		expect( await getLook( onSite ) ).toEqual( wide );
		await page.setViewportSize( { width: 390, height: 800 } );
		expect( await getLook( onSite ) ).toEqual( narrow );
	} );
} );
