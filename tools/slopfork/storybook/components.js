/**
 * Makes up stories for React components that are not blocks, such as a shared button, from their TypeScript props.
 *
 * `react-docgen` reads the props. It is a part of Storybook, and only reads the code, so it needs no TypeScript.
 */

const { createRequire } = require( 'module' );
const fs = require( 'fs' );
const path = require( 'path' );
const { createErrorStories, toExport, toTitle } = require( './stories' );

let docgen;
const load = async () => {
	docgen ??= await import( createRequire( require.resolve( '@storybook/react-vite/package.json' ) ).resolve( 'react-docgen' ) );
};

const cache = new Map();

/** Returns what is known about the component of a file, `{ error }`, or null if there is none. */
function readComponent( file ) {
	const { mtimeMs } = fs.statSync( file );
	if ( cache.get( file )?.mtimeMs !== mtimeMs ) {
		let result = null;
		try {
			const { builtinResolvers, makeFsImporter, parse } = docgen;
			const found = parse( fs.readFileSync( file, 'utf8' ), { filename: file, babelOptions: { babelrc: false, configFile: false }, resolver: new builtinResolvers.FindExportedDefinitionsResolver(), importer: makeFsImporter() } ).filter( ( { displayName } ) => displayName );
			const base = path.basename( file, '.tsx' );
			const name = ( base === 'index' ? path.basename( path.dirname( file ) ) : base ).replace( /[^a-z0-9]/gi, '' ).toLowerCase();
			// A file can have several. The one with the name of the file is what others use.
			result = found.find( ( { displayName } ) => displayName.toLowerCase() === name ) ?? found[ 0 ] ?? null;
		} catch ( { code, message } ) {
			result = code === 'ERR_REACTDOCGEN_MISSING_DEFINITION' ? null : { error: message };
		}
		cache.set( file, { mtimeMs, result } );
	}
	return cache.get( file ).result;
}

const isNothing = ( { name } ) => /^(undefined|null|void)$/.test( name );

/** Returns the code of a value for a type, or null if nobody can make one up. */
function fill( { name, elements = [], type, signature, value }, prop ) {
	switch ( name ) {
		case 'literal':
			return value;
		case 'string':
		case 'ReactNode':
		case 'React.ReactNode':
			return JSON.stringify( toTitle( prop ) );
		case 'number':
			return '1';
		case 'boolean':
			return 'false';
		case 'union':
			return elements.filter( ( element ) => ! isNothing( element ) ).map( ( element ) => fill( element, prop ) ).find( Boolean ) ?? null;
		case 'Array': {
			const item = fill( elements[ 0 ], prop );
			return item && `[ ${ item } ]`;
		}
		case 'signature':
			if ( type === 'function' ) {
				return isNothing( signature.return ) ? '() => {}' : null;
			}
			return toArgs( Object.fromEntries( signature.properties.map( ( { key, value: { required, ...tsType } } ) => [ key, { required, tsType } ] ) ) ).code ?? null;
	}
	return null;
}

/** Returns the code for all required props, or the first one without a value as `missing`. */
function toArgs( props ) {
	const values = [];
	for ( const [ name, { required, tsType } ] of Object.entries( props ) ) {
		if ( required ) {
			const code = tsType ? fill( tsType, name ) : null;
			if ( ! code ) {
				return { missing: name };
			}
			values.push( `${ JSON.stringify( name ) }: ${ code }` );
		}
	}
	return { code: `{ ${ values.join( ', ' ) } }` };
}

/** Returns one story for each choice that a prop has, apart from the one of the default story. */
function getChoices( [ name, { defaultValue, required, tsType } ] ) {
	const label = toTitle( name );
	const values = tsType?.name === 'union' ? tsType.elements.filter( ( element ) => ! isNothing( element ) ) : [];
	if ( tsType?.name === 'boolean' ) {
		const isOn = defaultValue?.value === 'true';
		return [ { name: isOn ? `Without ${ label.toLowerCase() }` : label, args: `{ ${ JSON.stringify( name ) }: ${ ! isOn } }` } ];
	}
	if ( ! values.length || values.some( ( element ) => element.name !== 'literal' ) ) {
		return [];
	}
	const initial = defaultValue?.value ?? ( required ? values[ 0 ].value : null );
	return values.filter( ( { value } ) => value !== initial ).map( ( { value } ) => ( { name: `${ label }: ${ value.replace( /^['"]|['"]$/g, '' ) }`, args: `{ ${ JSON.stringify( name ) }: ${ value } }` } ) );
}

/** Returns the stories of a file with a component, or null if it has none. */
function createComponentStories( file, group ) {
	const component = readComponent( file );
	if ( ! component ) {
		return null;
	}
	const base = path.basename( file, '.tsx' );
	const { displayName = base, error, props = {} } = component;
	const title = `${ group }/${ toTitle( displayName ) }`;
	if ( error ) {
		return createErrorStories( { title, message: `${ path.basename( file ) } has a mistake: ${ error }` } );
	}
	const { code, missing } = toArgs( props );
	if ( missing ) {
		const { meta, stories } = createErrorStories( { title, message: `${ displayName } needs the prop "${ missing }"${ props[ missing ].tsType ? `, of the type ${ props[ missing ].tsType.raw ?? props[ missing ].tsType.name }` : '' }.\n\nNobody can make up a value for it. Write a story with one in ${ base }.stories.tsx, next to the component.` } );
		// It is not a mistake of the component.
		return { meta, stories: stories.map( ( story ) => ( { ...story, tags: [ '!test' ] } ) ) };
	}
	return { meta: { title, parameters: {} }, stories: [ { name: 'Default', args: '{}' }, ...Object.entries( props ).flatMap( getChoices ) ], component: { file, name: displayName, args: code, info: component } };
}

/** Returns the code of a file with these stories. The component itself runs in the browser. */
const toComponentCsf = ( { component: { file, name, args, info }, stories } ) => `import * as file from ${ JSON.stringify( file ) };
const component = file[ ${ JSON.stringify( name ) } ] ?? file.default;
component.__docgenInfo ??= ${ JSON.stringify( info ) };
export default { component, args: ${ args } };
${ stories.map( ( story ) => `export const ${ toExport( story.name ) } = { name: ${ JSON.stringify( story.name ) }, args: ${ story.args } };\n` ).join( '' ) }`;

module.exports = { createComponentStories, load, toComponentCsf };
