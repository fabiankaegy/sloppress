/**
 * External dependencies
 */
import { basename } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/**
 * A few texts in each language, so that the test does not have to download language packs. Like in those, some texts are
 * only in the files for scripts. Others are only in the ones for PHP.
 */
const LANGUAGES = {
	de_DE: {
		lang: 'de',
		dir: 'ltr',
		plural: 'nplurals=2; plural=n != 1;',
		php: {
			html_lang_attribute: 'de',
			Posts: 'Beiträge',
			Title: 'Titel',
			Date: 'Datum',
			'%s item\0%s items': '%s Element\0%s Elemente',
		},
		scripts: {
			'Add filter': [ 'Filter hinzufügen' ],
			Search: [ 'Suchen' ],
			'text direction\u0004ltr': [ 'ltr' ],
			'%1$s of %2$s item': [
				'%1$s von %2$s Element',
				'%1$s von %2$s Elementen',
			],
			'%d Item': [ '%d Element', '%d Elemente' ],
		},
	},
	ar: {
		lang: 'ar',
		dir: 'rtl',
		plural: 'nplurals=6; plural=(n==0) ? 0 : (n==1) ? 1 : (n==2) ? 2 : (n%100>=3 && n%100<=10) ? 3 : (n%100>=11 && n%100<=99) ? 4 : 5;',
		php: {
			html_lang_attribute: 'ar',
			'text direction\u0004ltr': 'rtl',
			Posts: 'المقالات',
			Title: 'العنوان',
			Date: 'التاريخ',
		},
		scripts: {
			'Add filter': [ 'إضافة تصفية' ],
			Search: [ 'بحث' ],
			'text direction\u0004ltr': [ 'rtl' ],
			'%1$s of %2$s item': Array( 6 ).fill( '%1$s من %2$s عناصر' ),
			'%d Item': Array( 6 ).fill( '%d عناصر' ),
		},
	},
};

const SCREENS = [
	'index.php',
	'edit.php',
	'edit.php?post_type=page',
	'upload.php?mode=list',
	'upload.php?mode=grid',
	'edit-comments.php',
	'edit-tags.php?taxonomy=category',
	'users.php',
	'plugins.php',
	'themes.php',
	'tools.php',
	'options-general.php',
	'profile.php',
];

const toPhp = ( value ) =>
	`json_decode( base64_decode( '${ Buffer.from(
		JSON.stringify( value )
	).toString( 'base64' ) }' ), true )`;

/** Returns a plugin that only changes requests with the cookie. The other tests stay in English. */
const getPlugin = ( locale, file, { plural, scripts } ) => {
	const json = {
		locale_data: {
			messages: {
				'': { domain: 'messages', 'plural-forms': plural },
				...scripts,
			},
		},
	};
	return `<?php
if ( '${ locale }' !== ( $_COOKIE['e2e_language'] ?? '' ) ) {
	return;
}
add_filter( 'locale', static fn () => '${ locale }' );
add_filter( 'determine_locale', static fn () => '${ locale }' );
add_filter( 'load_translation_file', static fn ( $file, $domain ) => 'default' === $domain ? __DIR__ . '/${ file }' : $file, 10, 2 );
add_filter( 'pre_load_script_translations', static fn ( $json, $file, $handle, $domain ) => 'default' === $domain ? wp_json_encode( ${ toPhp(
		json
	) } ) : $json, 10, 4 );
// A site has more posts than a test can create, so that numbers have a separator.
add_filter( 'found_posts', static fn ( $found, $query ) => $query->is_main_query() ? 5014 : $found, 10, 2 );
`;
};

for ( const [ locale, language ] of Object.entries( LANGUAGES ) ) {
	test( `The screens of the admin stay as PHP renders them in ${ locale }`, async ( {
		muPlugin,
		page,
		context,
		baseURL,
	} ) => {
		// As a plugin, this file does nothing.
		const file = await muPlugin.write(
			'language.l10n.php',
			`<?php return ${ toPhp( {
				'plural-forms': language.plural,
				messages: language.php,
			} ) };`
		);
		await muPlugin.write(
			'language.php',
			getPlugin( locale, basename( file ), language )
		);
		await context.addCookies( [
			{ name: 'e2e_language', value: locale, url: baseURL },
		] );
		// React throws away the HTML when it is different, and only says so in an error.
		const errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		page.on( 'console', ( message ) => {
			if (
				message.type() === 'error' &&
				/hydrat|React error/i.test( message.text() )
			) {
				errors.push( message.text() );
			}
		} );

		// The browser of the test is in English.
		for ( const screen of SCREENS ) {
			await test.step( screen, async () => {
				await page.goto( `/wp-admin/${ screen }` );
				const html = page.locator( 'html' );
				await expect( html ).toHaveAttribute( 'lang', language.lang );
				expect(
					await html.evaluate( ( { dir } ) => dir || 'ltr' )
				).toBe( language.dir );
				// React is done when the browser has nothing else to do.
				await page.evaluate(
					() =>
						new Promise( ( resolve ) =>
							window.requestIdleCallback( resolve, {
								timeout: 5000,
							} )
						)
				);
				expect( errors ).toEqual( [] );
			} );
		}
	} );
}
