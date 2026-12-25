/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin, deletePosts } from '../fixtures/page-plugin';

const POST_TYPE = 'e2e_review';

const PLUGIN = `<?php
add_action( 'init', function () {
	register_post_type( '${ POST_TYPE }', array(
		'labels'       => array( 'name' => 'Reviews', 'edit_item' => 'Edit review', 'add_new_item' => 'Add review' ),
		'public'       => true,
		'show_in_rest' => true,
		'rewrite'      => false,
		'supports'     => array( 'title', 'editor', 'excerpt', 'custom-fields', 'revisions' ),
	) );
	register_post_meta( '${ POST_TYPE }', 'e2e_score', array( 'label' => 'Score', 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
	register_post_meta( '${ POST_TYPE }', 'e2e_first_content', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
} );
add_filter( 'use_block_editor_for_post_type', function ( $use, $type ) {
	return $use && '${ POST_TYPE }' !== $type;
}, 10, 2 );
// Like a plugin that sends an email with the post.
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'publish' === $new && 'publish' !== $old && '${ POST_TYPE }' === $post->post_type ) {
		update_post_meta( $post->ID, 'e2e_first_content', $post->post_content );
	}
}, 10, 3 );
add_action( 'media_buttons', function () {
	echo '<button type="button" class="button">Add stars</button>';
} );
if ( isset( $_GET['e2e_editor_plugin'] ) ) {
	header( 'Content-Type: text/javascript' );
	exit( "tinymce.PluginManager.add( 'e2e_stars', function ( editor ) { editor.addButton( 'e2e_stars', { text: 'Stars', onclick: () => editor.insertContent( '★★★' ) } ); } );" );
}
add_filter( 'mce_external_plugins', fn( $plugins ) => $plugins + array( 'e2e_stars' => home_url( '/?e2e_editor_plugin=1' ) ) );
add_filter( 'mce_buttons', fn( $buttons ) => array_merge( $buttons, array( 'e2e_stars' ) ) );
`;

const getForm = ( page ) => {
	const button = ( name ) =>
		page.getByRole( 'button', { name, exact: true } );
	return {
		title: page.getByRole( 'textbox', { name: 'Title', exact: true } ),
		score: page.getByRole( 'textbox', { name: 'Score' } ),
		content: page.frameLocator( '#content_ifr' ).locator( 'body' ),
		code: page.locator( '#content' ),
		message: page.getByTestId( 'snackbar' ),
		button,
	};
};

test.use( { extraHTTPHeaders: {} } );

test.afterAll( ( { requestUtils } ) => deletePosts( requestUtils, POST_TYPE ) );

test( 'The form of a post has the classic editor when there are no blocks', async ( {
	muPlugin,
	page,
	requestUtils,
} ) => {
	await addPagePlugin( page, muPlugin, 'e2e_reviews', PLUGIN, {
		isForRequests: true,
	} );
	const path = `/wp/v2/${ POST_TYPE }`;
	const getPost = ( id ) =>
		requestUtils.rest( {
			path: `${ path }/${ id }`,
			params: { context: 'edit' },
		} );
	const form = getForm( page );
	const openTab = async ( name ) => {
		await form.button( name ).click();
		await expect(
			name === 'Code' ? form.code : form.content
		).toBeVisible();
	};
	let id;

	await test.step( 'the content is published together with the fields', async () => {
		await page.goto( `/wp-admin/post-new.php?post_type=${ POST_TYPE }` );
		await openTab( 'Visual' );
		await form.title.fill( 'Harbour Lights' );
		await form.score.fill( '4 of 5' );
		await expect( form.button( 'Add Media' ) ).toBeVisible();
		await expect( form.button( 'Add stars' ) ).toBeVisible();
		await form.content.click();
		await page.keyboard.type( 'A "quiet" book. ' );
		await form.button( 'Stars' ).first().click();
		await form.button( 'Publish' ).click();
		await expect( form.message ).toHaveText( [ /published/ ] );
		await expect( form.content ).toHaveText( 'A "quiet" book. ★★★' );
		await expect( form.button( 'Saved' ) ).toBeDisabled();

		id = new URL( page.url() ).searchParams.get( 'post' );
		const { content, meta } = await getPost( id );
		expect( content.raw ).toBe( 'A "quiet" book. ★★★' );
		expect( meta.e2e_score ).toBe( '4 of 5' );
		// What a plugin gets when it sends an email about the new post.
		expect( meta.e2e_first_content ).toBe( content.raw );
	} );

	await test.step( 'the preview has the changes, and the page does not', async () => {
		await form.content.click();
		await page.keyboard.type( 'Loud. ' );
		await expect( form.button( 'Save' ) ).toBeEnabled();
		await openTab( 'Code' );
		await form.code.fill( 'A <em>loud</em> book.' );
		const [ preview ] = await Promise.all( [
			page.waitForEvent( 'popup' ),
			form.button( 'Preview' ).click(),
		] );
		await expect( preview.getByText( 'A loud book.' ) ).toBeVisible();
		await preview.goto( `/?p=${ id }&post_type=${ POST_TYPE }` );
		await expect( preview.getByText( 'A "quiet" book.' ) ).toHaveCount( 0 );
		await expect( preview.getByText( /quiet/ ) ).toBeVisible();
		await preview.close();
		expect( ( await getPost( id ) ).content.raw ).toContain( 'quiet' );
	} );

	await test.step( 'an autosave is offered after the browser was closed', async () => {
		// An autosave counts when it is at least a second newer than the post. The script for
		// autosaves also compares with what the editor has a second after it started.
		await page.waitForTimeout( 1100 );
		await form.code.fill( 'A book that is not finished.' );
		await expect
			.poll( async () => {
				// WordPress ignores it while it asks the server for something else.
				await page.evaluate( () =>
					window.wp.autosave.server.triggerSave()
				);
				const autosaves = await requestUtils.rest( {
					path: `${ path }/${ id }/autosaves`,
					params: { context: 'edit' },
				} );
				return autosaves[ 0 ]?.content.raw;
			} )
			.toBe( 'A book that is not finished.' );
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await page.reload();
		await expect(
			page.getByRole( 'link', { name: 'View the autosave' } ).first()
		).toBeVisible();
	} );

	await test.step( 'blocks stay as they are when only a field changes', async () => {
		const blocks =
			'<!-- wp:group {"layout":{"type":"constrained"}} -->\n<div class="wp-block-group"><!-- wp:paragraph -->\n<p>One</p>\n<!-- /wp:paragraph -->\n\n\n<!-- wp:spacer /--></div>\n<!-- /wp:group -->';
		const post = await requestUtils.rest( {
			method: 'POST',
			path,
			data: { title: 'Blocks', status: 'publish', content: blocks },
		} );
		await page.goto( `/wp-admin/post.php?post=${ post.id }&action=edit` );
		await openTab( 'Visual' );
		await form.title.fill( 'Still blocks' );
		await form.button( 'Save' ).click();
		await expect( form.message ).toHaveText( [ /updated/ ] );
		const { content, title } = await getPost( post.id );
		expect( title.raw ).toBe( 'Still blocks' );
		expect( content.raw ).toBe( blocks );
	} );
} );
