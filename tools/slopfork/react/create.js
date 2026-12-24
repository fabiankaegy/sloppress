#!/usr/bin/env node

/**
 * Creates a block that people can edit, and a plugin for it if there is none.
 *
 *     npm run create:react-block -- my-plugin/card
 *     npm run create:react-block -- my-plugin/card --dir ~/Sites/example/wp-content/plugins/my-plugin
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { build, report } = require( './build' );
const { isInRepository } = require( './modules' );

const rootDir = path.resolve( __dirname, '../../..' );

/** Resolves symbolic links, also for a directory that does not exist yet. */
const toRealPath = ( directory ) => ( fs.existsSync( directory ) ? fs.realpathSync( directory ) : path.join( toRealPath( path.dirname( directory ) ), path.basename( directory ) ) );

const toTitle = ( slug ) => slug.replaceAll( '-', ' ' ).replace( /^./, ( letter ) => letter.toUpperCase() );
const toJson = ( value ) => JSON.stringify( value, null, '\t' ) + '\n';

function getBlock( plugin, slug ) {
	const name = toTitle( slug ).replace( /\s(.)/g, ( _, letter ) => letter.toUpperCase() );
	return {
		'block.json': `{
	"$schema": "https://schemas.wp.org/trunk/block.json",
	"apiVersion": 3,
	"name": "${ plugin }/${ slug }",
	"title": "${ toTitle( slug ) }",
	"category": "design",
	"icon": "core/block-default",
	"textdomain": "${ plugin }",
	"attributes": {
		"title": { "type": "string" },
		"level": { "type": "integer", "enum": [ 2, 3, 4 ], "default": 2, "control": "headingLevel" }
	},
	"supports": {
		"align": [ "wide", "full" ],
		"color": { "background": true, "text": true },
		"spacing": { "padding": true }
	},
	"component": "file:./view.tsx"
}
`,
		'view.tsx': `import { __ } from '@wordpress/i18n';
import { RichText, type BlockProps } from '@wordpress/block-primitives';
import './style.css';

export default function ${ name }( { attributes, blockProps, children }: BlockProps< '${ plugin }/${ slug }' > ) {
	return (
		<section { ...blockProps }>
			<RichText attribute="title" tagName={ \`h\${ attributes.level }\` } placeholder={ __( 'Title', '${ plugin }' ) } />
			{ children }
		</section>
	);
}
`,
		'style.css': `.wp-block-${ plugin }-${ slug } {
	padding: 1.5rem;
	border: 1px solid;
}
`,
	};
}

function getPlugin( plugin, directory ) {
	const tools = path.relative( directory, __dirname ).split( path.sep ).join( '/' );
	const command = isInRepository ? `node ${ tools }/build.js blocks --out build --name ${ plugin }/blocks` : `wp-react build --name ${ plugin }/blocks`;
	const storybook = isInRepository ? `node ${ path.posix.join( tools, '../storybook/cli.js' ) }` : 'wp-storybook';
	return {
		[ `${ plugin }.php` ]: `<?php
/**
 * Plugin Name: ${ toTitle( plugin ) }
 * Requires PHP: 8.4
 */

add_action( 'init', fn () => wp_register_react_app( __DIR__ . '/build' ) );
`,
		'package.json': toJson( { name: plugin, private: true, scripts: { start: `${ command } --watch`, build: command, storybook, 'storybook:test': `${ storybook } test`, 'storybook:list': `${ storybook } list` } } ),
		'tsconfig.json': toJson( { extends: `${ isInRepository ? tools : '@sloppress/react' }/tsconfig.json`, files: [ `${ tools }/types/wordpress.d.ts`, 'build/types.d.ts' ], include: [ 'blocks' ] } ),
		'.gitignore': 'build\nnode_modules\n',
		'AGENTS.md': `# ${ toTitle( plugin ) }

Use a component that exists before you write another one:

- \`npm run storybook:list\` lists all of them in one line each.
- \`npm run storybook:list -- card\` says everything about those with "card" in their title: their props, and the block markup to insert.
- \`npm run storybook:test\` tests all of them. Run it after each change.
`,
	};
}

/** In another project, the plugin is in the current folder, unless this is the plugin. */
const findPlugin = ( plugin ) => ( fs.existsSync( `${ plugin }.php` ) ? process.cwd() : path.resolve( plugin ) );

async function create( name, dir ) {
	const [ , plugin, slug ] = name?.match( /^([a-z][a-z0-9-]*)\/([a-z][a-z0-9-]*)$/ ) ?? [];
	if ( ! plugin ) {
		throw new Error( `Usage: ${ isInRepository ? 'npm run create:react-block --' : 'wp-react create' } <plugin>/<block> [--dir <directory of the plugin>]\nNames have lowercase letters, numbers and dashes, such as my-plugin/card.` );
	}
	// npm changes the current directory to that of the package.
	const directory = toRealPath( dir ? path.resolve( process.env.INIT_CWD ?? '', dir ) : isInRepository ? path.join( rootDir, 'src/wp-content/plugins', plugin ) : findPlugin( plugin ) );
	const block = path.join( directory, 'blocks', slug );
	const relative = ( file ) => {
		const result = path.relative( fs.realpathSync( process.env.INIT_CWD ?? '.' ), file );
		return result.startsWith( '../..' ) ? file : result;
	};
	if ( fs.existsSync( block ) ) {
		throw new Error( `There is already something at ${ relative( block ) }.` );
	}
	const isNew = ! fs.existsSync( path.join( directory, `${ plugin }.php` ) );
	if ( isNew && fs.existsSync( directory ) && fs.readdirSync( directory ).length ) {
		throw new Error( `${ relative( directory ) } is not empty, and has no ${ plugin }.php.` );
	}
	fs.mkdirSync( block, { recursive: true } );
	const files = [ ...( isNew ? Object.entries( getPlugin( plugin, directory ) ) : [] ), ...Object.entries( getBlock( plugin, slug ) ).map( ( [ file, content ] ) => [ `blocks/${ slug }/${ file }`, content ] ) ];
	for ( const [ file, content ] of files ) {
		fs.writeFileSync( path.join( directory, file ), content );
		console.log( `Created ${ relative( path.join( directory, file ) ) }` );
	}
	const result = await build( { entry: path.join( directory, 'blocks' ), out: path.join( directory, 'build' ), name: `${ plugin }/blocks` } );
	console.log( `\nBuilt it. On the site, visitors load:\n${ report( result ) }\n` );
	console.log( `${ isNew ? `Activate the plugin "${ toTitle( plugin ) }", and add the block "${ toTitle( slug ) }" to a post. ` : '' }To see changes right away:\n\n  cd ${ relative( directory ) || '.' }\n  npm start` );
}

module.exports = { create };

if ( require.main === module ) {
	const { positionals, values } = require( 'util' ).parseArgs( { allowPositionals: true, options: { dir: { type: 'string' } } } );
	create( positionals[ 0 ], values.dir ).catch( ( error ) => {
		console.error( error.message );
		process.exit( 1 );
	} );
}
