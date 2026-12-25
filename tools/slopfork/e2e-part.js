#!/usr/bin/env node

/**
 * Prints the files of one part of core's end-to-end tests, so that parts can run at the same time and take about as
 * long: `e2e-part.js 1/18`
 *
 * Playwright can do that too, but only counts the tests, and some take ten times as long as others. The length of a
 * file says more. Only the slowest files take much longer than that, so their time is in this list. A time that is not
 * right anymore only makes one part longer than another.
 */

const fs = require( 'fs' );
const path = require( 'path' );

// Seconds in CI.
const SLOW = {
	'pattern-library.test.js': 268,
	'admin-app-layout-shift.test.js': 147,
	'editor-canvas.test.js': 132,
	'admin-app-changes.test.js': 107,
	'pattern-options-slots.test.js': 97,
	'media-new-client-side-upload.test.js': 85,
	'admin-app-screens.test.js': 80,
};
const SECONDS_PER_LINE = 0.10;

const [ part, total ] = ( process.argv[ 2 ] ?? '' ).split( '/' ).map( Number );
if ( ! ( part >= 1 && part <= total ) ) {
	throw new Error( 'Which part? For example: e2e-part.js 1/18' );
}

const folder = path.resolve( __dirname, '../../tests/e2e/specs' );
const files = fs
	.readdirSync( folder, { recursive: true } )
	.map( ( file ) => file.split( path.sep ).join( '/' ) )
	.filter( ( file ) => file.endsWith( '.test.js' ) )
	.map( ( file ) => ( {
		file,
		time: SLOW[ file ] ?? fs.readFileSync( path.join( folder, file ), 'utf8' ).split( '\n' ).length * SECONDS_PER_LINE,
	} ) )
	.sort( ( a, b ) => b.time - a.time || ( a.file < b.file ? -1 : 1 ) );

// Each file goes into the part that has the least so far, from the slowest to the fastest.
const parts = Array.from( { length: total }, () => ( { time: 0, files: [] } ) );
for ( const { file, time } of files ) {
	const shortest = parts.reduce( ( a, b ) => ( b.time < a.time ? b : a ) );
	shortest.time += time;
	shortest.files.push( `specs/${ file }` );
}
console.log( parts[ part - 1 ].files.join( '\n' ) );
