#!/usr/bin/env node

/**
 * Storybook for the components of a theme or a plugin.
 *
 *     node tools/slopfork/storybook/cli.js [dev] [--port 6006]
 *
 * Run it in the folder of the project. There is nothing to configure.
 */

const { spawn } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );

const modules = path.resolve( __dirname, '../../../gutenberg/storybook/node_modules' );
if ( ! fs.existsSync( modules ) ) {
	console.error( 'Install and build WordPress first: npm ci && npm run build:dev' );
	process.exit( 1 );
}
// Storybook is a dependency of Gutenberg's workspace, so that there is only one version of it.
const link = path.join( __dirname, 'node_modules' );
if ( ! fs.existsSync( link ) ) {
	fs.symlinkSync( path.relative( __dirname, modules ), link );
}
const [ command = 'dev', ...args ] = process.argv.slice( 2 ).length && ! process.argv[ 2 ].startsWith( '-' ) ? process.argv.slice( 2 ) : [ 'dev', ...process.argv.slice( 2 ) ];
const { bin } = require( 'storybook/package.json' );
const file = path.join( path.dirname( require.resolve( 'storybook/package.json' ) ), typeof bin === 'string' ? bin : bin.storybook ?? Object.values( bin )[ 0 ] );
const defaults = command === 'dev' && ! args.some( ( arg ) => /^(-p|--port)/.test( arg ) ) ? [ '-p', '6006' ] : [];
const child = spawn( process.execPath, [ file, command, '-c', path.join( __dirname, 'config' ), '--disable-telemetry', ...defaults, ...args ], { stdio: 'inherit', cwd: __dirname, env: { ...process.env, WP_STORYBOOK_PROJECT: process.env.WP_STORYBOOK_PROJECT ?? process.cwd() } } );
[ 'SIGINT', 'SIGTERM' ].forEach( ( signal ) => process.on( signal, () => child.kill( signal ) ) );
child.on( 'exit', ( code ) => process.exit( code ?? 0 ) );
