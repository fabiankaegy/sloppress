/**
 * Controls that few people open, but that need a lot of code.
 *
 * The code of a list has all controls of a form, and those for a date have a calendar with
 * the libraries for it. An app loads them after the first click or key on the page. So they
 * are there when someone gets to a date, and people who only read never load them. PHP and
 * the browser both get this wrapper, so their HTML is the same.
 */

/** The files of the packages, and how high the control is, so that nothing moves when it comes late. */
const CONTROLS = {
	'/dataviews/build-module/components/dataform-controls/date.mjs': 320,
	'/dataviews/build-module/components/dataform-controls/datetime.mjs': 320,
};

const getControl = ( id ) => Object.keys( CONTROLS ).find( ( file ) => id.replaceAll( '\\', '/' ).endsWith( file ) );

const loadLater = {
	name: 'load-later',
	resolveId: {
		order: 'pre',
		async handler( source, importer, options ) {
			if ( ! /(^|\/)(date|datetime)\.mjs$/.test( source ) || importer?.endsWith( '?later' ) ) {
				return null;
			}
			const resolved = await this.resolve( source, importer, { ...options, skipSelf: true } );
			return resolved && getControl( resolved.id ) ? { id: `${ resolved.id }?later`, moduleSideEffects: true } : resolved;
		},
	},
	load( id ) {
		if ( ! id.endsWith( '?later' ) ) {
			return null;
		}
		const file = id.slice( 0, -6 );
		return {
			code: `import { useEffect, useState } from 'react';
import { jsx } from 'react/jsx-runtime';
let Control;
const load = () => import( ${ JSON.stringify( file ) } ).then( ( module ) => ( Control = module.default ) );
if ( typeof document !== 'undefined' ) {
	[ 'pointerdown', 'keydown' ].forEach( ( type ) => document.addEventListener( type, load, { once: true, capture: true } ) );
}
export default function LaterControl( props ) {
	const [ , setIsLoaded ] = useState( false );
	useEffect( () => {
		if ( ! Control ) {
			load().then( () => setIsLoaded( true ) );
		}
	}, [] );
	return Control ? jsx( Control, props ) : jsx( 'div', { style: { minHeight: ${ CONTROLS[ getControl( file ) ] } } } );
}`,
			moduleType: 'js',
		};
	},
};

module.exports = { loadLater };
