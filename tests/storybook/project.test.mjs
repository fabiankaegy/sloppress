/** A project as most are: a theme and a plugin with blocks of their own, in one repository, without React on the server. */

import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { cpSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { removeProject, startStorybook } from './start.mjs';

const cli = fileURLToPath( new URL( '../../tools/slopfork/storybook/cli.js', import.meta.url ) );
let project, storybook;

const write = ( file, content ) => {
	mkdirSync( path.dirname( path.join( project, file ) ), { recursive: true } );
	writeFileSync( path.join( project, file ), content );
};

before( async () => {
	// The tests change it, and it is not a part of this repository then.
	project = realpathSync( mkdtempSync( path.join( tmpdir(), 'storybook-project-' ) ) );
	cpSync( fileURLToPath( new URL( './project', import.meta.url ) ), project, { recursive: true } );
	// The name of a translation is not allowed for the PHP files of this repository.
	write( 'theme/languages/de_DE.l10n.php', "<?php\nreturn array( 'messages' => array( 'Visit us' => 'Besuchen Sie uns' ) );\n" );
	storybook = await startStorybook( project );
} );

after( async () => {
	await storybook?.stop();
	removeProject( project );
} );

/** Waits until Storybook has a story with this title and name. */
async function waitForStory( title, name = 'Default' ) {
	for ( let attempt = 0; attempt < 60; attempt++ ) {
		const entry = ( await storybook.getEntries() ).find( ( candidate ) => candidate.title === title && candidate.name === name );
		if ( entry ) {
			return entry;
		}
		await new Promise( ( resolve ) => setTimeout( resolve, 100 ) );
	}
	return assert.fail( `There is no story "${ title }: ${ name }". There is: ${ ( await storybook.getEntries() ).map( ( entry ) => `${ entry.title }: ${ entry.name }` ).join( ', ' ) }` );
}

test( 'blocks, patterns, parts, styles and other components have stories, in the group of their theme or plugin', async () => {
	const names = {};
	for ( const { title, name } of await storybook.getEntries() ) {
		( names[ title ] ??= [] ).push( name );
	}
	assert.deepEqual( names, {
		'Bay/Block styles': [ 'Quote: Plaque' ],
		'Bay/Patterns/Visit': [ 'Default' ],
		'Bay/Patterns/Twin (bay/twin-one)': [ 'Default' ],
		'Bay/Patterns/Twin (bay/twin-two)': [ 'Default' ],
		'Bay/Template parts/Footer': [ 'Default' ],
		'Bay/Templates/Index': [ 'Default' ],
		'Bay/Templates/Pages': [ 'Default' ],
		'Bay Blocks/Components/Rendered': [ 'Default', 'Is loud', 'Variation: Many' ],
		'Bay Blocks/Components/Route': [ 'Default', 'Too much', 'Empty' ],
		'Bay Blocks/Components/Route/Stop': [ 'Default', 'Too much', 'Empty' ],
		'Bay Blocks/Components/Saved': [ 'Default', 'Too much', 'Empty', 'Written' ],
		'Bay Blocks/Components/Label': [ 'Default' ],
		// These have no `*.stories` file, and no block.
		'Bay Blocks/Components/Buoy': [ 'Default', 'Color: green' ],
		'Bay Blocks/Components/Chooser': [ 'Default' ],
		'Bay Blocks/Components/Crane': [ 'Default' ],
		'Bay Blocks/Components/Lamp': [ 'Default', 'Color: green' ],
		'Bay Blocks/Components/Title (shared/panel/title)': [ 'Default' ],
		'Bay Blocks/Components/Title (shared/sheet/title)': [ 'Default' ],
		'Bay Blocks/Components/Tag': [ 'Default', 'Tone: loud', 'Size: 2', 'Is new' ],
		// This one has, so there is nothing else.
		'Bay Blocks/Components/Stamp': [ 'Written' ],
	} );
} );

for ( const [ id, text ] of Object.entries( {
	'bay-blocks-components-rendered--variation-many': 'Boats: 5',
	// PHP cannot know what its `save` function returns.
	'bay-blocks-components-saved--default': 'A short text that says what this is about',
	'bay-patterns-visit--default': 'Boats: 2',
	'bay-template-parts-footer--default': 'Harbor Street 1',
	// A list of posts, and not the page that other stories are in.
	'bay-templates-index--default': 'Notes from the first week',
	// What only works in this block is in it.
	'bay-blocks-components-route--default': 'Made to last',
} ) ) {
	test( `${ id } looks the same on the site and in the editor`, async () => {
		const { page, site, expectDifferences } = await storybook.open( id );
		await site.getByText( text ).waitFor();
		await expectDifferences( [] );
		await page.close();
	} );
}

test( 'a block that needs a parent is shown in it', async () => {
	const { page, site, expectDifferences } = await storybook.open( 'bay-blocks-components-route-stop--default' );
	await site.locator( 'section.wp-block-bay-route > .wp-block-bay-stop' ).getByText( 'Made to last' ).waitFor();
	await expectDifferences( [] );
	await page.close();
} );

test( 'inputs start with the default, which is not in the markup', async () => {
	const page = await storybook.openPage( 'bay-blocks-components-rendered--default' );
	await page.frameLocator( 'iframe[title="Site"][data-ready]' ).getByText( 'Boats: 1' ).waitFor();
	assert.equal( await page.evaluate( async () => ( await window.__STORYBOOK_PREVIEW__.loadStory( { storyId: 'bay-blocks-components-rendered--default' } ) ).initialArgs.count ), 1 );
	await page.close();
	const { stdout } = spawnSync( process.execPath, [ cli, 'list', 'rendered' ], { cwd: project, encoding: 'utf8' } );
	assert.match( stdout, /Default:\n\n```html\n<!-- wp:bay\/rendered \/-->/ );
} );

test( 'someone can write a story for a block without a React component', async () => {
	const page = await storybook.openPage( 'bay-blocks-components-saved--written' );
	await page.frameLocator( 'iframe[title="Site"][data-ready]' ).getByText( 'From the story' ).waitFor();
	await page.close();
} );

test( 'a component that is not a block has the colors of the theme', async () => {
	const page = await storybook.openPage( 'bay-blocks-components-label--default' );
	const label = page.getByText( 'New' );
	await label.waitFor();
	await page.waitForFunction( ( element ) => getComputedStyle( element ).color === 'rgb(29, 92, 107)', await label.elementHandle() );
	await page.close();
} );

test( 'a component without a block has stories from its TypeScript props', async () => {
	const page = await storybook.openPage( 'bay-blocks-components-tag--tone-loud' );
	await page.getByRole( 'button', { name: 'Children is loud in City with Names' } ).waitFor();
	await page.close();
	const unknown = await storybook.openPage( 'bay-blocks-components-chooser--default' );
	await unknown.getByRole( 'alert' ).filter( { hasText: 'Chooser needs the prop "renderItem", of the type ( name: string ) => JSX.Element.' } ).waitFor();
	await unknown.close();
	// Without reading its type, nobody knows that it needs the height.
	const wrapped = await storybook.openPage( 'bay-blocks-components-crane--default' );
	await wrapped.getByRole( 'alert' ).filter( { hasText: "The props of Crane cannot be read, because of their type: Extended< { height: number }, 'div' >." } ).waitFor();
	await wrapped.close();
	const lamp = await storybook.openPage( 'bay-blocks-components-lamp--default' );
	await lamp.getByText( 'The lamp is red' ).waitFor();
	const panel = await storybook.openPage( 'bay-blocks-components-title-shared-panel-title--default' );
	await panel.getByText( 'Text of the panel: Children' ).waitFor();
	await panel.close();
	// What another component imports is not installed, and only that one says so.
	const buoy = await storybook.openPage( 'bay-blocks-components-buoy--default' );
	await buoy.getByText( 'The package @wordpress/element is not installed.' ).first().waitFor();
	assert.equal( await lamp.locator( 'vite-error-overlay' ).count(), 0 );
	await buoy.close();
	await lamp.close();
} );

test( 'a change to the props of a component changes its stories', async () => {
	const file = 'plugin/shared/tag.tsx';
	const code = readFileSync( path.join( project, file ), 'utf8' );
	const page = await storybook.openPage( 'bay-blocks-components-tag--default' );
	await page.getByRole( 'button', { name: 'Children is calm' } ).waitFor();
	write( file, code.replace( "'calm' | 'loud'", "'quiet' | 'loud'" ) );
	await waitForStory( 'Bay Blocks/Components/Tag', 'Tone: loud' );
	await page.getByRole( 'button', { name: 'Children is quiet' } ).waitFor();
	write( 'plugin/shared/flag.tsx', 'export const Flag = ( { country }: { country: string } ) => <em>{ country }</em>;' );
	const { id } = await waitForStory( 'Bay Blocks/Components/Flag' );
	await page.close();
	const flag = await storybook.openPage( id );
	await flag.getByText( 'Country' ).waitFor();
	await flag.close();
} );

test( 'what someone changed can be a story of its own', async () => {
	const page = await storybook.openStorybook( 'bay-blocks-components-rendered--default' );
	const save = async ( name ) => {
		await page.getByRole( 'button', { name: 'Save as story' } ).click();
		await page.getByLabel( 'Name of the new story' ).fill( name );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
	};
	await page.locator( '#control-count' ).fill( '7' );
	const site = page.frameLocator( '#storybook-preview-iframe' ).frameLocator( 'iframe[title="Site"][data-ready]' );
	await site.getByText( 'Boats: 7' ).waitFor();
	await save( 'Seven boats' );
	await page.waitForURL( /bay-blocks-components-rendered--seven-boats/ );
	await site.getByText( 'Boats: 7' ).waitFor();
	const file = path.join( project, 'plugin/blocks/rendered/rendered.stories.jsx' );
	assert.equal(
		readFileSync( file, 'utf8' ),
		`import component from './block.json';

export default { component };

export const SevenBoats = {
	name: 'Seven boats',
	args: { count: 7 },
};
`
	);
	// The next one goes into the same file, and none replaces another.
	await save( 'Seven Boats' );
	await page.getByRole( 'alert' ).filter( { hasText: 'There is a story "Seven Boats" already.' } ).waitFor();
	await page.close();
} );

test( 'a change shows up after one that changes nothing on the site', async () => {
	const page = await storybook.openStorybook( 'bay-blocks-components-rendered--default' );
	const site = page.frameLocator( '#storybook-preview-iframe' ).frameLocator( 'iframe[title="Site"][data-ready]' );
	await site.locator( 'body' ).waitFor();
	await page.getByRole( 'button', { name: /Where to show the component/ } ).click();
	await page.getByRole( 'option', { name: 'Site and editor' } ).click();
	await page.frameLocator( '#storybook-preview-iframe' ).getByRole( 'heading', { name: /^Editor/ } ).waitFor();
	await page.locator( '#control-count' ).fill( '7' );
	await site.getByText( 'Boats: 7' ).waitFor();
	await page.close();
} );

test( 'the toolbar chooses dark mode and the language', async () => {
	const getBackground = ( frame ) => frame.locator( 'body' ).evaluate( ( body ) => getComputedStyle( body ).backgroundColor );
	const { page, site, editor } = await storybook.open( 'bay-patterns-visit--default', ';scheme:dark;locale:de_DE' );
	await site.getByText( 'Besuchen Sie uns' ).waitFor();
	assert.equal( await getBackground( site ), 'rgb(1, 2, 3)' );
	assert.equal( await getBackground( editor ), 'rgb(1, 2, 3)' );
	await page.close();
	const light = await storybook.open( 'bay-patterns-visit--default', ';scheme:light' );
	await light.site.getByText( 'Visit us' ).waitFor();
	assert.notEqual( await getBackground( light.site ), 'rgb(1, 2, 3)' );
	await light.page.close();
} );

test( 'a block can start with an empty file, and shows up without a restart', async () => {
	write( 'plugin/blocks/ferry/block.json', '' );
	const empty = await waitForStory( 'Bay Blocks/Components/Ferry' );
	const page = await storybook.openPage( empty.id );
	await page.getByRole( 'alert' ).filter( { hasText: 'plugin/blocks/ferry/block.json is empty. A block needs at least a name and a title' } ).waitFor();
	const { stderr } = spawnSync( process.execPath, [ cli, 'list' ], { cwd: project, encoding: 'utf8' } );
	assert.match( stderr, /Not in the list:\n\nBay Blocks\/Ferry: plugin\/blocks\/ferry\/block\.json is empty/ );
	write( 'plugin/blocks/ferry/render.php', '<p>Next ferry: <?php echo esc_html( $attributes["time"] ); ?></p>' );
	write( 'plugin/blocks/ferry/block.json', JSON.stringify( { apiVersion: 3, name: 'bay/ferry', title: 'Ferry', attributes: { time: { type: 'string', default: '10:30' }, isLate: { type: 'boolean' } }, render: 'file:./render.php' } ) );
	await waitForStory( 'Bay Blocks/Components/Ferry', 'Is late' );
	await page.frameLocator( 'iframe[title="Site"][data-ready]' ).getByText( 'Next ferry: 10:30' ).waitFor();
	await page.close();
} );

test( 'the comparison waits for a block that shows that it loads', async () => {
	const script = readFileSync( path.join( project, 'plugin/editor.js' ), 'utf8' );
	write( 'plugin/editor.js', `${ script }
wp.blocks.registerBlockType( 'bay/tide', {
	edit: function Tide() {
		const [ isLoading, setIsLoading ] = wp.element.useState( true );
		wp.element.useEffect( () => void setTimeout( () => setIsLoading( false ), 1500 ), [] );
		return wp.element.createElement( 'p', wp.blockEditor.useBlockProps(), isLoading ? wp.element.createElement( wp.components.Spinner ) : 'High tide' );
	},
} );
` );
	write( 'plugin/blocks/tide/render.php', '<p <?php echo get_block_wrapper_attributes(); ?>>High tide</p>' );
	write( 'plugin/blocks/tide/block.json', JSON.stringify( { apiVersion: 3, name: 'bay/tide', title: 'Tide', editorScript: 'bay-blocks', render: 'file:./render.php' } ) );
	const { id } = await waitForStory( 'Bay Blocks/Components/Tide' );
	const { page } = await storybook.open( id );
	// The first result has to be right already, because `wp-storybook test` can read it.
	assert.equal( await page.locator( '[data-differences]' ).getAttribute( 'data-differences' ), '[]' );
	await page.close();
} );

test( 'a pattern can start with an empty file, too', async () => {
	write( 'theme/patterns/news.php', '' );
	const { id } = await waitForStory( 'Bay/Patterns/News' );
	const page = await storybook.openPage( id );
	await page.getByRole( 'alert' ).filter( { hasText: '* Slug: theme/news' } ).waitFor();
	write( 'theme/patterns/news.php', '<?php\n/**\n * Title: News\n * Slug: bay/news\n */\n?>\n<!-- wp:paragraph -->\n<p>Something new</p>\n<!-- /wp:paragraph -->' );
	await page.frameLocator( 'iframe[title="Site"][data-ready]' ).getByText( 'Something new' ).waitFor();
	await page.close();
} );

test( 'a mistake in PHP is in the story, with its place', async () => {
	const file = 'plugin/blocks/rendered/render.php';
	const page = await storybook.openPage( 'bay-blocks-components-rendered--default' );
	const site = page.frameLocator( 'iframe[title="Site"][data-ready]' );
	await site.getByText( 'Boats: 1' ).waitFor();
	write( file, '<p>One</p>\n<?php get_boats(); ?>\n' );
	const alert = page.getByRole( 'alert' );
	await alert.filter( { hasText: 'Call to undefined function get_boats()' } ).waitFor();
	assert.match( await alert.innerText(), /plugin\/blocks\/rendered\/render\.php:2\n\n {5}1 \| <p>One<\/p>\n> {4}2 \| <\?php get_boats\(\); \?>/ );
	write( file, '<p>Fixed</p>' );
	await site.getByText( 'Fixed' ).waitFor();
	assert.equal( await alert.count(), 0 );
	await page.close();
} );

test( 'a mistake that stops WordPress is in each story, and goes away', async () => {
	const file = 'theme/functions.php';
	const page = await storybook.openPage( 'bay-patterns-visit--default' );
	await page.frameLocator( 'iframe[title="Site"][data-ready]' ).getByText( 'Visit us' ).waitFor();
	write( file, "<?php\nadd_action( 'init', static fn () =>  );\n" );
	await page.getByRole( 'alert' ).filter( { hasText: 'theme/functions.php:2' } ).waitFor();
	write( file, '<?php\n' );
	await page.getByRole( 'alert' ).waitFor( { state: 'detached' } );
	await page.frameLocator( 'iframe[title="Site"][data-ready]' ).getByText( 'Visit us' ).waitFor();
	await page.close();
} );

test( 'the list of stories is always complete while files change', async () => {
	for ( let index = 0; index < 5; index++ ) {
		const file = `plugin/blocks/new-${ index }/block.json`;
		for ( const content of [ '', JSON.stringify( { apiVersion: 3, name: `bay/new-${ index }`, title: `New ${ index }` } ) ] ) {
			write( file, content );
			for ( let attempt = 0; attempt < 12; attempt++ ) {
				assert.ok( ( await storybook.getEntries() ).some( ( { title } ) => title === 'Bay/Patterns/Visit' ) );
				await new Promise( ( resolve ) => setTimeout( resolve, 15 ) );
			}
		}
	}
} );
