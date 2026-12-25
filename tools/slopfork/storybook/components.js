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

/** Returns the code of the type of the props, or null if a component has none. */
function getPropsType( definition, code ) {
	// In `forwardRef< Element, Props >( component )`, the type can be in both places.
	const generic = definition.node.typeParameters?.params?.[ 1 ];
	const component = definition.isCallExpression() ? docgen.utils.resolveToValue( definition.get( 'arguments' )[ 0 ] ) : definition;
	const props = component.node.params?.[ 0 ];
	const type = generic ?? props?.typeAnnotation?.typeAnnotation;
	return type ? code.slice( type.start, type.end ).replace( /\s+/g, ' ' ) : props ? 'unknown' : null;
}

/**
 * Finds the components that a file exports, and keeps their names. `react-docgen` only knows the name of the function
 * inside, which is often another one: `export const Button = forwardRef( UnforwardedButton )`.
 */
const createResolver = ( names ) => ( {
	resolve( { code, path: program } ) {
		const resolver = new docgen.builtinResolvers.FindExportedDefinitionsResolver();
		return program.get( 'body' ).flatMap( ( statement ) => {
			const { declaration, specifiers = [], type } = statement.node;
			const isDefault = type === 'ExportDefaultDeclaration';
			if ( ! isDefault && type !== 'ExportNamedDeclaration' ) {
				return [];
			}
			const exported = isDefault ? [ declaration.id?.name ?? declaration.name ] : declaration ? ( declaration.declarations ?? [ declaration ] ).map( ( { id } ) => id?.name ) : specifiers.map( ( specifier ) => specifier.exported.name );
			// It looks at one export at a time, because its result does not say which one it was.
			const definitions = resolver.resolve( { traverse: ( visitors, state ) => visitors[ type ].enter.forEach( ( visit ) => visit.call( state, statement, state ) ) } );
			definitions.forEach( ( definition, index ) => names.push( { isDefault, name: definitions.length === exported.length ? exported[ index ] : undefined, type: getPropsType( definition, code ) } ) );
			return definitions;
		} );
	},
} );

/** Returns what is known about the component of a file, `{ error }`, or null if there is none. */
function readComponent( file ) {
	const { mtimeMs } = fs.statSync( file );
	if ( cache.get( file )?.mtimeMs !== mtimeMs ) {
		let result = null;
		try {
			const names = [];
			// In WordPress, `forwardRef` and the others come from this package, and `react-docgen` only knows React.
			const code = fs.readFileSync( file, 'utf8' ).replace( /(from\s+['"])@wordpress\/element(['"])/g, '$1react$2' );
			const found = docgen.parse( code, { filename: file, babelOptions: { babelrc: false, configFile: false }, resolver: createResolver( names ), importer: docgen.makeFsImporter() } ).map( ( info, index ) => ( { ...info, ...names[ index ], name: names[ index ].name ?? info.displayName } ) ).filter( ( { name } ) => name );
			const base = path.basename( file, '.tsx' );
			const fileName = ( base === 'index' ? path.basename( path.dirname( file ) ) : base ).replace( /[^a-z0-9]/gi, '' ).toLowerCase();
			// A file can have several. The one with the name of the file is what others use.
			result = found.find( ( { name } ) => name.toLowerCase() === fileName ) ?? found[ 0 ] ?? null;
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
		// This is how `react-docgen` writes `React.ReactNode`.
		case 'ReactReactNode':
			return JSON.stringify( toTitle( prop ) );
		case 'number':
			return '1';
		case 'boolean':
			return 'false';
		case 'union':
			return elements.filter( ( element ) => ! isNothing( element ) ).map( ( element ) => fill( element, prop ) ).find( Boolean ) ?? null;
		case 'Array': {
			const item = elements[ 0 ] && fill( elements[ 0 ], prop );
			return item ? `[ ${ item } ]` : null;
		}
		case 'signature':
			if ( type === 'function' ) {
				return signature && isNothing( signature.return ) ? '() => {}' : null;
			}
			// A type that refers to itself has nothing here.
			return signature?.properties ? toArgs( Object.fromEntries( signature.properties.map( ( { key, value: { required, ...tsType } } ) => [ key, { required, tsType } ] ) ) ).code ?? null : null;
	}
	return null;
}

/** Returns the code for all required props and a text for `children`, or the first one without a value as `missing`. */
function toArgs( props ) {
	const values = [];
	for ( const [ name, { required, tsType } ] of Object.entries( props ) ) {
		if ( required ) {
			const code = tsType ? fill( tsType, name ) : null;
			if ( ! code ) {
				return { missing: name };
			}
			values.push( `${ JSON.stringify( name ) }: ${ code }` );
		} else if ( name === 'children' && tsType ) {
			// React itself has this prop, and most components are empty without it.
			const code = fill( tsType, name );
			if ( code?.startsWith( '"' ) ) {
				values.push( `"children": ${ code }` );
			}
		}
	}
	return { code: `{ ${ values.join( ', ' ) } }` };
}

/** Returns one story for each choice that a prop has, apart from the one of the default story. */
function getChoices( [ name, { defaultValue, required, tsType } ] ) {
	const label = toTitle( name );
	// The choices of some unions are unknown, because they are in a type of a package.
	const values = tsType?.name === 'union' ? ( tsType.elements ?? [] ).filter( ( element ) => ! isNothing( element ) ) : [];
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
	const { error, isDefault, name = base, props = {}, type } = component;
	const title = `${ group }/${ toTitle( name ) }`;
	if ( error ) {
		return createErrorStories( { title, message: `${ path.basename( file ) } has a mistake: ${ error }` } );
	}
	/** Says what is missing. It is not a mistake of the component, so tests skip it. */
	const explain = ( message ) => {
		const { meta, stories } = createErrorStories( { title, message: `${ message }\n\nWrite a story in ${ base }.stories.tsx, next to the component.` } );
		return { meta, stories: stories.map( ( story ) => ( { ...story, tags: [ '!test' ] } ) ) };
	};
	// Then nobody knows which ones are required, so a story without them could be wrong.
	if ( type && ! Object.values( props ).some( ( { tsType } ) => tsType ) ) {
		return explain( `The props of ${ name } cannot be read, because of their type: ${ type }.` );
	}
	const { code, missing } = toArgs( props );
	if ( missing ) {
		return explain( `${ name } needs the prop "${ missing }"${ props[ missing ].tsType ? `, of the type ${ props[ missing ].tsType.raw ?? props[ missing ].tsType.name }` : '' }. Nobody can make up a value for it.` );
	}
	return { meta: { title, parameters: {} }, stories: [ { name: 'Default', args: '{}' }, ...Object.entries( props ).flatMap( getChoices ) ], component: { file, name: isDefault ? 'default' : name, args: code, info: component } };
}

/** Returns the code of a file with these stories. The component itself runs in the browser. */
const toComponentCsf = ( { component: { file, name, args, info }, stories } ) => `import * as file from ${ JSON.stringify( file ) };
const component = file[ ${ JSON.stringify( name ) } ];
component.__docgenInfo ??= ${ JSON.stringify( info ) };
export default { component, args: ${ args } };
${ stories.map( ( story ) => `export const ${ toExport( story.name ) } = { name: ${ JSON.stringify( story.name ) }, args: ${ story.args } };\n` ).join( '' ) }`;

module.exports = { createComponentStories, load, toComponentCsf };
