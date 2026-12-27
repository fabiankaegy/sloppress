/**
 * External dependencies
 */
import { cpSync, rmSync } from 'node:fs';
import path from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const THEME_FOLDER = path.join(
	process.cwd(),
	process.env.LOCAL_DIR ?? 'src',
	'wp-content/themes/layers-demo'
);

// The theme only counts in the browser of the test. The block has one class, as the CSS of a plugin should.
const PLUGIN = `<?php
foreach ( array( 'stylesheet', 'template' ) as $hook ) {
	add_filter( $hook, fn() => 'layers-demo' );
}
add_action( 'init', function () {
	wp_register_style( 'acme-example', false );
	wp_add_inline_style( 'acme-example', '.wp-block-acme-example{color:rgb(1,1,1);background-color:rgb(1,1,1);padding:1px}' );
	register_block_type( 'acme/example', array(
		'api_version'     => 3,
		'title'           => 'Example',
		'style'           => 'acme-example',
		'attributes'      => array( 'text' => array( 'type' => 'string' ) ),
		'supports'        => array( 'autoRegister' => true, 'color' => true, 'spacing' => array( 'padding' => true ) ),
		'render_callback' => fn() => '<p ' . get_block_wrapper_attributes() . '>Example</p>',
	) );
} );
add_filter( 'wp_theme_json_data_theme', fn( $data ) => $data->update_with( array(
	'version' => 3,
	'styles'  => array( 'blocks' => array( 'acme/example' => array( 'color' => array( 'background' => 'rgb(2,2,2)', 'text' => 'rgb(2,2,2)' ) ) ) ),
) ) );
add_action( 'enqueue_block_editor_assets', function () {
	wp_add_inline_script( 'wp-edit-post', "wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );" );
} );`;

const CONTENT = `<!-- wp:group {"className":"hero-section","layout":{"type":"constrained"}} -->
<div class="wp-block-group hero-section"><!-- wp:heading -->
<h2 class="wp-block-heading">First heading</h2>
<!-- /wp:heading -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#a">Button</a></div>
<!-- /wp:button -->

<!-- wp:button {"backgroundColor":"clay"} -->
<div class="wp-block-button"><a class="wp-block-button__link has-clay-background-color has-background wp-element-button" href="#a">Chosen</a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="#a">Outline</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->

<!-- wp:heading -->
<h2 class="wp-block-heading">Second heading</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p class="wp-block-paragraph">Text with <a href="#a">a link</a>.</p>
<!-- /wp:paragraph -->

<!-- wp:quote -->
<blockquote class="wp-block-quote"><!-- wp:paragraph -->
<p class="wp-block-paragraph">Quote</p>
<!-- /wp:paragraph --></blockquote>
<!-- /wp:quote -->

<!-- wp:group {"className":"card","textColor":"paper","backgroundColor":"clay","layout":{"type":"flex","orientation":"vertical"}} -->
<div class="wp-block-group card has-paper-color has-clay-background-color has-text-color has-background"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">In a stack</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"fontSize":"large"} -->
<p class="wp-block-paragraph has-large-font-size">Large</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:acme/example /-->

<!-- wp:acme/example {"textColor":"moss"} /-->`;

const measure = () => {
	const properties = [
		'color',
		'backgroundColor',
		'marginTop',
		'marginBottom',
		'paddingTop',
		'paddingLeft',
		'fontSize',
		'fontFamily',
		'lineHeight',
		'letterSpacing',
		'display',
		'flexDirection',
		'rowGap',
		'borderTopWidth',
		'borderLeftWidth',
		'borderRadius',
		'textDecorationLine',
	];
	return [
		...document.querySelectorAll(
			'body, .hero-section, .wp-block-heading, .wp-block-buttons, .wp-block-button__link, .wp-block-paragraph, .wp-block-paragraph a, .wp-block-quote, .card, .wp-block-acme-example'
		),
	]
		.filter( ( element ) => element === document.body || element.closest( '.entry-content, .is-root-container' ) )
		.map( ( element ) => {
			const style = window.getComputedStyle( element );
			return [
				element === document.body ? 'body' : element.textContent.replace( /\s+/g, '' ),
				...properties.map( ( name ) => `${ name }: ${ style[ name ].replace( 'flow-root', 'block' ) }` ),
			];
		} );
};

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Cascade layers', () => {
	test.beforeAll( () => {
		cpSync( 'tools/slopfork/layers-demo', THEME_FOLDER, {
			recursive: true,
		} );
	} );

	test.beforeEach( async ( { page, muPlugin } ) => {
		await addPagePlugin( page, muPlugin, 'e2e-layers', PLUGIN );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		rmSync( THEME_FOLDER, { recursive: true, force: true } );
	} );

	test( 'give the same result on the site and in the editor', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id, link } = await requestUtils.createPost( {
			title: 'Layers',
			content: CONTENT,
			status: 'publish',
		} );

		await admin.editPost( id );
		const frame = page.locator( 'iframe[name="editor-canvas"]' );
		await expect(
			frame.contentFrame().getByText( 'Example' ).last()
		).toBeVisible();

		// The space in the hero depends on the width of the window.
		const site = await page.context().newPage();
		const { width } = await frame.boundingBox();
		await site.setViewportSize( { width: Math.round( width ), height: 900 } );
		await site.goto( link );
		await expect( site.locator( '#wp-style-layers' ) ).toHaveCount( 1 );
		const expected = await site.evaluate( measure );
		expect( expected ).toHaveLength( 17 );

		await expect( async () => {
			expect(
				await page.frame( 'editor-canvas' ).evaluate( measure )
			).toEqual( expected );
		} ).toPass( { timeout: 15000 } );

		// The picture that shows until the editor is there. It ends at the block of the plugin.
		await site.goto( `/wp-admin/post.php?post=${ id }&action=canvas` );
		await expect( site.locator( 'html' ) ).toHaveAttribute( 'data-wp-canvas', 'start' );
		expect( await site.evaluate( measure ) ).toEqual( expected.slice( 0, -2 ) );
		await site.close();
	} );

	test( 'let the theme win over WordPress, and the choice at a block over both', async ( {
		page,
		requestUtils,
	} ) => {
		const { link } = await requestUtils.createPost( {
			title: 'Layers',
			content: CONTENT,
			status: 'publish',
		} );
		await page.goto( link );

		const paper = 'rgb(247, 244, 238)';
		const clay = 'rgb(168, 67, 47)';
		const moss = 'rgb(47, 90, 76)';

		// `components` wins over `blocks`, and a color of someone over both.
		await expect( page.getByRole( 'link', { name: 'Button' } ) ).toHaveCSS( 'background-color', paper );
		await expect( page.getByRole( 'link', { name: 'Chosen' } ) ).toHaveCSS( 'background-color', clay );
		await expect( page.locator( '.card' ) ).toHaveCSS( 'background-color', clay );

		// `base` has the links of a text, and the menu keeps its own.
		await expect( page.getByRole( 'link', { name: 'a link' } ) ).toHaveCSS( 'color', moss );
		await expect( page.getByRole( 'link', { name: 'Walks' } ) ).toHaveCSS( 'text-decoration-line', 'none' );

		// The space above a heading, but not for the first one, or in a stack.
		const heading = ( name ) => page.getByRole( 'heading', { name } );
		await expect( heading( 'Second heading' ) ).toHaveCSS( 'margin-top', '56px' );
		await expect( heading( 'First heading' ) ).toHaveCSS( 'margin-top', '0px' );
		await expect( heading( 'In a stack' ) ).toHaveCSS( 'margin-top', '0px' );

		// CSS of the plugin, then the styles of the site for this block, then the choice at the block.
		const examples = page.locator( '.wp-block-acme-example' );
		await expect( examples.first() ).toHaveCSS( 'padding-top', '1px' );
		await expect( examples.first() ).toHaveCSS( 'color', 'rgb(2, 2, 2)' );
		await expect( examples.last() ).toHaveCSS( 'color', moss );
	} );

	test( 'work in the preview of the styles', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'themes.php', 'page=styles' );
		const frame = page.locator( '.admin-app__canvas > iframe' ).contentFrame();
		const card = frame.locator( '.card' );

		// The controls have replaced the styles from PHP by then.
		await page.waitForFunction( () => window.wpStylesControls );
		await expect
			.poll( () =>
				frame.locator( '#global-styles-inline-css' ).evaluate( ( { textContent } ) => textContent )
			)
			.toContain( '@layer components.wp' );
		await expect( card.first() ).toHaveCSS( 'background-color', 'rgb(232, 224, 209)' );
		await expect( card.nth( 1 ) ).toHaveCSS( 'background-color', 'rgb(168, 67, 47)' );
	} );
} );
