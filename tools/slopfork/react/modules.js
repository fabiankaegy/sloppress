/**
 * Where the tools of the build and the packages of WordPress are.
 *
 * In the repository of WordPress, they are the ones of Gutenberg, so that there is only one version. In any other
 * project, this directory is the package `@sloppress/react`, and they come from npm.
 */

const { createRequire } = require( 'module' );
const fs = require( 'fs' );
const path = require( 'path' );

const gutenberg = path.resolve( __dirname, '../../../gutenberg' );
const isInRepository = fs.existsSync( path.join( gutenberg, 'packages/wp-build/package.json' ) );
const requireTool = isInRepository ? createRequire( path.join( gutenberg, 'packages/wp-build/package.json' ) ) : require;

const readJson = ( file ) => JSON.parse( fs.readFileSync( file, 'utf8' ) );

/** Returns the folder of a package that is installed next to this file, or in one of the folders around it. */
const findInstalled = ( name ) => require.resolve.paths( name ).map( ( directory ) => path.join( directory, name ) ).find( ( directory ) => fs.existsSync( path.join( directory, 'package.json' ) ) );

/**
 * Returns the folder of a package of WordPress, such as `@wordpress/icons`, or null.
 *
 * @param {string} name
 */
function findPackage( name ) {
	const directory = isInRepository ? path.join( gutenberg, 'packages', name.slice( 11 ) ) : findInstalled( name );
	return directory && fs.existsSync( path.join( directory, 'package.json' ) ) ? directory : null;
}

/** The packages that WordPress has as scripts. Outside of the repository, not all of them are installed. */
const SCRIPTS = path.join( __dirname, 'scripts.json' );
let scripts;

/** Whether WordPress has a package as a script, such as `wp-components`. */
function isScript( name ) {
	if ( isInRepository ) {
		const directory = findPackage( name );
		return Boolean( directory && readJson( path.join( directory, 'package.json' ) ).wpScript );
	}
	scripts ??= new Set( readJson( SCRIPTS ) );
	return scripts.has( name );
}

/** Lists these packages. `npm pack` saves them in the package. */
const listScripts = () => fs.readdirSync( path.join( gutenberg, 'packages' ) ).map( ( name ) => `@wordpress/${ name }` ).filter( isScript ).sort();

const expected = isInRepository ? {} : readJson( path.join( __dirname, 'package.json' ) ).dependencies;
const known = new Map();

/** Whether a file is from the same version of a library as in the repository. Others can be different inside. */
function isSameVersion( file ) {
	if ( isInRepository ) {
		return file.startsWith( gutenberg + path.sep );
	}
	const [ directory, name ] = file.split( path.sep ).join( '/' ).match( /^.*\/node_modules\/((?:@[^/]+\/)?[^/]+)/ ) ?? [];
	if ( ! directory ) {
		return false;
	}
	if ( ! known.has( directory ) ) {
		known.set( directory, readJson( path.join( directory, 'package.json' ) ).version === expected[ name ] );
	}
	return known.get( directory );
}

/** Where packages of WordPress are found that a project has not installed. */
const resolveFrom = isInRepository ? path.join( gutenberg, 'packages/block-library/package.json' ) : __filename;

/** Loads Rolldown, which is not a CommonJS module. */
const loadRolldown = () => {
	const directory = path.dirname( requireTool.resolve( 'rolldown/package.json' ) );
	return Promise.all( [ 'index.mjs', 'utils-index.mjs' ].map( ( file ) => import( path.join( directory, 'dist', file ) ) ) );
};

module.exports = { findPackage, isInRepository, isSameVersion, isScript, listScripts, loadRolldown, requireTool, resolveFrom };

if ( require.main === module ) {
	fs.writeFileSync( SCRIPTS, JSON.stringify( listScripts() ) + '\n' );
}
