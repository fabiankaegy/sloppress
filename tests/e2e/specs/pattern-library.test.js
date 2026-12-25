/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/**
 * Registers a card in three colors, a section with a slot for cards that share
 * their color, and a pattern that is not synced.
 *
 * @param {string} id Makes the patterns unique to one test.
 * @return {string} The plugin.
 */
const getPlugin = ( id ) => `<?php
	add_action( 'init', function () {
		register_block_pattern( 'e2e/card-${ id }', array(
			'title'   => 'Card ${ id }',
			'synced'  => true,
			'content' => '<!-- wp:group {"metadata":{"name":"Card","options":{"tone":{"label":"Tone","choices":[{"value":"white","label":"White"},{"value":"yellow","label":"Yellow","attributes":{"backgroundColor":"yellow"}},{"value":"purple","label":"Purple","attributes":{"backgroundColor":"purple"}}]}}},"backgroundColor":"white"} --><div class="wp-block-group has-white-background-color has-background"><!-- wp:paragraph --><p>Card text</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
		) );
		register_block_pattern( 'e2e/cards-${ id }', array(
			'title'   => 'Section ${ id }',
			'synced'  => true,
			'content' => '<!-- wp:group {"metadata":{"name":"Cards","slot":{"type":"free","allowedPatterns":["e2e/card-${ id }"],"sharedOptions":["tone"]}}} --><div class="wp-block-group"><!-- wp:block {"ref":"e2e/card-${ id }"} /--></div><!-- /wp:group -->',
		) );
		register_block_pattern( 'e2e/text-${ id }', array(
			'title'      => 'Text ${ id }',
			'categories' => array( 'text' ),
			'source'     => 'pattern-directory/core',
			'content'    => '<!-- wp:paragraph --><p>Plain ${ id }</p><!-- /wp:paragraph -->',
		) );
	} );`;

test.describe( 'Pattern library', () => {
	let id, card, section, text;

	test.beforeEach( async ( { muPlugin } ) => {
		// The plugin stays until the next run, so every test needs its own patterns.
		id = randomUUID();
		card = `Card ${ id }`;
		section = `Section ${ id }`;
		text = `Text ${ id }`;
		await muPlugin.write( 'pattern-library.php', getPlugin( id ) );
	} );

	const openPatterns = async ( page ) => {
		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();
		const library = page.getByRole( 'region', { name: 'Block Library' } );
		await library.getByRole( 'tab', { name: 'Patterns' } ).click();
		return library;
	};

	// Cards move while the list gets shorter.
	const searchForTestPatterns = async ( library ) => {
		await library.getByRole( 'searchbox', { name: 'Search' } ).fill( id );
		await expect( library.getByRole( 'option' ) ).toHaveCount( 3 );
		await expect(
			library.locator( '.block-editor-pattern-thumbnail.is-loading' )
		).toHaveCount( 0 );
	};

	// Filters are stored for the user, whom all tests share. So these stay here.
	const visitPatterns = async ( admin, page ) => {
		await page.route( /users(\/|%2F)me/, ( route ) =>
			route.request().method() === 'GET'
				? route.continue()
				: route.fulfill( { json: {} } )
		);
		await admin.visitSiteEditor( { postType: 'wp_block' } );
		return page.getByRole( 'region', { name: 'All patterns' } );
	};

	test( 'inserts a component with the color that was picked on its card', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Sidebar' } );
		const library = await openPatterns( page );
		const swatches = library
			.getByRole( 'group', { name: card } )
			.getByRole( 'group', { name: 'Tone' } );

		await expect(
			swatches.getByRole( 'button', { name: 'White' } )
		).toHaveAttribute( 'aria-pressed', 'true' );
		await swatches.getByRole( 'button', { name: 'Purple' } ).click();
		// The card shows the choice, and nothing is inserted yet.
		await expect(
			library
				.getByRole( 'option', { name: card } )
				.frameLocator( 'iframe' )
				.locator( '.has-purple-background-color' )
		).toBeVisible();
		expect( await editor.getEditedPostContent() ).toBe( '' );

		await library.getByRole( 'option', { name: card } ).click();
		expect( await editor.getEditedPostContent() ).toBe(
			`<!-- wp:block {"ref":"e2e/card-${ id }","options":{"tone":"purple"}} /-->`
		);
	} );

	test( 'narrows the list down by kind and by search', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Filters' } );
		const library = await openPatterns( page );
		const cardOption = library.getByRole( 'option', { name: card } );
		const textOption = library.getByRole( 'option', { name: text } );
		await expect( cardOption ).toBeVisible();
		await expect(
			library
				.getByRole( 'listbox', { name: 'Text' } )
				.getByRole( 'option', { name: text } )
		).toBeVisible();

		await library.getByRole( 'tab', { name: 'Components' } ).click();
		await expect( cardOption ).toBeVisible();
		await expect( textOption ).toBeHidden();

		await library.getByRole( 'tab', { name: 'Sections' } ).click();
		await expect( textOption ).toBeVisible();
		await expect( cardOption ).toBeHidden();

		await library.getByRole( 'searchbox', { name: 'Search' } ).fill( id );
		await expect(
			library
				.getByRole( 'listbox', { name: 'Patterns' } )
				.getByRole( 'option' )
		).toHaveCount( 3 );
	} );

	test( 'shares its filters with the modal, and shows that they are on', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Sources' } );
		const library = await openPatterns( page );
		const count = library.getByText( '1 filter is on' );
		await searchForTestPatterns( library );
		await expect( count ).toBeHidden();

		await library
			.getByRole( 'button', { name: 'Filter patterns' } )
			.click();
		await page
			.getByRole( 'group', { name: 'Source' } )
			.getByRole( 'menuitemradio', { name: 'Pattern Directory' } )
			.click();
		await page.keyboard.press( 'Escape' );
		await expect( library.getByRole( 'option' ) ).toHaveCount( 1 );
		await expect(
			library.getByRole( 'option', { name: text } )
		).toBeVisible();
		await expect( count ).toHaveCount( 1 );

		await library
			.getByRole( 'button', { name: 'Explore all patterns' } )
			.click();
		const modal = page.getByRole( 'dialog', { name: 'Patterns' } );
		await modal
			.getByRole( 'searchbox', { name: 'Search patterns' } )
			.fill( card );
		await expect(
			modal.getByText( 'The filters hide 2 patterns.' )
		).toBeVisible();
		await modal.getByRole( 'button', { name: 'Clear filters' } ).click();
		await expect(
			modal.getByRole( 'option', { name: card } )
		).toBeVisible();
		await modal.getByRole( 'button', { name: 'Close' } ).click();
		await expect( library.getByRole( 'option' ) ).toHaveCount( 3 );
		await expect( count ).toBeHidden();
	} );

	test( 'inserts several patterns at once, in the order of the clicks', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Several' } );
		const library = await openPatterns( page );
		await library
			.getByRole( 'button', { name: 'Explore all patterns' } )
			.click();

		const modal = page.getByRole( 'dialog', { name: 'Patterns' } );
		await modal
			.getByRole( 'searchbox', { name: 'Search patterns' } )
			.fill( id );
		await modal.getByRole( 'option', { name: text } ).click();
		await modal
			.getByRole( 'group', { name: card } )
			.getByRole( 'button', { name: 'Yellow' } )
			.click();
		await modal.getByRole( 'option', { name: card } ).click();
		await expect(
			modal.getByRole( 'option', { name: card, selected: true } )
		).toBeVisible();
		await modal
			.getByRole( 'button', { name: 'Insert 2 patterns' } )
			.click();

		await expect( modal ).toBeHidden();
		expect( await editor.getEditedPostContent() )
			.toBe( `<!-- wp:paragraph {"metadata":{"categories":["text"],"patternName":"e2e/text-${ id }","name":"${ text }"}} -->
<p>Plain ${ id }</p>
<!-- /wp:paragraph -->

<!-- wp:block {"ref":"e2e/card-${ id }","options":{"tone":"yellow"}} /-->` );
	} );

	test( 'shows a pattern up close, and goes back to the list with Escape', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Preview' } );
		const library = await openPatterns( page );
		await library
			.getByRole( 'button', { name: 'Explore all patterns' } )
			.click();

		const modal = page.getByRole( 'dialog', { name: 'Patterns' } );
		await modal.getByRole( 'tab', { name: 'Components' } ).click();
		const openPreview = async ( name ) => {
			await modal.getByRole( 'option', { name } ).hover();
			await modal
				.getByRole( 'group', { name } )
				.getByRole( 'button', { name: 'Preview' } )
				.click();
		};

		await openPreview( section );
		await expect(
			modal.getByRole( 'heading', { name: section } )
		).toBeVisible();
		await expect( modal.getByText( `Takes ${ card }.` ) ).toBeVisible();
		// The section sets this option for all cards in it.
		await expect(
			modal.getByRole( 'option', { name: 'Yellow' } )
		).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect(
			modal
				.getByRole( 'group', { name: section } )
				.getByRole( 'button', { name: 'Preview' } )
		).toBeFocused();

		await openPreview( card );
		// The blocks of a component are those of the original.
		await expect(
			modal.getByRole( 'listitem' ).filter( { hasText: 'Paragraph' } )
		).toBeVisible();
		await expect(
			modal.getByRole( 'definition' ).getByText( `e2e/card-${ id }` )
		).toBeVisible();
		await modal.getByRole( 'radio', { name: 'Mobile' } ).click();
		await expect(
			modal.getByRole( 'radio', { name: 'Mobile' } )
		).toBeChecked();
		await modal.getByRole( 'option', { name: 'Yellow' } ).click();
		await modal
			.getByRole( 'button', { name: 'Insert', exact: true } )
			.click();

		await expect( modal ).toBeHidden();
		expect( await editor.getEditedPostContent() ).toBe(
			`<!-- wp:block {"ref":"e2e/card-${ id }","options":{"tone":"yellow"}} /-->`
		);
	} );

	test( 'stores favorites for the user', async ( { admin, page } ) => {
		await admin.createNewPost( { title: 'Favorites' } );
		const library = await openPatterns( page );
		const saved = page.waitForRequest( ( request ) =>
			request.postData()?.includes( `"e2e/text-${ id }"` )
		);
		await library.getByRole( 'option', { name: text } ).hover();
		await library
			.getByRole( 'group', { name: text } )
			.getByRole( 'button', { name: 'Add to favorites' } )
			.click();
		await library.getByRole( 'tab', { name: 'Favorites' } ).click();
		const favorite = library
			.getByRole( 'listbox', { name: 'Favorites' } )
			.getByRole( 'option', { name: text } );
		await expect( favorite ).toBeVisible();

		const { persisted_preferences: preferences } = (
			await saved
		).postDataJSON().meta;
		expect( preferences.core.favoritePatterns ).toContain(
			`e2e/text-${ id }`
		);

		await favorite.hover();
		await library
			.getByRole( 'group', { name: text } )
			.getByRole( 'button', { name: 'Remove from favorites' } )
			.click();
		await expect( favorite ).toBeHidden();
	} );

	test( 'lists favorites in the Site Editor', async ( { admin, page } ) => {
		const all = await visitPatterns( admin, page );
		await all
			.getByRole( 'searchbox', { name: 'Search' } )
			.fill( `Plain ${ id }` );
		await all.getByRole( 'button', { name: 'Clear filters' } ).click();
		await all
			.getByRole( 'gridcell', { name: text } )
			.getByRole( 'button', { name: 'Add to favorites' } )
			.click();
		await page
			.getByRole( 'region', { name: 'Navigation' } )
			.getByRole( 'button', { name: 'Favorites' } )
			.click();
		await expect(
			page
				.getByRole( 'region', { name: 'Favorites' } )
				.getByRole( 'button', { name: text } )
				.first()
		).toBeVisible();
	} );

	test( 'lists patterns from the directory in the Site Editor when asked to', async ( {
		admin,
		page,
	} ) => {
		const all = await visitPatterns( admin, page );
		const items = all.getByRole( 'gridcell' );
		const search = all.getByRole( 'searchbox', { name: 'Search' } );
		await expect(
			all.getByRole( 'button', { name: 'Source' } )
		).toHaveText( /User, Theme & Plugins/ );

		// The third one is from the directory.
		await search.fill( id );
		await expect( items ).toHaveCount( 2 );
		await search.fill( `Plain ${ id }` );
		await expect( all ).toContainText( 'The filters hide 1 pattern.' );
		await all.getByRole( 'button', { name: 'Clear filters' } ).click();
		await expect( items ).toHaveCount( 1 );

		await all.getByRole( 'button', { name: 'Source' } ).click();
		await page.getByRole( 'option', { name: 'Pattern Directory' } ).click();
		await page.keyboard.press( 'Escape' );
		await search.fill( id );
		await expect( items ).toHaveCount( 1 );
		await expect( items ).toContainText( text );
	} );

	test( 'opens a preview of patterns from code in the Site Editor', async ( {
		admin,
		page,
	} ) => {
		const all = await visitPatterns( admin, page );
		await all.getByText( 'Reset', { exact: true } ).click();
		await page
			.getByRole( 'region', { name: 'Navigation' } )
			.getByRole( 'button', { name: 'Text' } )
			.click();
		const content = page.getByRole( 'region', { name: 'Text' } );
		await content.getByRole( 'searchbox', { name: 'Search' } ).fill( id );
		// Cards move while the list gets shorter, so a click could miss it.
		await expect( content.getByRole( 'gridcell' ) ).toHaveCount( 1 );
		await content.getByRole( 'button', { name: text } ).first().click();

		const modal = page.getByRole( 'dialog', { name: 'Preview' } );
		await expect(
			modal.getByRole( 'heading', { name: text } )
		).toBeVisible();
		await expect(
			modal.frameLocator( 'iframe' ).getByText( `Plain ${ id }` )
		).toBeVisible();
		await expect(
			modal.getByRole( 'definition' ).getByText( 'Text', { exact: true } )
		).toBeVisible();
		// There is nothing to edit, since the pattern is in the code.
		await expect(
			modal.getByRole( 'button', { name: 'Edit' } )
		).toBeHidden();
	} );

	test( 'keeps cards in place in the Site Editor while it loads', async ( {
		admin,
		page,
	} ) => {
		// The browser reports what moved from one frame to the next.
		await page.addInitScript( () => {
			window.movedCards = [];
			new window.PerformanceObserver( ( list ) => {
				for ( const { sources } of list.getEntries() ) {
					for ( const { node } of sources ) {
						const element =
							node instanceof window.Element
								? node
								: node?.parentElement;
						if (
							element?.closest( '.dataviews-view-grid__card' )
						) {
							window.movedCards.push( node.textContent );
						}
					}
				}
			} ).observe( { type: 'layout-shift', buffered: true } );
		} );
		await admin.visitSiteEditor( { postType: 'wp_block' } );
		const all = page.getByRole( 'region', { name: 'All patterns' } );
		const preview = all
			.locator( '.block-editor-pattern-thumbnail' )
			.first();
		await expect( preview.locator( 'iframe' ) ).toBeVisible();
		await expect( preview ).not.toHaveClass( /is-loading/ );
		expect( await page.evaluate( () => window.movedCards ) ).toEqual( [] );
	} );

	test( 'shows previews in the Site Editor while nothing else happens', async ( {
		admin,
		page,
	} ) => {
		const all = await visitPatterns( admin, page );
		await all.getByText( 'Reset', { exact: true } ).click();
		const navigation = page.getByRole( 'region', { name: 'Navigation' } );
		// The mouse stays where it is after the click, which used to leave the
		// previews of about every second list empty.
		for ( const name of [ 'Banners', 'Components', 'Text', 'Posts' ] ) {
			await navigation
				.getByRole( 'button', { name: new RegExp( `^${ name }` ) } )
				.click();
			const preview = page
				.getByRole( 'region', { name } )
				.locator( '.block-editor-pattern-thumbnail' )
				.first();
			await expect( preview ).toBeVisible();
			await expect( preview ).not.toHaveClass( /is-loading/ );
		}
	} );

	test( 'keeps cards in place while their previews load', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Stable' } );
		const library = await openPatterns( page );

		// Collects the heights of every card from the moment that it is there. The
		// previews of these patterns were never on the screen before.
		await library.evaluate( ( element ) => {
			window.cardHeights = new Map();
			const measure = () => {
				const cards = element.querySelectorAll(
					'.block-editor-pattern-grid__option'
				);
				// Only the results of the search are all in view.
				for ( const item of cards.length === 3 ? cards : [] ) {
					if ( ! window.cardHeights.has( item ) ) {
						window.cardHeights.set( item, new Set() );
					}
					window.cardHeights.get( item ).add( item.offsetHeight );
				}
				window.requestAnimationFrame( measure );
			};
			measure();
		} );
		await searchForTestPatterns( library );
		await expect(
			library
				.getByRole( 'option', { name: section } )
				.frameLocator( 'iframe' )
				.getByText( 'Card text' )
		).toBeVisible();

		const heights = await page.evaluate( () =>
			Array.from( window.cardHeights, ( [ item, values ] ) => [
				item.ariaLabel,
				values.size,
			] )
		);
		expect( Object.fromEntries( heights ) ).toEqual( {
			[ card ]: 1,
			[ section ]: 1,
			[ text ]: 1,
		} );
	} );

	test( 'finds a pattern by its content, and lists it as recently used once inserted', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Search' } );
		const library = await openPatterns( page );
		const search = library.getByRole( 'searchbox', { name: 'Search' } );
		const option = library.getByRole( 'option', { name: text } );

		await search.fill( `plain ${ id.slice( 0, 8 ) }` );
		await expect( library.getByRole( 'option' ) ).toHaveCount( 1 );
		await option.click();

		await search.fill( 'qqqqqq' );
		await expect( library.getByText( 'No results found.' ) ).toBeVisible();

		await search.fill( '' );
		await library.getByRole( 'tab', { name: 'Components' } ).click();
		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();
		await openPatterns( page );
		await expect(
			library
				.getByRole( 'listbox', { name: 'Recently used' } )
				.getByRole( 'option' )
				.first()
		).toHaveAccessibleName( text );
	} );

	test( 'shows where a pattern goes, and lets it be dragged there', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Place' } );
		await editor.setContent( `<!-- wp:paragraph -->
<p>First</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Second</p>
<!-- /wp:paragraph -->` );
		const library = await openPatterns( page );
		await searchForTestPatterns( library );
		const option = library.getByRole( 'option', { name: text } );
		const previewed = editor.canvas.getByText( `Plain ${ id }` );

		await option.hover();
		await expect( previewed ).toBeVisible();
		expect( await editor.getEditedPostContent() ).not.toContain( id );
		await page.mouse.move( 0, 0 );
		await expect( previewed ).toBeHidden();

		await option.hover();
		await page.mouse.down();
		// The page moves back once the drag starts.
		await page.mouse.move( 500, 500, { steps: 10 } );
		await expect( previewed ).toBeHidden();
		const target = await editor.canvas
			.getByRole( 'document', { name: 'Block: Paragraph' } )
			.filter( { hasText: 'Second' } )
			.boundingBox();
		await page.mouse.move( target.x + 200, target.y + 40, { steps: 10 } );
		await page.mouse.move( target.x + 200, target.y + 2, { steps: 5 } );
		// The line follows the pointer with a delay.
		const line = page.locator(
			'.block-editor-block-list__insertion-point-indicator'
		);
		await expect
			.poll( async () => ( await line.boundingBox() )?.y )
			.toBeLessThanOrEqual( target.y );
		await page.mouse.up();

		await expect
			.poll( editor.getBlocks )
			.toMatchObject( [
				{ attributes: { content: 'First' } },
				{ attributes: { content: `Plain ${ id }` } },
				{ attributes: { content: 'Second' } },
			] );
		await expect( previewed ).toHaveCount( 1 );
	} );

	test( 'keeps the content of a section when its design changes', async ( {
		admin,
		editor,
		muPlugin,
		page,
	} ) => {
		const getSection = ( name, tag, level ) => `
			register_block_pattern( 'e2e/${ name }-${ id }', array(
				'title'   => '${ name } ${ id }',
				'content' => '<!-- wp:${ tag } --><${ tag === 'quote' ? 'blockquote' : 'div' } class="wp-block-${ tag }"><!-- wp:heading {"level":${ level }} --><h${ level } class="wp-block-heading">Title</h${ level }><!-- /wp:heading --><!-- wp:paragraph --><p>${ name }</p><!-- /wp:paragraph --></${ tag === 'quote' ? 'blockquote' : 'div' }><!-- /wp:${ tag } -->',
			) );`;
		await muPlugin.write(
			'pattern-designs.php',
			`<?php add_action( 'init', function () {
				${ getSection( 'Old', 'group', 2 ) }
				${ getSection( 'New', 'quote', 3 ) }
			} );`
		);
		await admin.createNewPost( { title: 'Design', postType: 'page' } );
		await editor.setContent(
			`<!-- wp:group {"metadata":{"patternName":"e2e/Old-${ id }","name":"Old ${ id }"}} --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">My title</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph --></div><!-- /wp:group -->`
		);
		await editor.selectBlocks(
			editor.canvas.locator( '[data-type="core/group"]' )
		);
		await editor.clickBlockToolbarButton( 'Change design' );
		const modal = page.getByRole( 'dialog', { name: 'Change design' } );
		await modal.getByRole( 'searchbox' ).fill( id );
		// A design with a place for everything comes first. The others say what is
		// missing.
		const options = modal.getByRole( 'option' );
		await expect( options.first() ).toHaveAccessibleName( `New ${ id }` );
		await expect( options.first() ).not.toHaveAccessibleDescription(
			/No place for/
		);
		await expect(
			modal.getByRole( 'option', { name: text } )
		).toHaveAccessibleDescription( 'No place for: Heading.' );
		await options.first().click();

		// The title was changed, and the text was still that of the old pattern.
		await expect.poll( editor.getBlocks ).toMatchObject( [
			{
				name: 'core/quote',
				innerBlocks: [
					{ attributes: { content: 'My title', level: 3 } },
					{ attributes: { content: 'New' } },
				],
			},
		] );
	} );

	test( 'keeps the blocks in a slot when the design of a component changes', async ( {
		admin,
		editor,
		muPlugin,
		page,
	} ) => {
		await muPlugin.write(
			'pattern-designs.php',
			`<?php add_action( 'init', function () {
				register_block_pattern( 'e2e/other-${ id }', array(
					'title'   => 'Other ${ id }',
					'synced'  => true,
					'content' => '<!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:group {"metadata":{"name":"Cards","slot":{"type":"free"}}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Sample</p><!-- /wp:paragraph --></div><!-- /wp:group --></blockquote><!-- /wp:quote -->',
				) );
			} );`
		);
		await admin.createNewPost( { title: 'Slots', postType: 'page' } );
		const cards = [ 'yellow', 'purple' ]
			.map(
				( tone ) =>
					`<!-- wp:block {"ref":"e2e/card-${ id }","options":{"tone":"${ tone }"}} /-->`
			)
			.join( '\n\n' );
		const getInstance = ( name ) =>
			`<!-- wp:block {"ref":"e2e/${ name }-${ id }"} -->
<!-- wp:slot {"name":"Cards"} -->
${ cards }
<!-- /wp:slot -->
<!-- /wp:block -->`;
		await editor.setContent( getInstance( 'cards' ) );
		await expect( editor.canvas.getByText( 'Card text' ) ).toHaveCount( 2 );

		await editor.selectBlocks(
			editor.canvas.locator( '[data-type="core/block"]' ).first()
		);
		await editor.clickBlockToolbarButton( 'Change design' );
		const modal = page.getByRole( 'dialog', { name: 'Change design' } );
		await modal.getByRole( 'searchbox' ).fill( id );
		const option = modal.getByRole( 'option', { name: `Other ${ id }` } );
		await expect( option ).not.toHaveAccessibleDescription(
			/No place for/
		);
		await option.click();

		await expect( editor.canvas.getByText( 'Card text' ) ).toHaveCount( 2 );
		expect( await editor.getEditedPostContent() ).toBe(
			getInstance( 'other' )
		);
	} );

	test( 'starts a new page with a pattern', async ( {
		admin,
		editor,
		muPlugin,
		page,
	} ) => {
		const getStarter = ( postType ) => `
			register_block_pattern( 'e2e/${ postType }-${ id }', array(
				'title'      => 'Start ${ postType } ${ id }',
				'blockTypes' => array( 'core/post-content' ),
				'postTypes'  => array( '${ postType }' ),
				'content'    => '<!-- wp:heading --><h2 class="wp-block-heading">Start</h2><!-- /wp:heading --><!-- wp:paragraph --><p>${ postType }</p><!-- /wp:paragraph -->',
			) );`;
		// Not for posts, since it would also open for the tests that come after.
		await muPlugin.write(
			'pattern-starters.php',
			`<?php add_action( 'init', function () {
				${ getStarter( 'page' ) }
				${ getStarter( 'event' ) }
			} );`
		);
		await admin.createNewPost( { postType: 'page' } );
		const modal = page.getByRole( 'dialog', { name: 'Choose a pattern' } );
		await expect(
			modal.getByRole( 'tab', { name: 'Pages' } )
		).toHaveAttribute( 'aria-selected', 'true' );
		await expect(
			modal.getByRole( 'option', { name: `Start event ${ id }` } )
		).toBeHidden();
		await modal
			.getByRole( 'option', { name: `Start page ${ id }` } )
			.click();

		await expect( modal ).toBeHidden();
		await expect.poll( editor.getBlocks ).toMatchObject( [
			{ name: 'core/heading', attributes: { content: 'Start' } },
			{ name: 'core/paragraph', attributes: { content: 'page' } },
		] );
	} );

	test( 'adds several patterns to a category in the Site Editor', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const names = [ `One ${ id }`, `Two ${ id }` ];
		await Promise.all(
			names.map( ( title ) =>
				requestUtils.createBlock( {
					title,
					status: 'publish',
					content:
						'<!-- wp:paragraph --><p>Mine</p><!-- /wp:paragraph -->',
				} )
			)
		);
		await admin.visitSiteEditor( { postType: 'wp_block' } );
		const all = page.getByRole( 'region', { name: 'All patterns' } );
		await all.getByRole( 'searchbox', { name: 'Search' } ).fill( id );
		for ( const name of names ) {
			const card = all.getByRole( 'gridcell', { name } );
			await card.hover();
			await card.getByRole( 'checkbox' ).click();
		}
		await all.getByRole( 'button', { name: 'Add to category' } ).click();

		const modal = page.getByRole( 'dialog', { name: 'Add to category' } );
		await modal
			.getByRole( 'combobox', { name: 'Categories' } )
			.fill( `Mine ${ id }` );
		await page.keyboard.press( 'Enter' );
		await modal.getByRole( 'button', { name: 'Add', exact: true } ).click();
		await expect( modal ).toBeHidden();

		await page
			.getByRole( 'region', { name: 'Navigation' } )
			.getByRole( 'button', { name: `Mine ${ id }` } )
			.click();
		await expect(
			page
				.getByRole( 'region', { name: `Mine ${ id }` } )
				.getByRole( 'gridcell' )
		).toHaveCount( 2 );
	} );
} );
