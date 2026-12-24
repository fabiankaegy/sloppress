/** Tests what people get from the build when they work on a block: errors, types, sizes, and a new plugin. */

import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import { createRequire } from 'node:module';
import os from 'node:os';
import path from 'node:path';
import { after, before, describe, test } from 'node:test';

const rootDir = path.resolve( import.meta.dirname, '../..' );
const { build, report } = createRequire( import.meta.url )( '../../tools/slopfork/react/build.js' );

let directory;
before( () => ( directory = fs.realpathSync( fs.mkdtempSync( path.join( os.tmpdir(), 'react-build-' ) ) ) ) );
after( () => fs.rmSync( directory, { recursive: true } ) );

const metadata = { apiVersion: 3, name: 'goats/card', title: 'Card', attributes: { title: { type: 'string' }, photo: { type: 'object' }, level: { type: 'integer', enum: [ 2, 3 ], default: 2 } }, component: 'file:./view.jsx' };
const view = ( content, before = '', element = 'section' ) => `${ before }import { Image, Link, Repeat, RichText } from '@wordpress/block-primitives';\nexport default ( { attributes, blockProps } ) => <${ element } { ...blockProps }>\n${ content }\n</${ element }>;\n`;

/** Builds an app with these files, which are blocks if they have a `block.json`. */
async function run( files, options ) {
	const entry = fs.mkdtempSync( path.join( directory, 'app-' ) );
	for ( const [ file, content ] of Object.entries( files ) ) {
		fs.mkdirSync( path.dirname( path.join( entry, file ) ), { recursive: true } );
		fs.writeFileSync( path.join( entry, file ), typeof content === 'string' ? content : JSON.stringify( content ) );
	}
	const out = `${ entry }-build`;
	const result = await build( { entry, out, name: 'goats/blocks', ...options } );
	return { ...result, out, read: ( file ) => fs.readFileSync( path.join( out, file ), 'utf8' ) };
}

const card = ( content, changes, ...rest ) => run( { 'card/block.json': { ...metadata, ...changes }, 'card/view.jsx': view( content, ...rest ) } );

describe( 'errors say what is wrong, where, and what to do', () => {
	const cases = {
		'an attribute that does not exist': [ () => card( '<RichText attribute="titel" />' ), /card\/view\.jsx:3: The block goats\/card has no attribute "titel"\. Did you mean "title"\? There is: title, photo, level\./ ],
		'an attribute with another type': [ () => card( '<Image attribute="title" />' ), /view\.jsx:3: <Image> needs an attribute with `"type": "object"`, but "title" of goats\/card is a "string"\./ ],
		'an image with handles, but without a width': [ () => card( '<Image attribute="photo" resizable />' ), /view\.jsx:3: `resizable` changes the width of the block, so goats\/card needs `"supports": \{ "dimensions": \{ "width": true \} \}`\./ ],
		'an unknown control': [ () => card( '', { attributes: { accent: { type: 'string', control: 'colour' } } } ), /card\/block\.json: The attribute "accent" has the unknown `control` "colour"\. Did you mean "color"\?/ ],
		'a control for another type': [ () => card( '', { attributes: { size: { type: 'string', control: 'range' } } } ), /The attribute "size" has the `control` "range", so its `type` has to be "integer" or "number"\./ ],
		'a file that does not exist': [ () => card( '', { component: 'file:./veiw.jsx' } ), /card\/block\.json: There is no file for `"component": "file:\.\/veiw\.jsx"`\./ ],
		'an unknown icon': [ () => card( '', { icon: 'core/galery' } ), /There is no icon "core\/galery"\. Did you mean "core\/gallery"\?/ ],
		'a name without a namespace': [ () => card( '', { name: 'Card' } ), /The `name` has to be like "my-plugin\/card".* it is "Card"\./ ],
		'JSON with a mistake': [ () => run( { 'card/block.json': '{ "name": "goats/card", }' } ), /card\/block\.json is not valid JSON: / ],
		'a directory without blocks': [ () => run( { 'card.jsx': '' } ), /There is no block\.json with a `component` or a `filter` in / ],
		'an event handler in a server component': [ () => card( '<button onClick={ () => {} }>Open</button>' ), /view\.jsx:3: `onClick` only works in the browser\. Add `'use client';` as the first line of the file\./ ],
		'state in a server component': [ () => card( '{ useState( 1 )[ 0 ] }', {}, "import { useState } from 'react';\n" ), /card\/view\.jsx uses `useState`, which only works in the browser\. Add `'use client';`/ ],
	};
	for ( const [ name, [ callback, expected ] ] of Object.entries( cases ) ) {
		test( name, () => assert.rejects( callback, { message: expected } ) );
	}
} );

test( 'code that only looks like a mistake is none', async () => {
	await card( '<Repeat attribute="items">{ () => <Item /> }</Repeat>', { attributes: { items: { type: 'array' } } }, "const Item = () => <Link attribute=\"link\" />;\n" );
	await card( '<button onClick={ () => {} }>{ useState( 1 )[ 0 ] }</button>', {}, "'use client';\nimport { useState } from 'react';\n" );
	// This is only a different component for a block of someone else.
	await card( '<RichText attribute="summary" />', { name: 'core/details', title: undefined, attributes: undefined } );
} );

test( 'types and roles come from the block.json and the primitives', async () => {
	const { read } = await card( '<RichText attribute="title" /><Image attribute="photo" /><Repeat attribute="items">{ () => <Link attribute="link"><RichText attribute="text" /></Link> }</Repeat>', {
		attributes: { ...metadata.attributes, items: { type: 'array', items: { type: 'object', properties: { size: { type: 'string', enum: [ 'S', 'L' ] } } } }, posts: { type: 'array', control: 'post' }, tags: { type: 'array', items: { type: 'string' } } },
	} );
	// People can edit these in patterns that only allow to change the content.
	const { attributes } = JSON.parse( read( 'types/goats/card/block.json' ) );
	// PHP checks what agents write with these.
	assert.equal( attributes.title.primitive, 'RichText' );
	assert.deepEqual( attributes.items.items.properties.text, { type: 'string', primitive: 'RichText', isInLink: true } );
	assert.deepEqual( Object.keys( attributes ).filter( ( name ) => attributes[ name ].role === 'content' ), [ 'title', 'photo', 'items' ] );
	const [ , type ] = read( 'types.d.ts' ).match( /"goats\/card": (.*);\n/ );
	assert.equal( type, '{ "title"?: string; "photo"?: ImageValue; "level": 2 | 3; "items"?: Array< { "size"?: "S" | "L"; "link"?: LinkValue; "text"?: string; } >; "posts"?: number[]; "tags"?: Array< string >; }' );
} );

test( 'the calendar of a form does not load with the page', async () => {
	const { manifest, out, read } = await run( {
		'card/block.json': metadata,
		'card/view.jsx': "'use client';\nimport { DataForm } from '@wordpress/dataviews';\nconst fields = [ { id: 'date', type: 'date' } ];\nexport default ( { attributes } ) => <DataForm data={ attributes } fields={ fields } form={ { fields: [ 'date' ] } } onChange={ () => {} } />;\n",
	} );
	// This is in the names of the classes of the library.
	const hasCalendar = ( file ) => read( `assets/${ file }` ).includes( 'rdp' );
	// What the browser gets for the block, without what the code asks for later.
	const loaded = new Set();
	const visit = ( file ) => {
		if ( ! loaded.has( file ) ) {
			loaded.add( file );
			for ( const [ , next ] of read( `assets/${ file }` ).matchAll( /(?:from|import)"\.\/([^"]+)"/g ) ) {
				visit( next );
			}
		}
	};
	const files = fs.readdirSync( path.join( out, 'assets' ) ).filter( ( file ) => file.endsWith( '.js' ) );
	files.filter( ( file ) => file.startsWith( 'c0_' ) ).forEach( visit );
	assert.ok( loaded.size, JSON.stringify( manifest ) );
	assert.ok( files.some( hasCalendar ) );
	assert.deepEqual( [ ...loaded ].filter( hasCalendar ), [] );
} );

test( 'the icon of a block is one of WordPress or a file', async () => {
	const icon = '<svg viewBox="0 0 24 24"><path d="M12 3l9 18H3z"/></svg>';
	const { manifest, read } = await run( { 'card/block.json': { ...metadata, icon: 'file:./goat.svg' }, 'card/goat.svg': icon, 'card/view.jsx': view( '' ), 'quote/block.json': { ...metadata, name: 'goats/quote', icon: 'core/quote' }, 'quote/view.jsx': view( '' ) } );
	const script = read( manifest.editor.script );
	assert.deepEqual( [ manifest.editor.replaces, manifest.editor.leaves ], [ [], [ 'goats/card', 'goats/quote' ] ] );
	assert.ok( script.includes( 'M12 3l9 18H3z' ) );
	assert.ok( ! script.includes( 'undefined.quote' ) );
	assert.ok( script.length < 60000, 'Only the icon that a block uses is in the script.' );
} );

test( 'only client components need JavaScript', async () => {
	const { manifest, sizes, ...result } = await run( {
		'card/block.json': metadata,
		'card/view.jsx': view( '<RichText attribute="title" />' ),
		'tabs/block.json': { ...metadata, name: 'goats/tabs' },
		'tabs/view.jsx': `import Button from './button';\n${ view( '<Button />' ) }`,
		'tabs/button.jsx': "'use client';\nimport { useState } from 'react';\nexport default () => <button>{ useState( 1 )[ 0 ] }</button>;",
	} );
	assert.equal( sizes[ 'goats/card' ], 0 );
	assert.ok( sizes[ 'goats/tabs' ] > 100 && sizes[ 'goats/tabs' ] < 1000, `${ sizes[ 'goats/tabs' ] } bytes` );
	assert.deepEqual( Object.keys( manifest.clients ), [ 'goats/blocks/tabs/button' ] );
	assert.match( report( { sizes } ), /goats\/card {2}no JavaScript\n {2}goats\/tabs {2}React and 0\.\d KB of JavaScript/ );
	assert.deepEqual( manifest.types, [ 'types/goats/card', 'types/goats/tabs' ] );
	assert.equal( JSON.parse( result.read( 'types/goats/card/block.json' ) ).title, 'Card' );
} );

test( 'an app has the styles of components in its file, and blocks do not', async () => {
	// What `@wordpress/build` makes of a CSS module.
	const style = ( id, css ) => `function registerStyle( hash, css ) {\n( globalThis.added ??= [] ).push( hash, css );\n}\nregisterStyle("${ id }", "${ css }");\n`;
	const files = {
		'button.jsx': "'use client';\nimport './text.jsx';\nimport './button.module.css.mjs';\nexport default () => <button className=\"a\">Send</button>;",
		'text.jsx': "import './z.module.css.mjs';\n",
		'z.module.css.mjs': style( 'first12345', '.z{margin-left:3px}' ),
		'button.module.css.mjs': style( 'abc1234567', '@charset \\"UTF-8\\";.a{margin-left:1px;content:\\"\\"}' ),
		'style.css': '.app{margin-left:2px}',
	};
	const entry = fs.mkdtempSync( path.join( directory, 'root-' ) );
	Object.entries( { ...files, 'app.jsx': "import './style.css';\nimport Button from './button';\nexport default () => <Button />;" } ).forEach( ( [ file, content ] ) => fs.writeFileSync( path.join( entry, file ), content ) );
	const { manifest } = await build( { entry: path.join( entry, 'app.jsx' ), out: `${ entry }-build`, name: 'goats/app' } );
	const read = ( file ) => fs.readFileSync( path.join( `${ entry }-build`, file ), 'utf8' );
	assert.deepEqual( manifest.hashes, [ 'first12345', 'abc1234567' ] );
	// A component comes after those that it uses, and the app comes last, so that it can change them. They care for right-to-left languages themselves.
	assert.equal( read( manifest.style ), '.z{margin-left:3px}.a{content:"";margin-left:1px}.app{margin-left:2px}' );
	assert.equal( read( manifest.style.replace( '.css', '-rtl.css' ) ), '.z{margin-left:3px}.a{content:"";margin-left:1px}.app{margin-right:2px}' );

	const blocks = await run( { ...files, 'card/block.json': metadata, 'card/view.jsx': view( '<Button />', "import Button from '../button';\n" ) } );
	assert.deepEqual( blocks.manifest.hashes, [] );
} );

test( 'a build with a cache has the same result as one without', async () => {
	const entry = path.join( directory, 'cached' );
	const write = ( file, content ) => {
		fs.mkdirSync( path.dirname( path.join( entry, file ) ), { recursive: true } );
		fs.writeFileSync( path.join( entry, file ), content );
	};
	const button = ( text, label = 'Add' ) => `'use client';\nimport { useState } from 'react';\nimport { __ } from '@wordpress/i18n';\nimport { add } from './actions';\nimport './button.css';\nexport default () => <button onClick={ add } aria-label={ __( '${ label }' ) }>{ useState( '${ text }' )[ 0 ] }</button>;`;
	write( 'card/block.json', JSON.stringify( metadata ) );
	write( 'card/view.jsx', `import Button from './button';\nimport './view.css';\n${ view( '<RichText attribute="title" /><Button />' ) }` );
	write( 'card/view.css', '.view { color: red; }' );
	write( 'card/button.jsx', button( 'One' ) );
	write( 'card/button.css', '.button { color: red; }' );
	write( 'card/actions.js', "'use server';\nexport async function add() { return 1; }" );

	const read = ( out ) => Object.fromEntries( fs.readdirSync( out, { recursive: true, withFileTypes: true } ).filter( ( file ) => file.isFile() ).map( ( { name, parentPath } ) => [ path.relative( out, path.join( parentPath, name ) ), fs.readFileSync( path.join( parentPath, name ), 'utf8' ) ] ) );
	const cache = new Map();
	const compare = async ( expected ) => {
		const [ cached, fresh ] = [ 'with-cache', 'without-cache' ].map( ( name ) => path.join( directory, name ) );
		const { files } = await build( { entry, out: cached, name: 'goats/blocks', cache } );
		const result = await build( { entry, out: fresh, name: 'goats/blocks' } );
		assert.deepEqual( read( cached ), read( fresh ) );
		assert.deepEqual( files.sort(), result.files.sort() );
		assert.ok( Object.values( read( cached ) ).some( ( content ) => content.includes( expected ) ), expected );
	};
	await compare( 'One' );
	await compare( 'One' );
	write( 'card/view.jsx', `import Button from './button';\nimport './view.css';\n${ view( '<p>Changed</p><Button />' ) }` );
	await compare( 'Changed' );
	write( 'card/view.css', '.view { color: tomato; }' );
	await compare( 'tomato' );
	write( 'card/button.jsx', button( 'Two', 'Add another' ) );
	await compare( 'Add another' );
	write( 'card/button.css', '.button { color: teal; }' );
	await compare( 'teal' );
	write( 'card/actions.js', "'use server';\nexport async function add() { return 'Done'; }" );
	await compare( 'Done' );
	write( 'card/view.jsx', view( '<p>No button</p>' ) );
	await compare( 'No button' );
} );

test( 'files for the browser use the language of the page if the code does not ask for one', async () => {
	const { addPageLanguage } = createRequire( import.meta.url )( '../../tools/slopfork/react/page-language.js' );
	const utils = await import( '../../gutenberg/packages/wp-build/node_modules/rolldown/dist/utils-index.mjs' );
	const cases = {
		'n.toLocaleString()': 'n.toLocaleString($pageLanguage())',
		'n?.toLocaleString( void 0, { a: 1 } )': 'n?.toLocaleString( $pageLanguage(), { a: 1 } )',
		'n.toLocaleString( locale )': 'n.toLocaleString( ((locale) ?? $pageLanguage()) )',
		'new Intl.NumberFormat': 'new Intl.NumberFormat($pageLanguage())',
		'Intl.DateTimeFormat().format( date )': 'Intl.DateTimeFormat($pageLanguage()).format( date )',
		'a.localeCompare( n.toLocaleString(), )': 'a.localeCompare( n.toLocaleString($pageLanguage()), $pageLanguage(), )',
		"a.localeCompare( b, undefined, { sensitivity: 'base' } )": "a.localeCompare( b, $pageLanguage(), { sensitivity: 'base' } )",
		"n.toLocaleString( 'de' )": "n.toLocaleString( 'de' )",
		'new Intl.Locale( tag )': 'new Intl.Locale( tag )',
		'n.toLocaleString( ...values )': 'n.toLocaleString( ...values )',
		'a.localeCompare()': 'a.localeCompare()',
	};
	for ( const [ code, expected ] of Object.entries( cases ) ) {
		assert.equal( addPageLanguage( utils, code ).split( '\n' )[ 0 ], expected );
	}

	// The function that finds the language, with what a page can have.
	const getLanguage = ( lang, data ) => {
		const dates = addPageLanguage( utils, 'new Intl.NumberFormat().resolvedOptions().locale' );
		return new Function( 'document', `return ${ dates }` )( { documentElement: { lang }, getElementById: () => data && { dataset: { language: data } } } );
	};
	assert.equal( getLanguage( 'de-CH' ), 'de-CH' );
	assert.equal( getLanguage( 'pt-PT-ao90' ), 'pt-PT', 'Some languages of WordPress are not valid.' );
	assert.equal( getLanguage( '' ), 'en-US' );
	assert.equal( getLanguage( 'de', 'en-US' ), 'en-US', 'PHP could not use the language.' );
} );

test( 'one command creates a plugin with a block, and another block for it', () => {
	const plugin = path.join( directory, 'my-goats' );
	const create = ( name ) => execFileSync( process.execPath, [ path.join( rootDir, 'tools/slopfork/react/create.js' ), name, '--dir', plugin ], { encoding: 'utf8', stdio: 'pipe' } );
	assert.match( create( 'my-goats/card' ), /my-goats\/card {2}no JavaScript[\s\S]*Activate the plugin "My goats"[\s\S]*npm start/ );
	assert.doesNotMatch( create( 'my-goats/big-card' ), /Activate/ );
	assert.throws( () => create( 'my-goats/card' ), /There is already something at .*card\./ );
	assert.throws( () => create( 'Card' ), /Names have lowercase letters/ );
	// The example has no mistakes in its types.
	execFileSync( process.execPath, [ path.join( rootDir, 'node_modules/typescript/bin/tsc' ), '--project', plugin ], { encoding: 'utf8' } );
	execFileSync( 'npm', [ 'run', 'build' ], { cwd: plugin } );
	assert.match( fs.readFileSync( path.join( plugin, 'build/index.php' ), 'utf8' ), /'types\/my-goats\/big-card', 'types\/my-goats\/card'/ );
} );

test( 'the package has the versions of this repository, because PHP and the browser have to make the same HTML', () => {
	const { dependencies } = JSON.parse( fs.readFileSync( `${ rootDir }/tools/slopfork/react/package.json`, 'utf8' ) );
	// The folders in there have the name and version of each installed package.
	const store = `${ rootDir }/gutenberg/node_modules/.store`;
	const installed = fs.readdirSync( store ).flatMap( ( name ) => ( name.startsWith( '@' ) ? fs.readdirSync( `${ store }/${ name }` ).map( ( item ) => `${ name }/${ item }` ) : [ name ] ) );
	for ( const [ name, version ] of Object.entries( dependencies ) ) {
		const isInstalled = name.startsWith( '@wordpress/' )
			? JSON.parse( fs.readFileSync( `${ rootDir }/gutenberg/packages/${ name.slice( 11 ) }/package.json`, 'utf8' ) ).version === version
			: installed.some( ( item ) => item.startsWith( `${ name }@${ version }-` ) || item === `${ name }@${ version }` ) || ( fs.existsSync( `${ rootDir }/node_modules/${ name }` ) && JSON.parse( fs.readFileSync( `${ rootDir }/node_modules/${ name }/package.json`, 'utf8' ) ).version === version );
		assert.ok( isInstalled, `${ name } is not ${ version } here. Change tools/slopfork/react/package.json.` );
	}
} );
