#!/usr/bin/env node

/**
 * Builds the Gutenberg source in `gutenberg/` for core.
 *
 * Upstream core downloads this build instead, which replaces the whole
 * `gutenberg/` directory. Here that directory is the source.
 *
 * The build is skipped when `gutenberg/` has not changed since the last one.
 * Pass `--force` to always build.
 */

const { execFileSync, spawnSync } = require( 'child_process' );
const crypto = require( 'crypto' );
const fs = require( 'fs' );
const path = require( 'path' );

const rootDir = path.resolve( __dirname, '../..' );
const gutenbergDir = path.join( rootDir, 'gutenberg' );
const sourceStamp = path.join( gutenbergDir, 'build/.slopfork-source' );
const installStamp = path.join( gutenbergDir, 'node_modules/.slopfork-lockfile' );

const sha = ( ...parts ) => {
	const hash = crypto.createHash( 'sha256' );
	parts.forEach( ( part ) => hash.update( part ) );
	return hash.digest( 'hex' );
};
const read = ( file ) => ( fs.existsSync( file ) ? fs.readFileSync( file, 'utf8' ) : null );
const git = ( ...args ) =>
	execFileSync( 'git', args, { cwd: rootDir, maxBuffer: 1024 ** 3, stdio: [ 'ignore', 'pipe', 'inherit' ] } );

// Identifies the committed, modified and new files in `gutenberg/`.
function getSourceHash() {
	const newFiles = git( 'ls-files', '-z', '--others', '--exclude-standard', '--', 'gutenberg' )
		.toString()
		.split( '\0' )
		.filter( Boolean );
	return sha(
		git( 'rev-parse', 'HEAD:gutenberg' ),
		git( 'diff', '--binary', 'HEAD', '--', 'gutenberg' ),
		...newFiles.flatMap( ( file ) => [ file, fs.readFileSync( path.join( rootDir, file ) ) ] )
	);
}

function npm( args, env = {} ) {
	const { status } = spawnSync( 'npm', args, {
		cwd: gutenbergDir,
		stdio: 'inherit',
		env: { ...process.env, ...env },
	} );
	if ( status !== 0 ) {
		process.exit( status ?? 1 );
	}
}

const lockfileHash = sha( fs.readFileSync( path.join( gutenbergDir, 'package-lock.json' ) ) );
if ( read( installStamp ) !== lockfileHash ) {
	npm( [ 'ci', '--no-audit', '--no-fund' ] );
	fs.writeFileSync( installStamp, lockfileHash );
}

const sourceHash = getSourceHash();
if ( read( sourceStamp ) === sourceHash && ! process.argv.includes( '--force' ) ) {
	console.log( 'Gutenberg build is up to date.' );
} else {
	npm( [ 'run', 'build' ], { IS_GUTENBERG_PLUGIN: 'false', IS_WORDPRESS_CORE: 'true' } );
	fs.writeFileSync( sourceStamp, sourceHash );
}
