/** The command that tests all stories. */

import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { existsSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { after, test } from 'node:test';
import { fileURLToPath } from 'node:url';

const cli = fileURLToPath( new URL( '../../tools/slopfork/storybook/cli.js', import.meta.url ) );
const theme = fileURLToPath( new URL( './theme', import.meta.url ) );
const pictures = `${ theme }/tests/pictures`;

const run = ( ...args ) =>
	new Promise( ( resolve ) => {
		const child = spawn( process.execPath, [ cli, ...args ], { cwd: theme } );
		let output = '';
		child.stdout.on( 'data', ( part ) => ( output += part ) );
		child.stderr.on( 'data', ( part ) => ( output += part ) );
		child.on( 'exit', ( code ) => resolve( { code, output: output.replace( / \(\d+ s\)\n$/, '' ) } ) );
	} );

after( () => rmSync( `${ theme }/tests`, { recursive: true, force: true } ) );

test( 'it lists each cause once, with its stories', async () => {
	const { code, output } = await run( 'test' );
	assert.equal( output, `Different in the editor
  20px more to the right in the editor
    Made to last
    - Note: Moved in the editor

14 stories: 13 passed, 1 failed` );
	assert.equal( code, 1 );
} );

test( 'it tests only some stories, and compares pictures', async () => {
	const file = `${ theme }/blocks/note/style.css`;
	const css = readFileSync( file, 'utf8' );
	assert.deepEqual( await run( 'test', 'note size', '--pictures' ), { code: 0, output: '1 story: 1 passed' } );
	assert.ok( existsSync( `${ pictures }/components-note--size-large.png` ) );
	assert.equal( ( await run( 'test', 'note size', '--pictures' ) ).code, 0 );
	try {
		writeFileSync( file, `${ css }\n.wp-block-storybook-test-note h2 { color: blue; }\n` );
		const { code, output } = await run( 'test', 'note size', '--pictures' );
		assert.match( output, /Looks different than before\n\s+tests\/pictures\/components-note--size-large\.different\.png/ );
		assert.equal( code, 1 );
		assert.equal( ( await run( 'test', 'note size', '--pictures', '--update' ) ).code, 0 );
	} finally {
		writeFileSync( file, css );
	}
	assert.equal( ( await run( 'test', 'does not exist' ) ).code, 1 );
} );

test( 'it lists the components for agents', async () => {
	assert.deepEqual( await run( 'list' ), {
		code: 0,
		output: `- **Banner** (\`storybook-test/banner\`, patterns/banner.php) Props: color, content.Title, slot.Actions
- **Note** (\`storybook-test/note\`, blocks/note/block.json): A title, and any blocks. Props: title, image, size, isMoved, isNew, children
`,
	} );
	const { output } = await run( 'list', 'banner' );
	assert.match( output, /- `color`: "none" \| "dark", default "none" \(Background\)/ );
	assert.match( output, /- `slot\.Actions`: 0–2 blocks \(Actions\)\. Accepts core\/button/ );
	assert.match( output, /<!-- wp:block {"ref":"storybook-test\/banner","options":{"color":"dark"}} \/-->/ );
	const [ note ] = JSON.parse( ( await run( 'list', 'note', '--json' ) ).output );
	assert.deepEqual( note.stories.at( -1 ), { id: 'components-note--nested', name: 'Nested', isWritten: true } );
	// PHP does not know what a `save` function returns.
	assert.match( note.stories[ 0 ].markup, /Only the editor can write the HTML of this block/ );
} );
