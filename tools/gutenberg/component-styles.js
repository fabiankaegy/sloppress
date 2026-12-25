'use strict';

const fs = require( 'fs' );
const path = require( 'path' );

/** The hash and the CSS in the calls that `@wordpress/build` makes for each CSS module. */
const COMPONENT_STYLE =
	/\bregisterStyle(?:\$\d+)?\(\s*("[^"]*"),\s*("(?:[^"\\]|\\.)*")\s*\)/g;

/**
 * Maps a stylesheet `wp-includes/css/dist/<target>/modules.css` to the built
 * Gutenberg script bundles whose CSS modules belong in it.
 *
 * A screen with the one of `admin-app` always has the one of `components` too,
 * so hashes already in `components` are omitted from `admin-app` to avoid
 * shipping duplicate CSS rules.
 */
const STYLE_BUNDLES = {
	components: [ 'components' ],
	'admin-app': [
		'admin-app',
		'admin-app-ui',
		'admin-app-more',
		'admin-app-post-form',
	],
};

/**
 * Extracts unique CSS module `(hash, css)` pairs from a built script bundle.
 *
 * @param {string} gutenbergBuildDir Path to `gutenberg/build`.
 * @param {string} packageName       Directory name under `gutenberg/build/scripts/`.
 * @return {Map<string, string>} Map of style hash to CSS string.
 */
function readScriptStyles( gutenbergBuildDir, packageName ) {
	const scriptFile = path.join(
		gutenbergBuildDir,
		'scripts',
		packageName,
		'index.js'
	);
	const styles = new Map();
	if ( ! fs.existsSync( scriptFile ) ) {
		return styles;
	}
	const code = fs.readFileSync( scriptFile, 'utf8' );
	for ( const match of code.matchAll( COMPONENT_STYLE ) ) {
		const hash = JSON.parse( match[ 1 ] );
		if ( ! styles.has( hash ) ) {
			styles.set(
				hash,
				JSON.parse( match[ 2 ] ).replace( /@charset "UTF-8";/g, '' )
			);
		}
	}
	return styles;
}

/**
 * Returns the deduplicated style hashes and concatenated CSS for a target stylesheet.
 *
 * @param {string} gutenbergBuildDir Path to `gutenberg/build`.
 * @param {string} target            Stylesheet package name (`components` or `admin-app`).
 * @return {{ hashes: string[], css: string }} Extracted hashes and CSS.
 */
function getExtractedPackageStyles( gutenbergBuildDir, target ) {
	const bundles = STYLE_BUNDLES[ target ];
	if ( ! bundles ) {
		return { hashes: [], css: '' };
	}

	const excluded =
		target === 'admin-app'
			? readScriptStyles( gutenbergBuildDir, 'components' )
			: new Map();
	const styles = new Map();

	for ( const bundle of bundles ) {
		for ( const [ hash, css ] of readScriptStyles(
			gutenbergBuildDir,
			bundle
		) ) {
			if ( ! excluded.has( hash ) && ! styles.has( hash ) ) {
				styles.set( hash, css );
			}
		}
	}

	return {
		hashes: [ ...styles.keys() ],
		css: [ ...styles.values() ].join( '\n' ),
	};
}

module.exports = {
	STYLE_BUNDLES,
	getExtractedPackageStyles,
};
