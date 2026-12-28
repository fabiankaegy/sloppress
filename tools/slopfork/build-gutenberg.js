#!/usr/bin/env node

/**
 * Builds the Gutenberg source in `gutenberg/` for core.
 *
 * Upstream core downloads this build instead, which replaces the whole
 * `gutenberg/` directory. Here that directory is the source.
 *
 * The build is skipped when `gutenberg/` has not changed since the last one.
 * Results are also kept outside of the checkout, by a hash of everything that
 * goes into them. So all checkouts on a computer share them, and CI does, too.
 *
 * Pass `--force` to always build, and `--print-key` to only see the hash. With
 * `--force`, it also compares with the result that it has for the same hash. CI
 * does that every day, because something that the hash misses would stay hidden.
 */

const { execFileSync, spawn, spawnSync } = require( 'child_process' );
const crypto = require( 'crypto' );
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );

const rootDir = path.resolve( __dirname, '../..' );
const gutenbergDir = path.join( rootDir, 'gutenberg' );
const buildStamp = path.join( gutenbergDir, 'build/.slopfork-build' );
const store = path.join( process.env.XDG_CACHE_HOME || path.join( os.homedir(), '.cache' ), 'slopfork/gutenberg' );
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

// Identifies everything that the build depends on. The lock file is in `gutenberg/`, and this file sets variables for
// the build. TypeScript also finds packages of core in the folder above, and npm lists there what is installed.
const getKey = () =>
	sha(
		getSourceHash(),
		fs.readFileSync( __filename ),
		read( path.join( rootDir, 'node_modules/.package-lock.json' ) ) ?? '',
		JSON.stringify( [
			process.version,
			process.platform,
			process.arch,
			...[ 'NODE_ENV', 'BROWSERSLIST', 'BROWSERSLIST_ENV' ].map( ( name ) => process.env[ name ] ?? null ),
		] )
	);

// Everything that the build writes, relative to `gutenberg/`.
const getOutputs = ( folder ) =>
	[
		'build',
		...fs.globSync( 'packages/*/{build,build-module,build-style,build-types,build-wp,*.tsbuildinfo,src/worker-code.ts}', { cwd: folder } ),
	].filter( ( output ) => fs.existsSync( path.join( folder, output ) ) );

// Without using more space, where the file system can do that.
function copyOutputs( from, to ) {
	const outputs = getOutputs( from );
	outputs.forEach( ( output ) => fs.mkdirSync( path.dirname( path.join( to, output ) ), { recursive: true } ) );
	if ( process.platform === 'darwin' ) {
		// Clones a whole folder at once, which takes 1 second for all of them. Node.js can only clone single files, and
		// there are more than 30,000.
		const script = `
import ctypes, sys
libc = ctypes.CDLL(None)
for path in sys.stdin.read().split("\\0"):
    if libc.clonefile((sys.argv[1] + "/" + path).encode(), (sys.argv[2] + "/" + path).encode(), 0):
        sys.exit(1)
`;
		if ( spawnSync( 'python3', [ '-I', '-c', script, from, to ], { input: outputs.join( '\0' ) } ).status === 0 ) {
			return;
		}
	}
	for ( const output of outputs ) {
		fs.cpSync( path.join( from, output ), path.join( to, output ), {
			recursive: true,
			verbatimSymlinks: true,
			mode: fs.constants.COPYFILE_FICLONE,
		} );
	}
}

// The number and the size of all files in the outputs, to notice an entry that is not complete.
function measure( folder ) {
	const files = getOutputs( folder )
		.flatMap( ( output ) => {
			const file = path.join( folder, output );
			return fs.statSync( file ).isDirectory()
				? fs.readdirSync( file, { recursive: true, withFileTypes: true } ).map( ( entry ) => path.join( entry.parentPath, entry.name ) )
				: [ file ];
		} )
		.map( ( file ) => fs.lstatSync( file ) )
		.filter( ( stat ) => stat.isFile() );
	return `${ files.length } files, ${ files.reduce( ( total, { size } ) => total + size, 0 ) } bytes`;
}

function restore( key ) {
	const entry = path.join( store, key );
	try {
		if ( read( path.join( entry, 'size' ) ) !== measure( entry ) ) {
			return false;
		}
		// Deleting the old result takes longer than copying the new one, so nobody waits for it.
		const old = path.join( gutenbergDir, `.cache/old-build-${ process.pid }` );
		getOutputs( gutenbergDir ).forEach( ( output ) => {
			fs.mkdirSync( path.dirname( path.join( old, output ) ), { recursive: true } );
			fs.renameSync( path.join( gutenbergDir, output ), path.join( old, output ) );
		} );
		spawn( 'rm', [ '-rf', old ], { detached: true, stdio: 'ignore' } ).unref();
		copyOutputs( entry, gutenbergDir );
		fs.utimesSync( entry, new Date(), new Date() );
		return true;
	} catch {
		// It is missing, or another process deletes it right now.
		return false;
	}
}

// Another process can read and write at the same time, so an entry appears all at once.
function save( key ) {
	const entry = path.join( store, key );
	const temporary = `${ entry }.${ process.pid }`;
	try {
		fs.mkdirSync( temporary, { recursive: true } );
		copyOutputs( gutenbergDir, temporary );
		fs.writeFileSync( path.join( temporary, 'size' ), measure( temporary ) );
		if ( isForced && fs.existsSync( entry ) ) {
			const { stdout } = spawnSync( 'diff', [ '--recursive', '--brief', entry, temporary ], { maxBuffer: 1024 ** 3 } );
			if ( stdout.length > 0 ) {
				console.error( `The same files gave another result than before:\n${ stdout }` );
				process.exitCode = 1;
			}
		}
		fs.rmSync( entry, { recursive: true, force: true } );
		fs.renameSync( temporary, entry );

		const age = ( name ) => Date.now() - fs.statSync( path.join( store, name ) ).mtimeMs;
		const [ unfinished, entries ] = [ true, false ].map( ( isTemporary ) =>
			fs.readdirSync( store ).filter( ( name ) => name.includes( '.' ) === isTemporary )
		);
		[
			...entries.sort( ( a, b ) => age( a ) - age( b ) ).slice( 10 ),
			...unfinished.filter( ( name ) => age( name ) > 24 * 60 * 60 * 1000 ),
		].forEach( ( name ) => fs.rmSync( path.join( store, name ), { recursive: true, force: true } ) );
	} catch ( error ) {
		fs.rmSync( temporary, { recursive: true, force: true } );
		console.warn( `The build works, but was not kept for later: ${ error.message }` );
	}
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

const key = getKey();
if ( process.argv.includes( '--print-key' ) ) {
	console.log( key );
	process.exit();
}

const isForced = process.argv.includes( '--force' );
const isUpToDate = ! isForced && ( read( buildStamp ) === key || restore( key ) );
if ( isUpToDate ) {
	console.log( 'Gutenberg build is up to date.' );
	// Nothing else in the jobs that build needs the dependencies.
	if ( process.env.CI ) {
		process.exit();
	}
}

const lockfileHash = sha( fs.readFileSync( path.join( gutenbergDir, 'package-lock.json' ) ) );
if ( read( installStamp ) !== lockfileHash ) {
	npm( [ 'ci', '--no-audit', '--no-fund' ] );
	fs.writeFileSync( installStamp, lockfileHash );
}

if ( ! isUpToDate ) {
	// The build reads some of what the last one wrote, such as `worker-code.ts`, and would give another result with it.
	getOutputs( gutenbergDir ).forEach( ( output ) => fs.rmSync( path.join( gutenbergDir, output ), { recursive: true } ) );
	// Only packages for others need the type files. A pull request has a job that checks the types, and does not keep
	// its build.
	const isPullRequest = process.env.GITHUB_EVENT_NAME === 'pull_request';
	npm( [ 'run', 'build' ], { IS_GUTENBERG_PLUGIN: 'false', IS_WORDPRESS_CORE: 'true', GUTENBERG_SKIP_TYPES: String( isPullRequest ) } );
	// Not when someone changed a file in the meantime, because the result can have both.
	if ( getKey() === key ) {
		fs.writeFileSync( buildStamp, key );
		if ( ! isPullRequest ) {
			save( key );
		}
	}
}
