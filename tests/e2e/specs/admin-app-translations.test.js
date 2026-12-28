/**
 * External dependencies
 */
import { mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { waitForApp } from '../utils/admin-app';

// The screens of the app, and not the classic ones.
test.use( { extraHTTPHeaders: {} } );

const site = join( process.cwd(), process.env.LOCAL_DIR ?? 'src' );
const LANGUAGE_FILE = join( site, 'wp-content/languages/admin-xx_XX.l10n.php' );

/** PHP that puts each part of `$text` that has words between brackets, and not the tags around it. */
const MARK = `preg_replace( '~(^|>)([^<>]*\\\\p{L}{3}[^<>]*)(?=<|$)~u', '$1⟦$2⟧', $text )`;

/**
 * A language that puts each text of the scripts between brackets. It only has the translations of PHP, so the scripts
 * have to find theirs there.
 */
const LANGUAGE = `<?php
$messages = array();
foreach ( require ABSPATH . WPINC . '/assets/script-texts.php' as $texts ) {
	foreach ( $texts as $key ) {
		$text             = strtok( str_contains( $key, "\\4" ) ? explode( "\\4", $key )[1] : $key, "\\0" );
		$translation      = ${ MARK };
		$messages[ $key ] = "$translation\\0$translation";
	}
}
return array( 'language' => 'xx', 'plural-forms' => 'nplurals=2; plural=n != 1;', 'messages' => $messages );
`;

/** All texts of the scripts that have words. Those with a value in them look different on a screen. */
let texts;

/** Names that are also texts of WordPress. */
const CONTENT = [ 'Uncategorized', 'Google', 'Matt Mullenweg' ];

test.beforeAll( async () => {
	await mkdir( join( site, 'wp-content/languages' ), { recursive: true } );
	await writeFile( LANGUAGE_FILE, LANGUAGE );
	const list = await readFile(
		join( site, 'wp-includes/assets/script-texts.php' ),
		'utf8'
	);
	texts = Array.from(
		// Without the texts of PHP.
		list
			.split( "\n\t'php' =>" )[ 0 ]
			.matchAll( /'((?:\\.|[^'\\])*)'(?=[,)])/g ),
		( [ , text ] ) =>
			text
				.replace( /\\(.)/g, '$1' )
				.split( '\u0004' )
				.at( -1 )
				.split( '\0' )[ 0 ]
	).filter(
		( text ) => /\p{L}{3}/u.test( text ) && ! CONTENT.includes( text )
	);
	expect( texts ).toContain( 'Add filter' );
} );

test.afterAll( () => rm( LANGUAGE_FILE, { force: true } ) );

/**
 * Returns the texts on the page that have a translation, but show without it.
 *
 * @param {Object} page The page.
 */
const getMissing = ( page ) =>
	page.evaluate( ( sources ) => {
		const known = new Set( sources );
		const found = new Set();
		const check = ( text ) =>
			known.has( text?.trim() ) && found.add( text.trim() );
		const isShown = ( element ) =>
			element.checkVisibility( { visibilityProperty: true } ) &&
			! element.closest(
				// Content can have the name of anything.
				'script, style, template, .dataviews-title-field'
			);
		for ( const element of document.body.querySelectorAll( '*' ) ) {
			if ( ! isShown( element ) ) {
				continue;
			}
			for ( const node of element.childNodes ) {
				if ( node.nodeType === Node.TEXT_NODE ) {
					check( node.data );
				}
			}
			for ( const name of [ 'aria-label', 'placeholder', 'title' ] ) {
				check( element.getAttribute( name ) );
			}
		}
		return Array.from( found );
	}, texts );

const SCREENS = {
	Dashboard: 'index.php',
	Posts: 'edit.php',
	Media: 'upload.php',
	Comments: 'edit-comments.php',
	Categories: 'edit-tags.php?taxonomy=category',
	Themes: 'themes.php',
	Styles: 'themes.php?page=styles',
	Templates: 'themes.php?page=templates',
	Patterns: 'themes.php?page=patterns',
	Navigation: 'themes.php?page=navigation',
	Fonts: 'font-library.php',
	Plugins: 'plugins.php',
	Users: 'users.php',
	Tools: 'tools.php',
	'Site Health': 'site-health.php',
	Settings: 'options-general.php',
	Connections: 'options-connectors.php',
};

test.describe( 'Translations of the admin app', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_language',
			`foreach ( array( 'locale', 'determine_locale' ) as $hook ) {
				add_filter( $hook, fn() => 'xx_XX' );
			}
			// This is only about the scripts, so PHP has a translation for all texts.
			$mark = fn( $text, ...$sources ) => in_array( $text, $sources, true ) && 'ltr' !== $text && ! str_contains( $text, '://' ) ? ${ MARK } : $text;
			add_filter( 'gettext', $mark, 10, 2 );
			add_filter( 'gettext_with_context', $mark, 10, 2 );
			add_filter( 'ngettext', $mark, 10, 3 );
			add_filter( 'ngettext_with_context', $mark, 10, 3 );`
		);
	} );

	test( 'has them on every screen', async ( { page, requestUtils } ) => {
		test.slow();
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.createPost( { title: 'Harbour', status: 'draft' } );
		const missing = {};
		for ( const [ name, url ] of Object.entries( SCREENS ) ) {
			await page.goto( `/wp-admin/${ url }` );
			await waitForApp( page );
			const texts = await getMissing( page );
			if ( texts.length ) {
				missing[ name ] = texts;
			}
		}
		expect( missing ).toEqual( {} );
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	test( 'has one line for the button of the menu', async ( { page } ) => {
		await page.goto( '/wp-admin/edit.php' );
		await waitForApp( page );
		const getTexts = () =>
			page.evaluate( () =>
				[ '#menu-users .wp-menu-name', '.collapse-button-label' ].map(
					( selector ) => {
						const range = document.createRange();
						range.selectNodeContents(
							document.querySelector( selector )
						);
						const { left, height } = range.getBoundingClientRect();
						return { left, height };
					}
				)
			);
		const [ item, button ] = await getTexts();
		expect( button.left ).toBeCloseTo( item.left, 0 );
		expect( button.height ).toBeLessThan( 25 );

		await page
			.locator( '.collapse-button-label' )
			.evaluate( ( element ) => ( element.textContent += ' und mehr' ) );
		expect( ( await getTexts() )[ 1 ].height ).toBe( button.height );
	} );

	test( 'has them on screens that open without a page load', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/edit.php' );
		await waitForApp( page );
		await page.evaluate( () => ( window.isSamePage = true ) );
		const missing = {};
		for ( const name of [
			'Navigation',
			'Patterns',
			'Styles',
			'Fonts',
			'Settings',
			'Media',
		] ) {
			const url = SCREENS[ name ];
			await page.evaluate( ( href ) => {
				document
					.querySelector( `#adminmenu a[href="${ href }"]` )
					.click();
			}, url );
			await page.waitForURL( `**/wp-admin/${ url }` );
			await waitForApp( page );
			const found = await getMissing( page );
			if ( found.length ) {
				missing[ name ] = found;
			}
		}
		expect( missing ).toEqual( {} );
		expect( await page.evaluate( () => window.isSamePage ) ).toBe( true );
	} );

	test( 'has them in what loads later', async ( { page, requestUtils } ) => {
		test.slow();
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
			content:
				'<!-- wp:image --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->',
		} );
		await page.goto( '/wp-admin/edit.php' );
		await waitForApp( page );
		const row = page.getByRole( 'row' ).filter( { hasText: 'Harbour' } );
		await row.first().hover();
		await row
			.first()
			.getByRole( 'button', { name: '⟦Quick edit⟧' } )
			.click();
		await expect(
			page.getByRole( 'dialog', { name: '⟦Quick edit⟧: Harbour' } )
		).toBeVisible();
		expect( await getMissing( page ), 'quick edit' ).toEqual( [] );

		await page.goto( '/wp-admin/edit.php' );
		await waitForApp( page );
		await page.keyboard.press( 'ControlOrMeta+k' );
		await expect( page.getByRole( 'option' ).first() ).toBeVisible();
		expect( await getMissing( page ), 'the command palette' ).toEqual( [] );
		await page.keyboard.press( 'Escape' );
		// The name says how many there are, when other tests left something.
		await page
			.getByRole( 'button', { name: /^⟦Notifications/ } )
			.first()
			.click();
		const box = page.getByRole( 'dialog', { name: '⟦Notifications⟧' } );
		await expect(
			box
				.getByRole( 'heading', { level: 3 } )
				.or( box.getByText( '⟦Nothing waits for you⟧' ) )
				.first()
		).toBeVisible();
		expect( await getMissing( page ), 'the notifications' ).toEqual( [] );

		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		const field = page.locator( '.editor-document-field' );
		await expect( field ).toContainText( 'Harbour' );
		await page.keyboard.press( 'Escape' );
		expect( await getMissing( page ), 'the editor' ).toEqual( [] );
		const canvas = page.frameLocator( '[name="editor-canvas"]' );
		await canvas.locator( '.wp-block-image' ).click();
		await canvas.getByRole( 'button', { name: '⟦Media Library⟧' } ).click();
		const dialog = page.getByRole( 'dialog' );
		await expect( dialog.getByRole( 'searchbox' ) ).toBeVisible();
		expect( await getMissing( page ), 'the media library' ).toEqual( [] );
	} );
} );
