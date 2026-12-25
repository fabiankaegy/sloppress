#!/usr/bin/env node

/**
 * Lets PHPUnit run only a part of core's tests, so that several jobs can share them.
 *
 * `phpunit-shard.js 1/2` writes a `phpunit.xml`, which PHPUnit prefers over
 * `phpunit.xml.dist`. It is the same, but only lists every second file.
 *
 * Some tests extend a class in the file of another test, which can be in another
 * part. So PHP can load these files when it needs them.
 */

const fs = require( 'fs' );
const path = require( 'path' );

const root = path.resolve( __dirname, '../..' );
const [ shard, total ] = ( process.argv[ 2 ] ?? '' ).split( '/' ).map( Number );
if ( ! ( shard >= 1 && shard <= total ) ) {
	throw new Error( 'Which part? For example: phpunit-shard.js 1/2' );
}

const config = fs.readFileSync( path.join( root, 'phpunit.xml.dist' ), 'utf8' );
const [ suite, folder ] = config.match( /<directory suffix="\.php">(tests\/phpunit\/tests)<\/directory>/ ) ?? [];
// It has to run after all others, so only the last part has it.
const [ lastSuite ] = config.match( /<testsuite name="restapi-autosave">[^]*?<\/testsuite>/ ) ?? [];
if ( ! suite || ! lastSuite ) {
	throw new Error( 'The test suites in phpunit.xml.dist changed. Change this script, too.' );
}
const excluded = [ ...config.matchAll( /<exclude>(tests\/.*?)<\/exclude>/g ) ].map( ( [ , file ] ) => file );

const allFiles = fs
	.readdirSync( path.join( root, folder ), { recursive: true } )
	.map( ( file ) => `${ folder }/${ file.split( path.sep ).join( '/' ) }` )
	.filter( ( file ) => file.endsWith( '.php' ) && ! excluded.includes( file ) )
	.sort();
const files = allFiles.filter( ( file, index ) => index % total === shard - 1 );

const classes = allFiles.flatMap( ( file ) =>
	[ ...fs.readFileSync( path.join( root, file ), 'utf8' ).matchAll( /^(?:abstract |final )?(?:class|trait|interface) (\w+)/gm ) ].map(
		( [ , name ] ) => `\t'${ name }' => '${ file }',\n`
	)
);
const bootstrap = '.cache/phpunit-bootstrap.php';
fs.mkdirSync( path.join( root, '.cache' ), { recursive: true } );
fs.writeFileSync(
	path.join( root, bootstrap ),
	`<?php
require dirname( __DIR__ ) . '/tests/phpunit/includes/bootstrap.php';

const TEST_CLASS_FILES = array(
${ classes.join( '' ) });
spl_autoload_register(
	static function ( $name ) {
		if ( isset( TEST_CLASS_FILES[ $name ] ) ) {
			require_once dirname( __DIR__ ) . '/' . TEST_CLASS_FILES[ $name ];
		}
	}
);
`
);

fs.writeFileSync(
	path.join( root, 'phpunit.xml' ),
	config
		.replace( 'bootstrap="tests/phpunit/includes/bootstrap.php"', `bootstrap="${ bootstrap }"` )
		.replace( suite, files.map( ( file ) => `<file>${ file }</file>` ).join( '\n\t\t\t' ) )
		.replace( lastSuite, shard === total ? lastSuite : '' )
);
console.log( `${ files.length } files in part ${ shard } of ${ total }.` );
