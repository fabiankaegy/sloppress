/** Finds what a project consists of: its themes and plugins, wherever they are, and what `package.json` says about it. */

const { execFileSync } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );

const IGNORED = /(^|\/)(node_modules|vendor|build|dist|wp-admin|wp-includes|uploads|storybook-static|tests?)(\/|$)/;

const IS_IGNORED = /[\\/](node_modules|vendor|\.git)[\\/]/;

/** Lists the files of a folder. It does not even look into those that are ignored, because they can be very large. */
const listFiles = ( directory ) =>
	fs
		.readdirSync( directory, { withFileTypes: true } )
		.map( ( entry ) => [ entry, path.join( directory, entry.name ) ] )
		.filter( ( [ , file ] ) => ! IS_IGNORED.test( file + path.sep ) )
		.flatMap( ( [ entry, file ] ) => ( entry.isDirectory() ? listFiles( file ) : [ file ] ) );

const readJson = ( file ) => ( fs.existsSync( file ) ? JSON.parse( fs.readFileSync( file, 'utf8' ) ) : {} );

/** Returns a value from the comment at the start of a `style.css` or of the main file of a plugin. */
function getHeader( file, name ) {
	if ( ! fs.existsSync( file ) ) {
		return undefined;
	}
	return fs.readFileSync( file, 'utf8' ).slice( 0, 8192 ).match( new RegExp( `^(?:[ \\t]*<\\?php)?[ \\t/*#@]*${ name }:(.*)$`, 'mi' ) )?.[ 1 ].replace( /\s*(?:\*\/|\?>).*/, '' ).trim();
}

/** Returns the theme or plugin in a directory, or null. */
function readSource( directory ) {
	const slug = path.basename( directory );
	const title = getHeader( path.join( directory, 'style.css' ), 'Theme Name' );
	if ( title ) {
		return { type: 'theme', root: directory, slug, title, template: getHeader( path.join( directory, 'style.css' ), 'Template' ) };
	}
	for ( const file of fs.readdirSync( directory ).filter( ( name ) => name.endsWith( '.php' ) ).sort() ) {
		const plugin = getHeader( path.join( directory, file ), 'Plugin Name' );
		if ( plugin ) {
			return { type: 'plugin', root: directory, slug, title: plugin, file };
		}
	}
	return null;
}

/** Lists the directories of a project that have a file with a header. What Git ignores is from someone else. */
function findDirectories( root ) {
	let files;
	try {
		files = execFileSync( 'git', [ 'ls-files', '-z', '--cached', '--others', '--exclude-standard', '--', '*style.css', '*.php' ], { cwd: root, maxBuffer: 1024 ** 3, stdio: [ 'ignore', 'pipe', 'ignore' ] } ).toString().split( '\0' );
	} catch {
		files = listFiles( root ).map( ( file ) => path.relative( root, file ) );
	}
	const directories = new Set( files.filter( ( file ) => /style\.css$|\.php$/.test( file ) && ! IGNORED.test( file ) ).map( ( file ) => path.dirname( file ) ) );
	return [ ...directories ].filter( ( directory ) => directory.split( path.sep ).length <= 5 ).sort( ( a, b ) => a.length - b.length ).map( ( directory ) => path.join( root, directory ) );
}

/**
 * Finds the themes and plugins of a project. The directory can also be one of them.
 *
 * `storybook` in the `package.json` can have:
 *
 * - `sources`: their folders, if not all of them should have stories.
 * - `needs`: folders of other themes and plugins that have to be active, such as a parent theme.
 * - `theme`: the folder name of the theme to use, if there are several.
 * - `start`: the command that builds the project and watches it, such as `npm start`. Storybook runs it, too.
 * - `wordpress`: see `wordpress.js`.
 */
function findProject( directory ) {
	const root = fs.realpathSync( directory );
	const { name, storybook: settings = {} } = readJson( path.join( root, 'package.json' ) );
	const read = ( folders ) =>
		folders.map( ( folder ) => {
			const found = readSource( fs.realpathSync( path.resolve( root, folder ) ) );
			if ( ! found ) {
				throw new Error( `${ folder } is not a theme or a plugin.` );
			}
			return found;
		} );

	let sources = [];
	if ( settings.sources ) {
		sources = read( settings.sources );
	} else {
		for ( const candidate of findDirectories( root ) ) {
			const source = ! sources.some( ( known ) => candidate === known.root || candidate.startsWith( known.root + path.sep ) ) && readSource( candidate );
			if ( source ) {
				sources.push( source );
			}
		}
	}
	if ( ! sources.length ) {
		throw new Error( `There is no theme and no plugin in ${ root }: no style.css with a "Theme Name", and no PHP file with a "Plugin Name".` );
	}
	const needs = read( settings.needs ?? [] );
	const themes = sources.filter( ( { type } ) => type === 'theme' );
	// A child theme needs its parent, and not the other way around.
	const theme = settings.theme ?? themes.find( ( { template } ) => template )?.slug ?? themes[ 0 ]?.slug ?? needs.find( ( { type } ) => type === 'theme' )?.slug;
	return { root, name: name ?? path.basename( root ), title: sources.length === 1 ? sources[ 0 ].title : name ?? path.basename( root ), sources, needs, theme, settings };
}

module.exports = { findProject, listFiles, IS_IGNORED };
