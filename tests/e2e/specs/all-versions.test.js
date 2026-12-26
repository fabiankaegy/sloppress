/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { useBlockTheme } from '../fixtures/block-theme';
import { addPagePlugin } from '../fixtures/page-plugin';

const paragraph = ( text, attributes = '' ) => `<!-- wp:paragraph ${ attributes } --><p>${ text }</p><!-- /wp:paragraph -->`;

const CARD = `<!-- wp:group {"metadata":{"name":"Card","options":{"style":{"label":"Style","choices":[{"value":"plain","label":"Plain"},{"value":"night","label":"Night","attributes":{"className":"is-night"}},{"value":"same","label":"Forgotten","attributes":{"className":"is-forgotten"}}]},"side":{"label":"Side","choices":[{"value":"start","label":"Start"},{"value":"end","label":"End","attributes":{"className":"is-end"}}]}}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading {"style":{"@mobile":{"typography":{"textAlign":"center"}}}} --><h2 class="wp-block-heading">Birds at sunrise</h2><!-- /wp:heading -->
${ paragraph( 'Only on large screens', '{"metadata":{"blockVisibility":{"viewport":{"mobile":false}}}}' ) }</div>
<!-- /wp:group -->`;

const item = ( title ) => `<!-- wp:accordion-item {"style":{"-open":{"color":{"background":"#eeddcc"}}}} -->
<div class="wp-block-accordion-item"><!-- wp:accordion-heading --><h3 class="wp-block-accordion-heading has-icon has-icon-right"><button type="button" class="wp-block-accordion-heading__toggle"><span class="wp-block-accordion-heading__toggle-title">${ title }</span><span class="wp-block-accordion-heading__toggle-icon" aria-hidden="true">+</span></button></h3><!-- /wp:accordion-heading -->
<!-- wp:accordion-panel --><div role="region" class="wp-block-accordion-panel">${ paragraph( 'The answer' ) }</div><!-- /wp:accordion-panel --></div>
<!-- /wp:accordion-item -->`;
const QUESTIONS = `<!-- wp:accordion --><div role="group" class="wp-block-accordion">${ item( 'Dogs?' ) }${ item( 'Rain?' ) }</div><!-- /wp:accordion -->`;

const PLUGIN = `<?php
add_filter( 'wp_theme_json_data_theme', static fn( $data ) => $data->update_with( array(
	'version'  => 3,
	'settings' => array( 'viewport' => array(
		'mobile' => '480px',
		'tablet' => '1024px',
		'wide'   => array( 'label' => 'Extra large', 'min' => '1600px' ),
	) ),
) ) );
add_action( 'enqueue_block_assets', static function () {
	wp_register_style( 'e2e-versions', false );
	wp_enqueue_style( 'e2e-versions' );
	wp_add_inline_style( 'e2e-versions', '.is-night { background: #111; color: #fff; } .is-end { text-align: right; }' );
} );`;

/**
 * The versions that people see, with what is next to their name.
 */
const getVersions = ( page ) =>
	page.locator( '.editor-all-versions__board.is-ready .editor-all-versions__version:not(.is-hidden) .editor-all-versions__title' );

const getVersion = ( page, name ) =>
	page
		.locator( '.editor-all-versions__version:not(.is-hidden)' )
		.filter( { has: page.getByRole( 'button', { name: `Edit “${ name }”`, exact: true } ) } );

const inVersion = ( page, name, selector ) => getVersion( page, name ).frameLocator( 'iframe' ).locator( selector );

const getStyle = ( locator, property ) => locator.evaluate( ( element, name ) => getComputedStyle( element )[ name ], property );

async function openView( page ) {
	await page.getByRole( 'button', { name: /^Mode:/ } ).click();
	await page.getByRole( 'menuitemradio', { name: 'All versions' } ).click();
	await expect( page.locator( '.editor-all-versions__board.is-ready' ) ).toBeVisible();
}

/**
 * Clicks at a place of the page, like a person. Other clicks go to the element, also when something is on top of it.
 */
async function clickAt( page, locator ) {
	await locator.scrollIntoViewIfNeeded();
	const { x, y, height } = await locator.boundingBox();
	await page.mouse.click( x + 20, y + height / 2 );
}

test.describe( 'All versions of a component', () => {
	const ids = [];

	const editPattern = async ( { admin, requestUtils }, content ) => {
		const { id } = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/blocks',
			data: { title: 'Component', status: 'publish', content },
		} );
		ids.push( id );
		await admin.editPost( id );
	};

	test.beforeEach( async ( { muPlugin, page } ) => {
		await useBlockTheme( page, muPlugin );
		await addPagePlugin( page, muPlugin, 'all-versions', PLUGIN );
		await page.setViewportSize( { width: 1600, height: 1000 } );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		for ( const id of ids.splice( 0 ) ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/blocks/${ id }`, params: { force: true } } );
		}
		await requestUtils.deleteAllPosts();
	} );

	test( 'shows each size and choice that looks different', async ( { admin, page, requestUtils } ) => {
		await editPattern( { admin, requestUtils }, CARD );
		await openView( page );

		await expect( getVersions( page ) ).toHaveText( [ 'Desktop', 'Mobile', 'Night', 'End' ] );
		await expect( page.getByText( '“Plain” is the default' ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: '“Forgotten” looks like the default' } ) ).toBeVisible();

		expect( await getStyle( inVersion( page, 'Mobile', 'h2' ), 'textAlign' ) ).toBe( 'center' );
		await expect( inVersion( page, 'Mobile', 'p' ) ).toBeHidden();
		expect( await getStyle( inVersion( page, 'Night', '.wp-block-group' ), 'backgroundColor' ) ).toBe( 'rgb(17, 17, 17)' );

		await getVersion( page, 'Desktop' ).getByRole( 'button', { name: /ame in 2 more sizes/ } ).click();
		await expect( getVersions( page ) ).toHaveText( [ 'Extra large', 'Desktop', 'Tablet', 'Mobile', 'Night', 'End' ] );
	} );

	test( 'shows all of a component, also with a classic theme', async ( { admin, page, requestUtils, muPlugin } ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'classic-theme',
			"<?php foreach ( array( 'stylesheet', 'template' ) as $hook ) { add_filter( $hook, fn() => 'twentytwentyone', 11 ); }"
		);
		await editPattern( { admin, requestUtils }, CARD );
		await openView( page );
		for ( const name of [ 'Desktop', 'Night' ] ) {
			// Its last text is in the frame.
			await expect
				.poll( () =>
					inVersion( page, name, 'p' ).evaluate( ( text ) => text.getBoundingClientRect().bottom <= text.ownerDocument.defaultView.innerHeight )
				)
				.toBe( true );
		}
	} );

	test( 'shows the versions while a font does not load', async ( { admin, page, requestUtils, muPlugin } ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'slow-font',
			`<?php add_action( 'enqueue_block_assets', static function () {
				wp_register_style( 'slow-font', false );
				wp_enqueue_style( 'slow-font' );
				wp_add_inline_style( 'slow-font', '@font-face { font-family: Slow; src: url(/slow-e2e.woff2); } h2 { font-family: Slow !important; }' );
			} );`
		);
		// Nothing ever answers.
		await page.route( '**/slow-e2e.woff2', () => {} );
		await editPattern( { admin, requestUtils }, CARD );
		await openView( page );
		await expect( getVersions( page ) ).toHaveText( [ 'Desktop', 'Mobile', 'Night', 'End' ] );
	} );

	test( 'changes the text in all versions, and styles only in one', async ( { admin, page, editor, requestUtils, pageUtils } ) => {
		await editPattern( { admin, requestUtils }, CARD );
		await editor.openDocumentSettingsSidebar();
		await openView( page );
		const scroller = page.locator( '.editor-all-versions__scroller' );
		const top = await scroller.evaluate( ( element ) => element.scrollTop );

		await clickAt( page, inVersion( page, 'Mobile', 'h2' ) );
		await expect( page.getByText( 'Editing “Mobile”', { exact: true } ).first() ).toBeVisible();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' and at noon' );
		for ( const name of [ 'Desktop', 'Mobile', 'Night' ] ) {
			await expect( inVersion( page, name, 'h2' ) ).toHaveText( 'Birds at sunrise and at noon' );
		}
		await expect( inVersion( page, 'Night', 'p' ) ).toBeVisible();
		expect( await scroller.evaluate( ( element ) => element.scrollTop ) ).toBe( top );

		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		const getSize = async ( name ) => parseFloat( await getStyle( inVersion( page, name, 'h2' ), 'fontSize' ) );
		const before = await getSize( 'Desktop' );
		await settings.getByRole( 'radio', { name: 'Small', exact: true } ).click();
		await expect.poll( () => getSize( 'Mobile' ) ).toBeLessThan( before );
		expect( await getSize( 'Desktop' ) ).toBe( before );

		await page.getByRole( 'radio', { name: 'All versions' } ).click();
		await settings.getByRole( 'tab', { name: 'Styles' } ).click();
		await settings.getByRole( 'radio', { name: 'Small', exact: true } ).click();
		await expect.poll( () => getSize( 'Desktop' ) ).toBeLessThan( before );

		const [ { innerBlocks } ] = await editor.getBlocks();
		expect( innerBlocks[ 0 ].attributes ).toMatchObject( {
			fontSize: 'small',
			style: { '@mobile': { typography: { fontSize: 'var:preset|font-size|small' } } },
		} );
		// Slow typing is several steps.
		const undo = page.getByRole( 'button', { name: 'Undo', exact: true } );
		await expect( async () => {
			await pageUtils.pressKeys( 'primary+z' );
			await expect( undo ).toBeDisabled( { timeout: 200 } );
		} ).toPass();
		await expect( inVersion( page, 'Desktop', 'h2' ) ).toHaveText( 'Birds at sunrise' );
	} );

	test( 'edits a choice, combines choices, and leaves nothing behind', async ( { admin, page, editor, requestUtils } ) => {
		await editPattern( { admin, requestUtils }, CARD );
		await openView( page );

		await clickAt( page, inVersion( page, 'Night', 'h2' ) );
		await page.keyboard.press( 'End' );
		await page.keyboard.type( '!' );
		await expect( inVersion( page, 'Desktop', 'h2' ) ).toHaveText( 'Birds at sunrise!' );
		expect( await getStyle( editor.canvas.locator( '.wp-block-group' ), 'backgroundColor' ) ).toBe( 'rgb(17, 17, 17)' );
		expect( await getStyle( inVersion( page, 'Desktop', '.wp-block-group' ), 'backgroundColor' ) ).not.toBe( 'rgb(17, 17, 17)' );

		await page.getByRole( 'button', { name: 'Combine' } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Forgotten' } ).click();
		await page.getByRole( 'menuitemradio', { name: 'End' } ).click();
		await page.getByRole( 'menuitem', { name: 'Show combination' } ).click();
		await expect( getVersions( page ).last() ).toHaveText( 'Forgotten, End' );

		await page.getByRole( 'button', { name: /^Mode:/ } ).click();
		await page.getByRole( 'menuitemradio', { name: /^(Write|Design)/ } ).first().click();
		await expect( page.locator( '.editor-all-versions__board' ) ).toHaveCount( 0 );
		const [ { attributes } ] = await editor.getBlocks();
		expect( attributes.className ).toBeUndefined();
		expect( attributes.metadata.options.style.choices[ 1 ].attributes ).toEqual( { className: 'is-night' } );
		expect( await editor.canvas.locator( 'body' ).evaluate( ( body ) => body.ownerDocument.querySelectorAll( '[data-all-versions]' ).length ) ).toBe( 0 );
	} );

	test( 'shows a state in one version only, and works with the keyboard', async ( { admin, page, requestUtils } ) => {
		await editPattern( { admin, requestUtils }, QUESTIONS );
		await openView( page );
		const getBackground = ( name ) => getStyle( inVersion( page, name, '.wp-block-accordion-item' ).first(), 'backgroundColor' );

		expect( await getBackground( 'Open' ) ).toBe( 'rgb(238, 221, 204)' );
		await expect( inVersion( page, 'Open', 'p' ).first() ).toBeVisible();
		await expect( inVersion( page, 'Open', 'p' ).nth( 1 ) ).toBeHidden();
		expect( await getBackground( 'Desktop' ) ).toBe( 'rgba(0, 0, 0, 0)' );

		const button = page.getByRole( 'button', { name: 'Edit “Open”' } );
		await button.focus();
		await page.keyboard.press( 'Enter' );
		await expect( button ).toHaveAttribute( 'aria-pressed', 'true' );
		await expect( page.locator( '#a11y-speak-polite' ) ).toHaveText( 'Editing “Open”' );
		await expect( page.locator( 'iframe[name="editor-canvas"]' ) ).toBeFocused();
		// The item is open in the canvas now, and still closed in the others.
		await expect( inVersion( page, 'Desktop', 'p' ).first() ).toBeHidden();
	} );

	test( 'shows the data of posts, and the difficult ones', async ( { admin, page, requestUtils } ) => {
		for ( const title of [ 'A title that is much longer than all of the others', 'Second', 'First' ] ) {
			await requestUtils.createPost( { title, status: 'publish' } );
		}
		await editPattern( { admin, requestUtils }, '<!-- wp:post-title {"level":3} /-->' );
		await openView( page );

		const title = inVersion( page, 'Desktop', 'h3' );
		await expect( title ).toHaveText( 'First' );
		await expect( inVersion( page, 'Longest title', 'h3' ) ).toHaveText( 'A title that is much longer than all of the others' );
		await page.getByRole( 'button', { name: 'Next post' } ).click();
		await expect( title ).toHaveText( 'Second' );
		await expect( page.getByRole( 'combobox', { name: 'Preview with' } ) ).toHaveValue( 'Second' );
	} );

	test( 'has a place to write in an empty component', async ( { admin, page, editor, requestUtils } ) => {
		await editPattern( { admin, requestUtils }, '' );
		await openView( page );
		await expect( getVersions( page ) ).toHaveText( [ 'Desktop' ] );
		await clickAt( page, editor.canvas.getByRole( 'document', { name: 'Add default block' } ) );
		await page.keyboard.type( 'The first text' );
		await expect( inVersion( page, 'Desktop', 'p' ) ).toHaveText( 'The first text' );
	} );

	test( 'has no buttons of the editor in a copy, and a long name next to nothing else', async ( { admin, page, editor, requestUtils } ) => {
		const name = 'Rechtsschutzversicherung'.repeat( 6 );
		await editPattern(
			{ admin, requestUtils },
			CARD.replace( '"Night"', `"${ name }"` ) + '<!-- wp:media-text --><p>Broken</p><!-- /wp:media-text -->'
		);
		await openView( page );
		await expect( editor.canvas.getByRole( 'button', { name: 'Attempt recovery' } ) ).toBeVisible();
		await expect( inVersion( page, 'Mobile', '.block-editor-warning__message' ) ).toBeVisible();
		await expect( inVersion( page, 'Mobile', 'button' ) ).toHaveCount( 0 );

		const version = getVersion( page, name );
		const { width } = await version.boundingBox();
		expect( ( await version.locator( '.editor-all-versions__title' ).boundingBox() ).width ).toBeLessThanOrEqual( width );
	} );

	test( 'marks what is broken, and selects it', async ( { admin, page, editor, requestUtils } ) => {
		await editPattern(
			{ admin, requestUtils },
			`${ paragraph( 'Fine' ) }<!-- wp:paragraph {"style":{"color":{"text":"#cccccc"}}} --><p class="has-text-color" style="color:#cccccc">Hard to read</p><!-- /wp:paragraph -->`
		);
		await openView( page );

		await page.getByRole( 'button', { name: '1 thing to check' } ).click();
		await page.getByRole( 'menuitem', { name: /“Hard to read” is hard to read/ } ).click();
		await expect.poll( () => page.evaluate( () => window.wp.data.select( 'core/block-editor' ).getSelectedBlock()?.attributes.style.color.text ) ).toBe( '#cccccc' );

		await editor.canvas.getByText( 'Hard to read' ).evaluate( () => window.parent.wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( window.parent.wp.data.select( 'core/block-editor' ).getSelectedBlockClientId(), { style: undefined } ) );
		await expect( page.getByRole( 'button', { name: /to check/ } ) ).toHaveCount( 0 );
	} );
} );
