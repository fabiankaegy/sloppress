#!/usr/bin/env node

/**
 * Compiles the `save` functions of the core blocks to `src/wp-includes/blocks/save.php`.
 *
 * Blocks with code that cannot be compiled are left out, and listed in the output. The
 * PHPUnit tests in `tests/phpunit/tests/blocks/` fail when a block is left out.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const ts = require( 'typescript' );
const { Compiler, Scope, Unsupported, unwrap } = require( './compiler' );

const rootDir = path.resolve( __dirname, '../../..' );
const packagesDir = path.join( rootDir, 'gutenberg/packages' );
const libraryDir = path.join( packagesDir, 'block-library/src' );

// Everything that adds a filter used by `save`, in the order in which the block editor runs it.
const FILTERS = [
	[ 'block-editor/src/hooks/generated-class-name.ts', 'addFilter' ],
	[ 'block-editor/src/hooks/index.ts', 'createBlockSaveFilter' ],
];
// The files that may mention these filters: the ones above, and the ones that define and run them.
const FILTER_FILES = [
	'block-editor/src/hooks/generated-class-name.ts',
	'block-editor/src/hooks/utils.tsx',
	'blocks/src/api/serializer.tsx',
];

// Filters for block types that do not add attributes.
const OTHER_BLOCK_TYPE_FILTERS = [ 'block-renaming.ts', 'compat.ts' ];

// The serializer has special cases for these blocks, instead of using their `save` function.
const SPECIAL_BLOCKS = [ 'core/freeform', 'core/html', 'core/missing' ];

function checkFilters() {
	const files = fs
		.globSync( '*/src/**/*.{js,jsx,ts,tsx}', { cwd: packagesDir } )
		.filter( ( file ) => ! /\/(test|stories|benchmark)\//.test( file ) )
		.filter( ( file ) =>
			/blocks\.(getSaveContent\.extraProps|getSaveElement|getBlockDefaultClassName)'/.test(
				fs.readFileSync( path.join( packagesDir, file ), 'utf8' )
			)
		)
		.sort();
	if ( files.join() !== FILTER_FILES.join() ) {
		throw new Error( `The filters for block markup changed. Update FILTERS in ${ __filename }. Found in: ${ files.join( ', ' ) }` );
	}
}

/**
 * Finds the value of `save` in the settings of a block.
 *
 * @return {?ts.Identifier} The name of the function, or null when the block has none.
 */
function findSave( sourceFile ) {
	const declaration = sourceFile.statements
		.filter( ts.isVariableStatement )
		.flatMap( ( { declarationList } ) => [ ...declarationList.declarations ] )
		.find( ( { name } ) => name.text === 'settings' );
	const settings = declaration && unwrap( declaration.initializer );
	if ( ! settings || ! ts.isObjectLiteralExpression( settings ) ) {
		throw new Unsupported( 'No block settings found' );
	}
	const property = settings.properties.find( ( { name } ) => name?.text === 'save' );
	if ( ! property ) {
		return null;
	}
	return ts.isShorthandPropertyAssignment( property ) ? property.name : property.initializer;
}

checkFilters();

const blockFiles = fs.globSync( '*/block.json', { cwd: libraryDir } ).map( ( file ) => path.dirname( file ) ).sort();
const getIndex = ( block ) => fs.globSync( `${ block }/index.{js,ts,tsx}`, { cwd: libraryDir } )[ 0 ];
const compiler = new Compiler( packagesDir, [
	...blockFiles.map( ( block ) => path.join( libraryDir, getIndex( block ) ) ),
	...FILTERS.map( ( [ file ] ) => path.join( packagesDir, file ) ),
] );

/**
 * Finds the filters that add the attributes of block supports. PHP does not have all of them.
 *
 * @return {ts.Expression[]} Calls of `addFilter()`.
 */
function findAttributeFilters() {
	return fs
		.globSync( 'block-editor/src/hooks/*.{js,ts,tsx}', { cwd: packagesDir } )
		.sort()
		.filter( ( file ) => ! OTHER_BLOCK_TYPE_FILTERS.includes( path.basename( file ) ) )
		.filter( ( file ) => fs.readFileSync( path.join( packagesDir, file ), 'utf8' ).includes( "'blocks.registerBlockType'" ) )
		.flatMap( ( file ) => findCalls( file, 'addFilter' ) )
		.filter( ( { arguments: [ hook ] } ) => hook.text === 'blocks.registerBlockType' );
}

function findCalls( file, callee ) {
	return compiler
		.getSourceFile( file )
		.statements.filter( ts.isExpressionStatement )
		.map( ( { expression } ) => expression )
		.filter( ( expression ) => ts.isCallExpression( expression ) && expression.expression.text === callee );
}

const methods = new Set();
const aliases = {
	render_native_component: compiler.compileExport( 'element/src/serialize.ts', 'renderNativeComponent' ),
	escape_html: compiler.compileExport( 'escape-html/src/index.ts', 'escapeHTML' ),
};
Object.values( aliases ).forEach( ( method ) => compiler.collect( method, methods ) );

const filters = [ ...FILTERS.flatMap( ( filter ) => findCalls( ...filter ) ), ...findAttributeFilters() ]
	.map( ( call ) => {
		const scope = new Scope( compiler );
		const code = `${ scope.expression( call ) };\n`;
		scope.calls.forEach( ( method ) => compiler.collect( method, methods ) );
		return code;
	} )
	.join( '' );

// Compiles a value and everything that it needs, whether it has a name or is written inline.
function compileValue( node, name ) {
	const method = ts.isIdentifier( node ) ? compiler.resolve( node ).method : compiler.compile( node, name );
	compiler.collect( method ).forEach( ( required ) => methods.add( required ) );
	return method;
}

const blocks = {};
const unsupported = {};
blockFiles.forEach( ( block ) => {
	const { name } = JSON.parse( fs.readFileSync( path.join( libraryDir, block, 'block.json' ), 'utf8' ) );
	try {
		if ( SPECIAL_BLOCKS.includes( name ) ) {
			throw new Unsupported( 'It does not save its content with a save function' );
		}
		const save = findSave( compiler.getSourceFile( `block-library/src/${ getIndex( block ) }` ) );
		blocks[ name ] = save && compileValue( save, 'save' );
	} catch ( error ) {
		if ( ! ( error instanceof Unsupported ) ) {
			throw error;
		}
		unsupported[ name ] = error.message;
	}
} );

const tabs = ( code ) => code.replace( /^(?=.)/gm, '\t' );
const members = [
	'const BLOCKS = array(\n' +
		Object.entries( blocks ).map( ( [ name, method ] ) => `\t'${ name }' => ${ method ? `'${ method }'` : 'null' },\n` ).join( '' ) +
		');',
	`protected static function add_filters() {\n${ tabs( filters ) }}`,
	`protected static function render_native_component( $type = null, $props = null ) {\n\treturn self::${ aliases.render_native_component }( $type, $props );\n}`,
	`protected static function escape_html( $value = null ) {\n\treturn self::${ aliases.escape_html }( $value );\n}`,
	...[ ...methods ].sort().map( ( method ) => compiler.methods.get( method ).code ),
];
fs.writeFileSync(
	path.join( rootDir, 'src/wp-includes/blocks/save.php' ),
	'<?php\n// This file is generated by tools/slopfork/block-save/build.js. Do not modify it manually.\n\n' +
		`final class WP_Block_Save_Functions extends WP_Block_Save_Runtime {\n\n${ members.map( tabs ).join( '\n\n' ) }\n}\n`
);

const compiled = Object.values( blocks ).filter( Boolean ).length;
console.log( `Compiled the save functions of ${ compiled } blocks. ${ Object.values( blocks ).length - compiled } more do not save markup.` );
Object.entries( unsupported ).forEach( ( [ name, reason ] ) => console.warn( `Left out ${ name }: ${ reason }.` ) );
