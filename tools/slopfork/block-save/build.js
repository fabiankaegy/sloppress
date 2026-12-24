#!/usr/bin/env node

/**
 * Compiles the `save` functions of the core blocks, and their older versions with the
 * `migrate` functions, to `src/wp-includes/blocks/save.php`.
 *
 * Blocks with code that cannot be compiled are left out, and listed in the output. The
 * PHPUnit tests in `tests/phpunit/tests/blocks/` fail when a block or version is left out.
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
// Renames blocks that had another name in the past.
const CONVERT_LEGACY_BLOCK = [ 'blocks/src/api/parser/convert-legacy-block.ts', 'convertLegacyBlockNameAndAttributes' ];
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
 * Finds a value in the settings of a block.
 *
 * @return {?ts.Expression} The value, or null when there is none.
 */
function findSetting( sourceFile, key ) {
	const declaration = sourceFile.statements
		.filter( ts.isVariableStatement )
		.flatMap( ( { declarationList } ) => [ ...declarationList.declarations ] )
		.find( ( { name } ) => name.text === 'settings' );
	const settings = declaration && unwrap( declaration.initializer );
	if ( ! settings || ! ts.isObjectLiteralExpression( settings ) ) {
		throw new Unsupported( 'No block settings found' );
	}
	const property = settings.properties.find( ( { name } ) => name?.text === key );
	if ( ! property ) {
		return null;
	}
	return unwrap( ts.isShorthandPropertyAssignment( property ) ? property.name : property.initializer );
}

checkFilters();

const blockFiles = fs.globSync( '*/block.json', { cwd: libraryDir } ).map( ( file ) => path.dirname( file ) ).sort();
const getIndex = ( block ) => fs.globSync( `${ block }/index.{js,ts,tsx}`, { cwd: libraryDir } )[ 0 ];
const compiler = new Compiler( packagesDir, [
	...blockFiles.map( ( block ) => path.join( libraryDir, getIndex( block ) ) ),
	...[ ...FILTERS.map( ( [ file ] ) => file ), CONVERT_LEGACY_BLOCK[ 0 ] ].map( ( file ) => path.join( packagesDir, file ) ),
] );

/**
 * Finds the filters that add the attributes of block supports.
 *
 * Blocks also get these from PHP, but older versions of blocks only get them here.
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
	convert_legacy_block: compiler.compileExport( ...CONVERT_LEGACY_BLOCK ),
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

/**
 * Compiles the older versions of a block, which the editor recognizes and updates.
 *
 * @return {Array<?string>} Method names, or null for each version that cannot be compiled.
 */
function compileDeprecated( name, versions ) {
	if ( ! versions ) {
		return [];
	}
	while ( ts.isIdentifier( versions ) ) {
		const [ declaration ] = compiler.getSymbol( versions ).declarations;
		versions = unwrap( declaration.initializer ?? declaration.expression );
	}
	if ( ! ts.isArrayLiteralExpression( versions ) ) {
		compiler.fail( versions, 'The deprecated versions are not an array' );
	}
	return versions.elements.map( ( element, index ) => {
		const version = unwrap( element );
		const label = `${ name } (deprecated ${ index + 1 })`;
		return attempt( label, () => compileValue( version, `item_${ index + 1 }` ) );
	} );
}

// Returns null, and remembers the reason, for code that cannot be compiled.
function attempt( label, callback ) {
	try {
		return callback();
	} catch ( error ) {
		if ( ! ( error instanceof Unsupported ) ) {
			throw error;
		}
		unsupported[ label ] = error.message;
		return null;
	}
}

const blocks = {};
const deprecated = {};
const unsupported = {};
blockFiles.forEach( ( block ) => {
	const settings = compiler.getSourceFile( `block-library/src/${ getIndex( block ) }` );
	const { name } = JSON.parse( fs.readFileSync( path.join( libraryDir, block, 'block.json' ), 'utf8' ) );
	if ( SPECIAL_BLOCKS.includes( name ) ) {
		return;
	}
	attempt( name, () => {
		const save = findSetting( settings, 'save' );
		blocks[ name ] = save && compileValue( save, 'save' );
		deprecated[ name ] = compileDeprecated( name, findSetting( settings, 'deprecated' ) );
	} );
} );

/**
 * Finds the paths in the `style` attribute, and the block support that each one needs.
 *
 * @return {Array<[string, string[], boolean]>} Path, path of the support, and whether it is on unless a block turns it off.
 */
function getStyleProperties() {
	const source = fs.readFileSync( path.join( packagesDir, 'blocks/src/api/constants.ts' ), 'utf8' );
	const constants = {};
	new Function( 'exports', ts.transpile( source, { module: ts.ModuleKind.CommonJS } ) )( constants );
	return Object.entries( constants.__EXPERIMENTAL_STYLE_PROPERTY )
		.filter( ( [ name ] ) => ! name.startsWith( '--' ) )
		.map( ( [ , { value, support, requiresOptOut } ] ) => [ value.join( '.' ), support, !! requiresOptOut ] );
}

const list = ( names ) => names.map( ( name ) => ( name ? `'${ name }'` : 'null' ) ).join( ', ' );
const tabs = ( code ) => code.replace( /^(?=.)/gm, '\t' );
const members = [
	'const BLOCKS = array(\n' +
		Object.entries( blocks ).map( ( [ name, method ] ) => `\t'${ name }' => ${ method ? `'${ method }'` : 'null' },\n` ).join( '' ) +
		');',
	`const SPECIAL_BLOCKS = array( ${ list( SPECIAL_BLOCKS ) } );`,
	'const DEPRECATED = array(\n' +
		Object.entries( deprecated )
			.filter( ( [ , versions ] ) => versions.length )
			.map( ( [ name, versions ] ) => `\t'${ name }' => array( ${ list( versions ) } ),\n` )
			.join( '' ) +
		');',
	'const STYLE_PROPERTIES = array(\n' +
		getStyleProperties()
			.map( ( [ style, support, optOut ] ) => `\t'${ style }' => array( array( ${ list( support ) } ), ${ optOut } ),\n` )
			.join( '' ) +
		');',
	`protected static function add_filters() {\n${ tabs( filters ) }}`,
	`protected static function render_native_component( $type = null, $props = null ) {\n\treturn self::${ aliases.render_native_component }( $type, $props );\n}`,
	`protected static function escape_html( $value = null ) {\n\treturn self::${ aliases.escape_html }( $value );\n}`,
	`public static function convert_legacy_block( $name, $attributes ) {\n\treturn self::${ aliases.convert_legacy_block }( $name, $attributes );\n}`,
	...[ ...methods ].sort().map( ( method ) => compiler.methods.get( method ).code ),
];
fs.writeFileSync(
	path.join( rootDir, 'src/wp-includes/blocks/save.php' ),
	'<?php\n// This file is generated by tools/slopfork/block-save/build.js. Do not modify it manually.\n\n' +
		`final class WP_Block_Save_Functions extends WP_Block_Save_Runtime {\n\n${ members.map( tabs ).join( '\n\n' ) }\n}\n`
);

const compiled = Object.values( blocks ).filter( Boolean ).length;
console.log( `Compiled the save functions of ${ compiled } blocks. ${ Object.values( blocks ).length - compiled } more do not save markup.` );
console.log( `Compiled ${ Object.values( deprecated ).flat().filter( Boolean ).length } older versions of blocks.` );
Object.entries( unsupported ).forEach( ( [ name, reason ] ) => console.warn( `Left out ${ name }: ${ reason }.` ) );
