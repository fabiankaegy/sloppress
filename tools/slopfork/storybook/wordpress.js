/**
 * Finds the files of WordPress, or loads them. Nothing is installed or changed there.
 *
 * The first one of these counts:
 *
 * 1. `WP_CORE_DIR`, or `wordpress` in `storybook` in the `package.json`: a folder, a ZIP file or its URL, or a version.
 * 2. The one that this tool is a part of.
 * 3. One in the project, or around it.
 * 4. The release in `RELEASE`, from WordPress.org.
 */

const { execFileSync } = require( 'child_process' );
const { createHash } = require( 'crypto' );
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );

const RELEASE = '7.2';
const cacheDir = path.join( process.env.XDG_CACHE_HOME ?? path.join( os.homedir(), '.cache' ), 'wordpress-storybook' );

const isWordPress = ( directory ) => fs.existsSync( path.join( directory, 'wp-includes/version.php' ) );
/** Repositories and ZIP files have it in a folder. */
const findIn = ( directory ) => [ '', 'wordpress', 'src', 'wp', 'web/wp', 'public', 'public_html' ].map( ( folder ) => path.join( directory, folder ) ).find( isWordPress );

/** Loads and unpacks a ZIP file once. */
async function getZip( address, name ) {
	const target = path.join( cacheDir, name );
	if ( ! fs.existsSync( target ) ) {
		const next = `${ target }.${ process.pid }`;
		fs.mkdirSync( next, { recursive: true } );
		let file = address;
		if ( /^https?:/.test( address ) ) {
			console.error( `Loading ${ address }. This happens only once, and can take a minute.` );
			const response = await fetch( address );
			if ( ! response.ok ) {
				throw new Error( `${ address } answers with ${ response.status }.` );
			}
			file = `${ next }.zip`;
			fs.writeFileSync( file, Buffer.from( await response.arrayBuffer() ) );
		}
		// Windows has no `unzip`, but its `tar` can do this.
		execFileSync( ...( process.platform === 'win32' ? [ 'tar', [ '-xf', file, '-C', next ] ] : [ 'unzip', [ '-q', file, '-d', next ] ] ) );
		if ( file !== address ) {
			fs.rmSync( file );
		}
		fs.renameSync( next, target );
	}
	return target;
}

async function findWordPress( { root, settings } ) {
	const setting = process.env.WP_CORE_DIR ?? settings.wordpress;
	if ( setting && ! /^\d+(\.\d+)+$/.test( setting ) ) {
		const isUrl = /^https?:/.test( setting );
		const file = isUrl ? setting : path.resolve( root, setting );
		const directory = /\.zip$/.test( file ) ? await getZip( file, `wordpress-${ createHash( 'sha256' ).update( isUrl ? file : `${ file }${ fs.statSync( file ).mtimeMs }` ).digest( 'hex' ).slice( 0, 12 ) }` ) : file;
		return findIn( directory ) ?? fail( `There is no WordPress in ${ setting }.` );
	}
	if ( ! setting ) {
		const own = path.resolve( __dirname, '../../../src' );
		const around = [];
		for ( let directory = root; directory !== path.dirname( directory ); directory = path.dirname( directory ) ) {
			around.push( directory );
		}
		const found = isWordPress( own ) ? own : around.map( findIn ).find( Boolean );
		if ( found ) {
			return found;
		}
	}
	const version = setting ?? RELEASE;
	return findIn( await getZip( `https://wordpress.org/wordpress-${ version }.zip`, `wordpress-${ version }` ) );
}

function fail( message ) {
	throw new Error( message );
}

/** Returns a value from `wp-includes/version.php`, such as `required_php_version`. */
const getVersion = ( core, name = 'wp_version' ) => fs.readFileSync( path.join( core, 'wp-includes/version.php' ), 'utf8' ).match( new RegExp( `^\\$${ name } = '([^']+)'`, 'm' ) )?.[ 1 ];

module.exports = { cacheDir, findWordPress, getVersion, getZip };
