/**
 * External dependencies
 */
const fs = require( 'fs' );
const path = require( 'path' );

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/*
 * PHP makes a picture of the canvas, which people see until the editor is ready. Nothing may
 * move when the editor replaces it, so this compares the position of every block and text.
 */

const FIXTURES = path.resolve(
	__dirname,
	'../../../gutenberg/test/integration/fixtures/blocks'
);
const IMAGE = path.resolve( __dirname, '../../phpunit/data/images/canola.jpg' );

// The fixtures of the blocks that have a canvas. The others have markup that the editor changes.
const BLOCKS =
	/^core__(audio|buttons|columns|cover__(alt|duotone|gradient-custom|solid)|details|group|heading|image(__[acm].*(caption|link))?|list__ul|media-text(__(image|video).*)?|paragraph__align|preformatted|pullquote|quote|separator|spacer|table(__(caption|scope).*)?|verse|video)(__.*)?\.html$/;

const LAYOUTS = `<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->
<!-- wp:paragraph --><p>Ends with a line break<br></p><!-- /wp:paragraph -->
<!-- wp:group {"align":"full","layout":{"type":"constrained"},"style":{"spacing":{"padding":{"top":"40px"}}}} --><div class="wp-block-group alignfull" style="padding-top:40px"><!-- wp:columns {"align":"wide"} --><div class="wp-block-columns alignwide"><!-- wp:column {"width":"66.66%"} --><div class="wp-block-column" style="flex-basis:66.66%"><!-- wp:heading {"align":"wide"} --><h2 class="wp-block-heading alignwide">Wide</h2><!-- /wp:heading --></div><!-- /wp:column --><!-- wp:column {"width":"33.33%"} --><div class="wp-block-column" style="flex-basis:33.33%"><!-- wp:paragraph --><p>Side</p><!-- /wp:paragraph --></div><!-- /wp:column --></div><!-- /wp:columns --></div><!-- /wp:group -->
<!-- wp:group {"layout":{"type":"flex","justifyContent":"space-between"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Left</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Right</p><!-- /wp:paragraph --></div><!-- /wp:group -->
<!-- wp:group {"layout":{"type":"flex"}} --><div class="wp-block-group"><!-- wp:paragraph {"style":{"typography":{"fontSize":"10px","lineHeight":"1"}}} --><p style="font-size:10px;line-height:1">Small</p><!-- /wp:paragraph --><!-- wp:spacer {"height":"40px"} --><div style="height:40px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer --></div><!-- /wp:group -->
<!-- wp:group {"layout":{"type":"flex","orientation":"vertical"}} --><div class="wp-block-group"><!-- wp:spacer {"height":"40px"} --><div style="height:40px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer --><!-- wp:paragraph --><p>Below</p><!-- /wp:paragraph --></div><!-- /wp:group -->
<!-- wp:image {"id":ID,"align":"left","width":"200px"} --><figure class="wp-block-image alignleft is-resized"><img src="URL" alt="" class="wp-image-ID" style="width:200px"/></figure><!-- /wp:image -->
<!-- wp:paragraph --><p>Next to the image</p><!-- /wp:paragraph -->
<!-- wp:gallery {"linkTo":"none","align":"wide"} --><figure class="wp-block-gallery alignwide has-nested-images columns-default is-cropped"><!-- wp:image {"id":ID} --><figure class="wp-block-image"><img src="URL" alt="" class="wp-image-ID"/><figcaption class="wp-element-caption">Caption</figcaption></figure><!-- /wp:image --><!-- wp:image {"id":ID} --><figure class="wp-block-image"><img src="URL" alt="" class="wp-image-ID"/></figure><!-- /wp:image --></figure><!-- /wp:gallery -->`;

// Blocks that the server renders like the editor, and not like the site.
const DYNAMIC = `<!-- wp:paragraph --><p>Written on <data class="wp-bit" value="core/post-data" data-field="date">a day</data>.</p><!-- /wp:paragraph -->
<!-- wp:paragraph --><p>${ `The date <data class="wp-bit" value="core/post-data" data-field="date">a day</data> is long, `.repeat(
	9
) }so it breaks.</p><!-- /wp:paragraph -->
<!-- wp:query {"queryId":1,"query":{"perPage":3,"postType":"post","order":"asc","orderBy":"date","sticky":""}} --><div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} --><!-- wp:post-featured-image {"isLink":true,"aspectRatio":"4/3"} /--><!-- wp:post-title {"level":3,"isLink":true} /--><!-- wp:post-date {"metadata":{"bindings":{"datetime":{"source":"core/post-data","args":{"field":"date"}}}}} /--><!-- wp:post-terms {"term":"category"} /--><!-- wp:post-terms {"term":"post_tag","prefix":"Tags: "} /--><!-- wp:post-excerpt {"excerptLength":10} /--><!-- wp:post-excerpt {"moreText":"More","showMoreOnNewLine":false} /--><!-- wp:read-more /--><!-- wp:paragraph --><p>From <data class="wp-bit" value="core/post-data" data-field="date">a day</data></p><!-- /wp:paragraph --><!-- /wp:post-template --><!-- wp:query-no-results --><!-- wp:paragraph --><p>Nothing</p><!-- /wp:paragraph --><!-- /wp:query-no-results --><!-- wp:query-pagination {"paginationArrow":"arrow"} --><!-- wp:query-pagination-previous /--><!-- wp:query-pagination-numbers /--><!-- wp:query-pagination-next {"label":"Go on"} /--><!-- /wp:query-pagination --></div><!-- /wp:query -->
<!-- wp:query {"queryId":2,"query":{"perPage":3,"postType":"post","offset":1}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->
<!-- wp:query {"queryId":3,"query":{"perPage":3,"postType":"post","search":"xyzzy"}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->
<!-- wp:social-links {"showLabels":true} --><ul class="wp-block-social-links has-visible-labels"><!-- wp:social-link {"url":"https://example.org","service":"mastodon"} /--><!-- wp:social-link {"service":"bluesky","label":"Later"} /--></ul><!-- /wp:social-links -->
<!-- wp:shortcode -->[gallery ids="1,2"]<!-- /wp:shortcode -->`;

// The canvas ends in front of the list of posts.
const UNKNOWN = `<!-- wp:heading {"textAlign":"center"} --><h2 class="wp-block-heading has-text-align-center">Two <br>lines</h2><!-- /wp:heading -->
<!-- wp:latest-posts {"align":"wide"} /-->
<!-- wp:paragraph --><p>After it</p><!-- /wp:paragraph -->`;

// Returns the position and the style of the title, all blocks, and all text.
const measure = () => {
	const items = [];
	const add = ( name, node, element ) => {
		const { left, top, width, height } = node.getBoundingClientRect();
		const { color, backgroundColor, fontSize, textDecorationLine } =
			window.getComputedStyle( element );
		if ( width && height ) {
			items.push( {
				name,
				left,
				top: top + window.scrollY,
				width,
				height,
				// The width of each line of a text. It can end with a space, which can be a box of its own.
				lines:
					node === element
						? []
						: Object.values(
								Object.groupBy(
									node.getClientRects(),
									( rect ) => Math.round( rect.top )
								)
						  ).map( ( line ) =>
								line.reduce(
									( sum, rect ) => sum + rect.width,
									0
								)
						  ),
				space: parseFloat( fontSize ) / 2,
				style: `${ color } ${ backgroundColor } ${ textDecorationLine }`,
			} );
		}
	};
	const walker = document.createTreeWalker(
		document.body,
		window.NodeFilter.SHOW_TEXT | window.NodeFilter.SHOW_ELEMENT
	);
	while ( walker.nextNode() ) {
		const node = walker.currentNode;
		if ( node.nodeType === window.Node.ELEMENT_NODE ) {
			if ( node.dataset.type ) {
				add( node.dataset.type, node, node );
			}
		} else if (
			node.data.replace( /[\s\uFEFF]+/g, '' ) &&
			// Plugins can add marks to the editor, but they are not part of the post.
			! node.parentElement.closest(
				'style, script, pre, .components-drop-zone, [data-marks]'
			)
		) {
			const range = document.createRange();
			range.selectNodeContents( node );
			add(
				node.data.replace( /[\s\uFEFF]+/g, ' ' ).trim(),
				range,
				node.parentElement
			);
		}
	}
	return items;
};

test.describe( 'The canvas of the editor from the server', () => {
	let posts;

	test.beforeAll( async ( { requestUtils } ) => {
		const { id, source_url: url } = await requestUtils.uploadMedia( IMAGE );
		const blocks = fs
			.readdirSync( FIXTURES )
			.filter(
				( file ) =>
					BLOCKS.test( file ) &&
					! /serialized|deprecated|bindings/.test( file )
			)
			.map( ( file ) =>
				fs.readFileSync( path.join( FIXTURES, file ), 'utf8' )
			)
			.join( '\n' );
		posts = [];
		for ( const content of [
			blocks,
			LAYOUTS.replaceAll( 'ID', id ).replaceAll( 'URL', url ),
			DYNAMIC,
			UNKNOWN,
			'',
		] ) {
			posts.push(
				await requestUtils.createPost( {
					title: 'A title that is long enough for more than one line in a narrow window',
					content,
					status: 'publish',
					// The others show that there is none.
					featured_media: posts.length ? 0 : id,
				} )
			);
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyone' );
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllMedia();
		// The narrow window closes the sidebar, also for the next page.
		await requestUtils.resetPreferences();
	} );

	// A block theme, and classic themes. Each of these needs something in the canvas that the others do not.
	for ( const theme of [
		'twentytwentyfive',
		'twentytwenty',
		'twentynineteen',
		'twentysixteen',
		'twentyten',
	] ) {
		test( `has everything in the same place as the editor in ${ theme }`, async ( {
			admin,
			context,
			page,
			requestUtils,
		} ) => {
			await requestUtils.activateTheme( theme );
			const canvas = await context.newPage();

			for ( const { id, content } of posts ) {
				const isComplete = content.raw !== UNKNOWN;
				for ( const width of [ 1400, 600 ] ) {
					await page.setViewportSize( { width, height: 900 } );
					await admin.editPost( id );
					const frame = page.locator(
						'iframe[name="editor-canvas"]'
					);
					const { width: canvasWidth, height } =
						await frame.boundingBox();
					await canvas.setViewportSize( {
						width: Math.round( canvasWidth ),
						height: Math.round( height ),
					} );
					await canvas.goto(
						`/wp-admin/post.php?post=${ id }&action=canvas`
					);
					await expect( canvas.locator( 'html' ) ).toHaveAttribute(
						'data-wp-canvas',
						isComplete ? '' : 'start'
					);

					await expect( async () => {
						const expected = await page
							.frame( 'editor-canvas' )
							.evaluate( measure );
						const actual = await canvas.evaluate( measure );
						if ( ! isComplete ) {
							expect( expected.length ).toBeGreaterThan(
								actual.length
							);
							expected.length = actual.length;
						}
						const list = ( items ) =>
							items.map(
								( { name, style } ) => `${ name } ${ style }`
							);
						expect( list( actual ) ).toEqual( list( expected ) );

						const moved = expected.filter(
							( item, index ) =>
								[ 'left', 'top', 'height' ].some(
									( key ) =>
										Math.abs(
											item[ key ] - actual[ index ][ key ]
										) > 1
								) ||
								item.lines.length !==
									actual[ index ].lines.length ||
								item.lines.some(
									( line, number ) =>
										Math.abs(
											line -
												actual[ index ].lines[ number ]
										) > item.space
								)
						);
						expect( moved ).toEqual( [] );
					} ).toPass( { timeout: 15000 } );
				}
			}
			await canvas.close();
		} );
	}

	test( 'has no scripts, and another page can read it', async ( {
		page,
	} ) => {
		const response = await page.goto(
			`/wp-admin/post.php?post=${ posts[ 0 ].id }&action=canvas`
		);
		const headers = response.headers();

		expect( headers[ 'content-security-policy' ] ).toBe(
			"script-src 'none'; frame-ancestors 'self'"
		);
		expect( headers ).not.toHaveProperty( 'document-isolation-policy' );
	} );

	test( 'shows a new post without creating it', async ( {
		page,
		requestUtils,
	} ) => {
		const getNewest = async () =>
			( await requestUtils.createPost( { title: 'Newest' } ) ).id;
		const id = await getNewest();
		await page.goto( '/wp-admin/post-new.php?action=canvas' );

		await expect( page.locator( 'html[data-wp-canvas]' ) ).toHaveCount( 1 );
		await expect( page.locator( '.editor-post-title' ) ).toBeVisible();
		expect( await getNewest() ).toBe( id + 1 );
	} );

	test( 'does not lock the post', async ( { page, requestUtils } ) => {
		const { id } = await requestUtils.createPost( {
			title: 'Nobody edits this',
			status: 'draft',
		} );
		await page.goto( `/wp-admin/post.php?post=${ id }&action=canvas` );
		await page.goto( '/wp-admin/edit.php?posts_list=classic' );

		await expect( page.locator( `#post-${ id }` ) ).toBeVisible();
		await expect( page.locator( `#post-${ id }` ) ).not.toHaveClass(
			/wp-locked/
		);
	} );
} );
