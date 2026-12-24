/**
 * Modules of libraries that have a version of their own for PHP.
 *
 * Components prepare what happens after an event, and a menu or a tooltip everything for the moment when it opens.
 * That takes most of the time that a list needs, and none of it happens on the server. So these versions leave it
 * out. When one could be open, or has more to do than usual, they use the original.
 *
 * A file here stands in the place of the original: its imports are relative to it, and it can import it. What it
 * renders has to be the same, with the same calls of `useId()`, because React continues with the HTML in the
 * browser. The test `versions` in `tests/react` compares both.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { isSameVersion } = require( '../modules' );

const VERSIONS = {
	'@base-ui/react/checkbox/indicator/CheckboxIndicator.mjs': 'checkbox-indicator.jsx',
	'@base-ui/react/checkbox/root/CheckboxRoot.mjs': 'checkbox-root.jsx',
	'@base-ui/react/internals/use-button/useButton.mjs': 'use-button.jsx',
	'@base-ui/react/internals/useRenderElement.mjs': 'use-render-element.jsx',
	'@base-ui/react/menu/portal/MenuPortal.mjs': 'menu-portal.jsx',
	'@base-ui/react/menu/root/MenuRoot.mjs': 'menu-root.jsx',
	'@base-ui/react/menu/trigger/MenuTrigger.mjs': 'menu-trigger.jsx',
	'@base-ui/react/merge-props/mergeProps.mjs': 'merge-props.jsx',
	'@base-ui/react/tooltip/portal/TooltipPortal.mjs': 'tooltip-portal.jsx',
	'@base-ui/react/tooltip/root/TooltipRoot.mjs': 'tooltip-root.jsx',
	'@base-ui/react/tooltip/trigger/TooltipTrigger.mjs': 'tooltip-trigger.jsx',
	'/clsx/dist/clsx.mjs': 'clsx.jsx',
	'@wordpress/components/build-module/button/index.mjs': 'components-button.jsx',
	'@wordpress/components/build-module/composite/item.mjs': 'components-composite-item.jsx',
	'@wordpress/components/build-module/tooltip/index.mjs': 'components-tooltip.jsx',
};
const files = Object.keys( VERSIONS );
const names = new Set(
	files.flatMap( ( file ) => {
		const base = path.basename( file );
		const stem = path.basename( file, path.extname( file ) );
		return stem === 'index' ? [ base, path.basename( path.dirname( file ) ) ] : [ base, stem ];
	} )
);
const used = new Set();
const QUERY = '?server-version';

/** In the repository, the packages of WordPress are not in a folder with their scope. */
const toName = ( file ) => file.split( path.sep ).join( '/' ).replace( '/gutenberg/packages/', '/@wordpress/' );

exports.serverVersionFiles = files;
exports.usedServerVersions = used;

/** A plugin for Rolldown. */
exports.serverVersions = {
	name: 'server-versions',
	resolveId: {
		// Rolldown only calls the plugin for these.
		filter: { id: new RegExp( `(^|/)(${ [ ...names ].map( ( name ) => name.replace( '.', '\\.' ) ).join( '|' ) })$` ) },
		async handler( source, importer, options ) {
			const resolved = await this.resolve( source, importer, { ...options, skipSelf: true } );
			if ( ! resolved || ! isSameVersion( resolved.id ) || importer === resolved.id + QUERY ) {
				return resolved;
			}
			const id = toName( resolved.id );
			return files.some( ( file ) => id.endsWith( file ) ) ? { ...resolved, id: resolved.id + QUERY } : resolved;
		},
	},
	load: {
		filter: { id: /\?server-version$/ },
		handler( id ) {
			const original = toName( id.slice( 0, -QUERY.length ) );
			const file = files.find( ( entry ) => original.endsWith( entry ) );
			used.add( file );
			const version = VERSIONS[ file ];
			return { code: fs.readFileSync( path.join( __dirname, version ), 'utf8' ), moduleType: 'jsx' };
		},
	},
};
