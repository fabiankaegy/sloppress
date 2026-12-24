/**
 * Reads the `block.json` files of an app: finds mistakes in them and in the components that use them, and
 * writes the types of their attributes.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { findPackage } = require( './modules' );

/** What an attribute can have as its `control`, and the types that it can have then. They are in `primitives/controls.jsx`. */
const CONTROLS = {
	color: [ 'string' ],
	contentPosition: [ 'string' ],
	headingLevel: [ 'integer', 'number' ],
	justification: [ 'string' ],
	post: [ 'integer', 'number', 'array' ],
	query: [ 'object' ],
	range: [ 'integer', 'number' ],
	spacing: [ 'string' ],
	term: [ 'integer', 'number', 'array' ],
	verticalAlignment: [ 'string' ],
};

/** The types of attributes that primitives can edit, and what these are in TypeScript. */
const PRIMITIVES = {
	Audio: [ [ 'object' ], 'MediaValue' ],
	DateTime: [ [ 'string' ], 'string' ],
	Icon: [ [ 'string' ], 'string' ],
	Image: [ [ 'object' ], 'ImageValue' ],
	Link: [ [ 'object' ], 'LinkValue' ],
	NextPage: [ [ 'string' ], 'string' ],
	Pagination: [ [ 'object' ], 'QueryValue' ],
	PreviousPage: [ [ 'string' ], 'string' ],
	Query: [ [ 'object' ], 'QueryValue' ],
	Repeat: [ [ 'array' ] ],
	RichText: [ [ 'string', 'rich-text' ], 'string' ],
	Video: [ [ 'object' ], 'MediaValue' ],
};

const iconsDir = path.join( findPackage( '@wordpress/icons' ), 'src/library' );

const relative = ( file ) => path.relative( process.cwd(), file );

/** Returns the one that people probably meant. */
function findSimilar( name, names ) {
	const distance = ( a, b ) => {
		let row = Array.from( { length: b.length + 1 }, ( _, index ) => index );
		for ( let i = 1; i <= a.length; i++ ) {
			const next = [ i ];
			for ( let j = 1; j <= b.length; j++ ) {
				next[ j ] = Math.min( row[ j ] + 1, next[ j - 1 ] + 1, row[ j - 1 ] + ( a[ i - 1 ] === b[ j - 1 ] ? 0 : 1 ) );
			}
			row = next;
		}
		return row[ b.length ];
	};
	const [ best ] = names.map( ( other ) => [ distance( name.toLowerCase(), other.toLowerCase() ), other ] ).sort( ( [ a ], [ b ] ) => a - b );
	return best && best[ 0 ] <= Math.max( 1, name.length * 0.4 ) ? best[ 1 ] : null;
}

const suggest = ( name, names ) => {
	const similar = findSimilar( name, names );
	return `${ similar ? `Did you mean "${ similar }"? ` : '' }There is: ${ names.join( ', ' ) || 'nothing' }.`;
};

/** Reads the definition of a block, and returns its component and the one around it. */
function readBlock( file ) {
	let metadata;
	try {
		metadata = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	} catch ( error ) {
		throw new Error( `${ relative( file ) } is not valid JSON: ${ error.message }` );
	}
	const { name, title, component, filter, attributes = {}, editorControls, editorScript, icon, replaceEdit = false, supports, template } = metadata;
	if ( ! component && ! filter ) {
		return [];
	}
	const fail = ( message ) => {
		throw new Error( `${ relative( file ) }: ${ message }` );
	};
	if ( ! /^[a-z][a-z0-9-]*\/[a-z][a-z0-9-]*$/.test( name ?? '' ) ) {
		fail( `The \`name\` has to be like "my-plugin/card", with lowercase letters, numbers and dashes, but it is ${ JSON.stringify( name ) }.` );
	}
	const resolve = ( key, reference ) => {
		const target = path.resolve( path.dirname( file ), reference.replace( /^file:/, '' ) );
		return fs.existsSync( target ) ? target : fail( `There is no file for \`"${ key }": "${ reference }"\`.` );
	};
	if ( icon?.startsWith( 'core/' ) && ! fs.existsSync( path.join( iconsDir, `${ icon.slice( 5 ) }.svg` ) ) ) {
		const similar = findSimilar( icon.slice( 5 ), fs.readdirSync( iconsDir ).filter( ( name ) => name.endsWith( '.svg' ) ).map( ( name ) => name.slice( 0, -4 ) ) );
		fail( `There is no icon "${ icon }". ${ similar ? `Did you mean "core/${ similar }"? ` : '' }Their names are in ${ relative( iconsDir ) }.` );
	}
	// Without a title, this is not the definition of the block, so the editor has it already.
	const isInEditor = Boolean( component && ( title || replaceEdit ) ) && ! editorScript && ! supports?.autoRegister;
	if ( editorControls && ! isInEditor ) {
		fail( 'It has `editorControls`, but its component is not in the editor. A block of someone else needs `"replaceEdit": true`, and `editorScript` and `autoRegister` do not work with it.' );
	}
	for ( const [ attribute, { control, type } ] of Object.entries( attributes ) ) {
		if ( control && ! CONTROLS[ control ] ) {
			fail( `The attribute "${ attribute }" has the unknown \`control\` "${ control }". ${ suggest( control, Object.keys( CONTROLS ) ) } For others, use \`editorControls\`.` );
		}
		if ( control && ! CONTROLS[ control ].includes( type ) ) {
			fail( `The attribute "${ attribute }" has the \`control\` "${ control }", so its \`type\` has to be ${ CONTROLS[ control ].map( ( item ) => `"${ item }"` ).join( ' or ' ) }.` );
		}
	}
	const block = {
		name,
		metadata,
		source: file,
		controls: editorControls && resolve( 'editorControls', editorControls ),
		icon: icon?.startsWith( 'file:' ) ? resolve( 'icon', icon ) : icon,
		settings: { template, replaceEdit, splitting: supports?.splitting },
	};
	return [
		component && { ...block, type: 'component', file: resolve( 'component', component ), isInEditor },
		filter && { ...block, type: 'filter', file: resolve( 'filter', filter ), isInEditor: false },
	].filter( Boolean );
}

/** Finds the components of the blocks in a directory, and those around blocks. */
function findBlocks( directory ) {
	const blocks = fs
		.readdirSync( directory, { recursive: true } )
		.filter( ( file ) => path.basename( file ) === 'block.json' && ! file.includes( 'node_modules' ) )
		.sort()
		.flatMap( ( file ) => readBlock( path.join( directory, file ) ) )
		.map( ( block, index ) => ( { ...block, exported: `b${ index }` } ) );
	if ( ! blocks.length ) {
		throw new Error( `There is no block.json with a \`component\` or a \`filter\` in ${ relative( directory ) || directory }.` );
	}
	return blocks;
}

/** Returns the value of a prop that is a list of strings, if it is written there. */
function getStrings( { openingElement }, prop ) {
	const list = openingElement.attributes.find( ( { name } ) => name?.name === prop )?.value?.expression;
	return list?.type === 'ArrayExpression' && list.elements.every( ( item ) => typeof item?.value === 'string' ) ? list.elements.map( ( { value } ) => value ) : undefined;
}

/** Returns the code of the default export, wherever it is in the file. */
function defaultExport( { body } ) {
	const { declaration } = body.find( ( { type } ) => type === 'ExportDefaultDeclaration' ) ?? {};
	if ( declaration?.type !== 'Identifier' ) {
		return declaration;
	}
	return body.map( ( node ) => node.declaration ?? node ).find( ( node ) => node.id?.name === declaration.name || node.declarations?.some( ( { id } ) => id.name === declaration.name ) );
}

/**
 * Compares the primitives in the component of a block with its attributes.
 *
 * It only sees names that are written there, and not what other components in the same file do.
 *
 * @return {Object} The primitive for each attribute, and what is inside of a `Repeat`.
 */
function checkBlock( utils, block, primitives, directive ) {
	const code = fs.readFileSync( block.file, 'utf8' );
	const isServer = ! directive.test( code );
	const lang = block.file.match( /\.[cm]?([jt]sx?)$/ )[ 1 ].replace( /^js$/, 'jsx' );
	const { program, module } = utils.parseSync( block.file, code, { lang } );
	const component = defaultExport( program );
	const names = new Map( module.staticImports.filter( ( { moduleRequest } ) => moduleRequest.value === primitives ).flatMap( ( { entries } ) => entries.map( ( { importName, localName } ) => [ localName.value, importName.name ] ) ) );
	const uses = {};
	if ( ! component ) {
		return uses;
	}
	const { attributes = {} } = block.metadata;
	const scopes = [ { uses, attributes } ];
	let links = 0;
	const fail = ( node, message ) => {
		throw new Error( `${ relative( block.file ) }:${ code.slice( 0, node.start ).split( '\n' ).length }: ${ message }` );
	};
	new utils.Visitor( {
		JSXElement( node ) {
			const { name: tag } = node.openingElement.name;
			const handler = isServer && /^[a-z]/.test( tag ) && node.openingElement.attributes.find( ( { name } ) => /^on[A-Z]/.test( name?.name ) );
			if ( handler ) {
				fail( handler, `\`${ handler.name.name }\` only works in the browser. Add \`'use client';\` as the first line of the file. To load less JavaScript, move the <${ tag }> to a component in another file.` );
			}
			const primitive = names.get( tag );
			const attribute = node.openingElement.attributes.find( ( { name } ) => name?.name === 'attribute' )?.value?.value;
			if ( ! PRIMITIVES[ primitive ] ) {
				return;
			}
			const scope = scopes.at( -1 );
			const use = { primitive, uses: {}, ...( primitive === 'RichText' && { allowedFormats: getStrings( node, 'allowedFormats' ), isInLink: links > 0 || undefined } ) };
			links += primitive === 'Link' ? 1 : 0;
			if ( typeof attribute === 'string' && scope ) {
				const definition = scope.attributes?.[ attribute ];
				const [ types ] = PRIMITIVES[ primitive ];
				if ( ! definition && ! scope.isItem && block.metadata.title ) {
					fail( node, `The block ${ block.name } has no attribute "${ attribute }". ${ suggest( attribute, Object.keys( scope.attributes ) ) }` );
				}
				if ( definition && ! types.includes( definition.type ) ) {
					fail( node, `<${ primitive }> needs an attribute with \`"type": "${ types[ 0 ] }"\`, but "${ attribute }" of ${ block.name } is ${ definition.type ? `a "${ definition.type }"` : 'without a type' }.` );
				}
				const resizable = node.openingElement.attributes.find( ( { name } ) => name?.name === 'resizable' );
				if ( resizable && block.metadata.title && ! block.metadata.supports?.dimensions?.width ) {
					fail( resizable, `\`resizable\` changes the width of the block, so ${ block.name } needs \`"supports": { "dimensions": { "width": true } }\`.` );
				}
				scope.uses[ attribute ] = use;
				use.definition = definition;
			}
			if ( primitive === 'Repeat' ) {
				// Items can have more than the properties with a control, which are the ones in the block.json.
				scopes.push( attribute ? { uses: use.uses, attributes: use.definition?.items?.properties, isItem: true } : null );
			}
		},
		'JSXElement:exit'( node ) {
			const primitive = names.get( node.openingElement.name.name );
			if ( primitive === 'Repeat' ) {
				scopes.pop();
			}
			links -= primitive === 'Link' ? 1 : 0;
		},
	} ).visit( { ...program, body: [ component ] } );
	return uses;
}

/**
 * Adds to the definitions of attributes which primitive edits them, so that PHP can describe and check
 * their values. An item of a list also gets the properties that are not in the block.json.
 */
function addPrimitives( attributes, uses ) {
	for ( const [ name, { primitive, allowedFormats, isInLink, uses: inner } ] of Object.entries( uses ) ) {
		const definition = ( attributes[ name ] ??= { type: PRIMITIVES[ primitive ][ 0 ][ 0 ] } );
		Object.assign( definition, { primitive }, allowedFormats && { allowedFormats }, isInLink && { isInLink } );
		if ( Object.keys( inner ).length ) {
			definition.items = { type: 'object', ...definition.items };
			addPrimitives( ( definition.items.properties ??= {} ), inner );
		}
	}
}

/** Whether a component has a place for inner blocks. If this is not certain, it does. */
const showsInnerBlocks = ( file ) => /\b(children|innerBlocks|Blocks|Query)\b|\{\s*\.\.\.\s*props\b/.test( fs.readFileSync( file, 'utf8' ).replace( /\/\*[^]*?\*\//g, '' ) );

/** Returns the type of an attribute in TypeScript. */
function toType( { type, enum: options, control, items, properties } = {}, use ) {
	if ( options ) {
		return options.map( ( option ) => JSON.stringify( option ) ).join( ' | ' );
	}
	if ( type === 'object' || ( ! type && use && use.primitive !== 'Repeat' ) ) {
		const primitive = control === 'query' ? 'Query' : use?.primitive;
		return PRIMITIVES[ primitive ]?.[ 1 ] ?? ( properties ? toObject( properties, {} ) : 'Record< string, unknown >' );
	}
	if ( type === 'array' || use?.primitive === 'Repeat' ) {
		if ( control ) {
			return 'number[]';
		}
		return `Array< ${ use?.primitive === 'Repeat' || items?.properties ? toObject( items?.properties ?? {}, use?.uses ?? {}, true ) : toType( items ) } >`;
	}
	return { string: 'string', 'rich-text': 'string', integer: 'number', number: 'number', boolean: 'boolean' }[ type ] ?? 'unknown';
}

function toObject( definitions, uses, isPartial = false ) {
	const names = [ ...new Set( [ ...Object.keys( definitions ), ...Object.keys( uses ) ] ) ];
	if ( ! names.length && isPartial ) {
		return 'Record< string, any >';
	}
	return `{ ${ names.map( ( name ) => `${ JSON.stringify( name ) }${ ! isPartial && definitions[ name ]?.default !== undefined ? '' : '?' }: ${ toType( definitions[ name ], uses[ name ] ) };` ).join( ' ' ) } }`;
}

/** Returns the content of a file that tells TypeScript about the attributes of blocks. */
const createTypes = ( blocks ) => `// This file is generated from the block.json files. Do not edit it.
import type { ImageValue, LinkValue, MediaValue, QueryValue } from '@wordpress/block-primitives';

declare module '@wordpress/block-primitives' {
	interface Blocks {
${ blocks.map( ( { name, metadata, uses } ) => `		${ JSON.stringify( name ) }: ${ toObject( metadata.attributes ?? {}, uses ) };\n` ).join( '' ) }	}
}
`;

module.exports = { addPrimitives, checkBlock, createTypes, findBlocks, showsInnerBlocks };
