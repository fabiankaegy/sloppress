/**
 * External dependencies
 */
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/*
 * What a page of the site may need. Nothing here depends on how busy a computer is, so there
 * are no times. When a page needs more, change its number in the file, and say in the pull
 * request why it is worth it. When it needs less, lower the number.
 */
const FILE = 'tools/slopfork/front-end/budget.json';
const budget = JSON.parse( readFileSync( FILE, 'utf8' ) );

const UNITS = {
	queries: 'queries',
	// Most of the work of PHP comes with a filter, so this follows the CPU without its noise.
	filters: 'calls of filters',
	php: 'PHP files',
	html: 'KB of HTML, with the styles in it',
	blocking: 'stylesheets that the browser waits for',
	css: 'KB in these stylesheets',
	js: 'KB of JavaScript',
};

const paragraph =
	'<!-- wp:paragraph --><p>A walk along the river, with <a href="/">a link</a> and “quotes”.</p><!-- /wp:paragraph -->';
const blocks = `
<!-- wp:heading --><h2 class="wp-block-heading">A heading</h2><!-- /wp:heading -->
${ paragraph }
<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>One</li><!-- /wp:list-item --><!-- wp:list-item --><li>Two</li><!-- /wp:list-item --></ul><!-- /wp:list -->
<!-- wp:quote --><blockquote class="wp-block-quote">${ paragraph }</blockquote><!-- /wp:quote -->
<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column">${ paragraph }</div><!-- /wp:column --><!-- wp:column --><div class="wp-block-column">${ paragraph }</div><!-- /wp:column --></div><!-- /wp:columns -->
<!-- wp:group {"style":{"spacing":{"padding":{"top":"2rem"}},"color":{"background":"#eeeeee"}},"layout":{"type":"constrained"}} --><div class="wp-block-group has-background" style="background-color:#eeeeee;padding-top:2rem">${ paragraph }<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/">Read more</a></div><!-- /wp:button --></div><!-- /wp:buttons --></div><!-- /wp:group -->`;
const menu = Array.from(
	{ length: 20 },
	( _, index ) =>
		`<!-- wp:navigation-link {"label":"Item ${ index }","url":"/item-${ index }/","kind":"custom"} /-->`
).join( '' );

const paths = {};

test.describe( 'The budget of the front end', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllPages();
		await requestUtils.deleteAllMenus();
		await requestUtils.createNavigationMenu( {
			title: 'Menu',
			content: menu,
		} );
		for ( let index = 1; index < 10; index++ ) {
			await requestUtils.createPost( {
				title: `Post ${ index }`,
				content: paragraph.repeat( 4 ),
				status: 'publish',
				date: `2026-01-0${ index }T10:00:00`,
			} );
		}
		const { link } = await requestUtils.createPost( {
			title: 'A long post',
			content: blocks.repeat( 8 ),
			status: 'publish',
			date: '2026-01-10T10:00:00',
		} );
		paths[ 'A list of posts' ] = '/';
		paths[ 'A long post' ] = link;
		paths[ 'Nothing found' ] = '/?p=999999';
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyone' );
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllMenus();
	} );

	for ( const theme of [ 'ipsum', 'twentytwentyfive' ] ) {
		test( `is enough for the theme ${ theme }`, async ( {
			muPlugin,
			playwright,
			requestUtils,
			baseURL,
		} ) => {
			await muPlugin.write(
				'count-work.php',
				readFileSync( 'tests/e2e/assets/count-work.php', 'utf8' )
			);
			await requestUtils.activateTheme( theme );
			// Without this, the visitor would have the login of the other tests.
			const visitor = await playwright.request.newContext( {
				baseURL,
				storageState: { cookies: [], origins: [] },
				extraHTTPHeaders: { 'X-E2E-Count-Work': '1' },
			} );
			const getSize = async ( url ) =>
				gzipSync( await ( await visitor.get( url ) ).body() ).length /
				1000;

			const all = {};
			const problems = [];
			const measure = async ( name, path ) => {
				// The first visits fill caches in the database.
				let html, work;
				for ( let index = 0; index < 3; index++ ) {
					html = await ( await visitor.get( path ) ).text();
					work = JSON.parse(
						html.match( /<!-- work: (.*?) -->/ )[ 1 ]
					);
				}
				const styles = [
					...html.matchAll(
						/<link rel=['"]stylesheet['"][^>]*href=['"]([^'"]+)/g
					),
				].map( ( match ) => match[ 1 ] );
				const scripts = new Set(
					[
						...html.matchAll( /<script[^>]*\ssrc=['"]([^'"]+)/g ),
						...html.matchAll(
							/<link rel=['"]modulepreload['"][^>]*href=['"]([^'"]+)/g
						),
					].map( ( match ) => match[ 1 ] )
				);
				const sum = async ( urls ) =>
					Math.round(
						(
							await Promise.all( [ ...urls ].map( getSize ) )
						).reduce( ( a, b ) => a + b, 0 )
					);
				const used = {
					queries: work.queries,
					filters: work.filters,
					php: work.php,
					html: Math.round(
						gzipSync( Buffer.from( html ) ).length / 1000
					),
					blocking: styles.length,
					css: await sum( styles ),
					js: await sum( scripts ),
				};
				expect(
					[
						...work.assistant,
						...styles,
						...scripts,
					].filter( ( file ) => /assistant|references/.test( file ) ),
					'The assistant costs visitors nothing, not even a file.'
				).toEqual( [] );
				const limits = budget.pages[ `${ theme }: ${ name }` ];
				all[ `${ theme }: ${ name }` ] = used;
				for ( const key of Object.keys( UNITS ) ) {
					if (
						limits &&
						used[ key ] > limits[ key ] + budget.tolerance[ key ]
					) {
						problems.push(
							`“${ name }” in ${ theme } needs ${ used[ key ] } ${
								UNITS[ key ]
							}, and its budget is ${ limits[ key ] }.${
								key === 'filters'
									? ` Most are ${ JSON.stringify(
											work.most
									  ) }.`
									: ''
							}`
						);
					}
				}
			};
			// Nobody has changed anything in the editor yet.
			await visitor.get( '/', {
				headers: { 'X-E2E-Count-Work': 'untouched' },
			} );
			for ( const [ name, path ] of Object.entries( paths ) ) {
				await measure( name, path );
			}
			// Somebody has opened Styles or the editor once, as on nearly every real site. The files are the same then.
			await visitor.get( '/', {
				headers: { 'X-E2E-Count-Work': 'opened' },
			} );
			for ( const [ name, path ] of Object.entries( paths ) ) {
				const opened = `${ name }, Styles opened once`;
				await measure( opened, path );
				// Otherwise, this would be the first case again.
				expect(
					all[ `${ theme }: ${ opened }` ].queries
				).toBeGreaterThan( all[ `${ theme }: ${ name }` ].queries );
			}
			await visitor.dispose();

			// The numbers come from CI, because it checks them. Its files are not minified, so the sizes are larger than for visitors.
			expect(
				Object.keys( all ).filter( ( key ) => ! budget.pages[ key ] ),
				`These pages have no budget in ${ FILE } yet. They need ${ JSON.stringify(
					all
				) }`
			).toEqual( [] );
			expect(
				problems,
				`If it is worth that, change the number in ${ FILE }, and say why. All numbers: ${ JSON.stringify(
					all
				) }`
			).toEqual( [] );
		} );
	}
} );
