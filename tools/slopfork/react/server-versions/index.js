/**
 * Modules of libraries that have a version of their own for PHP.
 *
 * A menu or a tooltip prepares everything for the moment when it opens, which takes most of the time that a
 * list with one in each row needs. On the server they are closed, so these versions leave that out. When one
 * could be open, they use the original.
 *
 * A file here stands in the place of the original: its imports are relative to it, and it can import it. What it
 * renders has to be the same, with the same calls of `useId()`, because React continues with the HTML in the
 * browser. The test `versions` in `tests/react` compares both.
 */

const fs = require( 'fs' );
const path = require( 'path' );

const VERSIONS = {
	'@base-ui/react/menu/portal/MenuPortal.mjs': 'menu-portal.jsx',
	'@base-ui/react/menu/root/MenuRoot.mjs': 'menu-root.jsx',
	'@base-ui/react/menu/trigger/MenuTrigger.mjs': 'menu-trigger.jsx',
	'@base-ui/react/tooltip/portal/TooltipPortal.mjs': 'tooltip-portal.jsx',
	'@base-ui/react/tooltip/root/TooltipRoot.mjs': 'tooltip-root.jsx',
	'@base-ui/react/tooltip/trigger/TooltipTrigger.mjs': 'tooltip-trigger.jsx',
	'/packages/components/build-module/tooltip/index.mjs': 'components-tooltip.jsx',
};
const files = Object.keys( VERSIONS );
const names = new Set( files.map( ( file ) => path.basename( file ) ) );
const QUERY = '?server-version';
/** Other copies of these libraries can be different inside. */
const gutenberg = path.join( __dirname, '../../../../gutenberg' ) + path.sep;

/** A plugin for Rolldown. */
exports.serverVersions = {
	name: 'server-versions',
	resolveId: {
		// Rolldown only calls the plugin for these.
		filter: { id: new RegExp( `(^|/)(${ [ ...names ].map( ( name ) => name.replace( '.', '\\.' ) ).join( '|' ) })$` ) },
		async handler( source, importer, options ) {
			const resolved = await this.resolve( source, importer, { ...options, skipSelf: true } );
			if ( ! resolved?.id.startsWith( gutenberg ) || importer === resolved.id + QUERY ) {
				return resolved;
			}
			const id = resolved.id.split( path.sep ).join( '/' );
			return files.some( ( file ) => id.endsWith( file ) ) ? { ...resolved, id: resolved.id + QUERY } : resolved;
		},
	},
	load: {
		filter: { id: /\?server-version$/ },
		handler( id ) {
			const original = id.slice( 0, -QUERY.length ).split( path.sep ).join( '/' );
			const version = VERSIONS[ files.find( ( file ) => original.endsWith( file ) ) ];
			return { code: fs.readFileSync( path.join( __dirname, version ), 'utf8' ), moduleType: 'jsx' };
		},
	},
};
