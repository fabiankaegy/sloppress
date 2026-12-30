/**
 * Compiles the JavaScript that produces a block's static markup to PHP.
 *
 * It starts from a function, such as a block's `save`, and follows every
 * reference into the other packages, so that only code that runs is compiled.
 * It supports the subset of the language that this code uses, and throws an
 * `Unsupported` error for anything else instead of guessing.
 *
 * How values map to PHP:
 *
 * - Objects and arrays are PHP arrays. They are copied on assignment, so
 *   functions that change an argument for their caller are not supported.
 * - `undefined` and `null` are both `null`.
 * - Everything where the languages differ, such as truthiness and string
 *   conversion, calls a method of `WP_Block_Save_Runtime`.
 */

const path = require( 'path' );
const ts = require( 'typescript' );

const K = ts.SyntaxKind;

class Unsupported extends Error {}

// Functions that have a PHP version in `WP_Block_Save_Runtime`, by package or by file.
const NATIVE_FUNCTIONS = {
	'clsx#default': 'clsx',
	'change-case#paramCase': 'param_case',
	'is-plain-object#isPlainObject': 'is_plain_object',
	'@wordpress/hooks#addFilter': 'add_filter',
	'@wordpress/i18n#__': 'translate',
	'@wordpress/i18n#isRTL': 'is_rtl',
	'@wordpress/i18n#sprintf': 'sprintf',
	'@wordpress/blocks#createBlock': 'create_block',
	'@wordpress/blocks#getBlockSupport': 'get_block_support',
	'@wordpress/blocks#hasBlockSupport': 'has_block_support',
	'@wordpress/blocks#getBlockDefaultClassName': 'get_block_default_class_name',
	'@wordpress/blocks#parseWithAttributeSchema': 'parse_with_attribute_schema',
	'@wordpress/token-list#default': 'token_list',
	'@wordpress/deprecated#default': 'noop',
	'@wordpress/element#RawHTML': 'raw_html',
	'block-editor/src/utils/object.ts#isPlainObject': 'is_plain_object',
	'element/src/serialize.ts#renderElement': 'render',
	'style-engine/src/styles/utils.ts#safeDecodeURI': 'safe_decode_uri',
	'global-styles-engine/src/utils/viewport-sizes.ts#getResponsiveMediaQueries': 'get_responsive_media_queries',
	'global-styles-engine/src/core/render.tsx#processCSSNesting': 'process_css_nesting',
	// Changes its argument when it calls itself.
	'block-editor/src/hooks/style.tsx#omitStyle': 'omit_style',
	'block-library/src/query/deprecated.tsx#replacePostTemplateBlock': 'replace_post_template_block',
	// Uses the DOM.
	'block-library/src/columns/deprecated.tsx#getDeprecatedLayoutColumn': 'get_deprecated_layout_column',
	'block-library/src/list/utils.ts#migrateToListV2': 'migrate_to_list_v2',
	'block-library/src/table-of-contents/deprecated.tsx#hasOwn': 'has_own_property',
	// Only used by `RichText.Content` for values that are not strings.
	'@wordpress/blocks#children': 'unavailable',
	// Reads the state of the editor.
	'@wordpress/data#select': 'unavailable',
	'@wordpress/block-editor#store': 'unavailable',
	// Only used with theme settings, which `save` does not have.
	'global-styles-engine/src/utils/fluid.ts#getComputedFluidTypographyValue': 'unavailable',
	'global-styles-engine/src/utils/fluid.ts#getTypographyValueAndUnit': 'unavailable',
};

// Members of components. The other files are entry points for the compiler.
const NATIVE_MEMBERS = {
	'useBlockProps.save': 'get_block_props',
	'useInnerBlocksProps.save': 'get_inner_blocks_props',
	'InnerBlocks.Content': 'inner_blocks_content',
};
const COMPILED_MEMBERS = {
	'RichText.Content': [ 'block-editor/src/components/rich-text/content.tsx', 'Content' ],
	'RichText.isEmpty': [ 'block-editor/src/components/rich-text/utils.ts', 'isEmpty' ],
};

const GLOBAL_FUNCTIONS = new Set( [
	'Array.from',
	'Array.isArray',
	'Boolean',
	'Math.min',
	'Math.round',
	'Number',
	'Number.isFinite',
	'Number.isInteger',
	'Number.parseFloat',
	'Object.entries',
	'Object.fromEntries',
	'Object.keys',
	'Object.values',
	'String',
	'encodeURI',
	'isFinite',
	'isNaN',
	'parseFloat',
	'parseInt',
] );

const METHODS = new Set( [
	'concat',
	'endsWith',
	'every',
	'filter',
	'find',
	'flat',
	'flatMap',
	'forEach',
	'has',
	'hasOwnProperty',
	'includes',
	'indexOf',
	'join',
	'map',
	'match',
	'reduce',
	'replace',
	'slice',
	'some',
	'split',
	'startsWith',
	'substring',
	'test',
	'toLowerCase',
	'toString',
	'toUpperCase',
	'trim',
] );

// Methods of the language that are not supported. Any other name is a function in an object,
// including `add()`, which token lists have.
const UNSUPPORTED_METHODS = new Set(
	[ Array, Number, Object, RegExp, String ]
		.flatMap( ( { prototype } ) => Object.getOwnPropertyNames( prototype ) )
		.filter( ( name ) => ! METHODS.has( name ) )
);

// Methods that change an array, and the PHP functions that do the same.
const ARRAY_CHANGES = new Map( [
	[ 'pop', 'array_pop' ],
	[ 'push', 'array_push' ],
	[ 'shift', 'array_shift' ],
] );

// Members of objects that only the editor uses, by the directory of the file.
const EDITOR_ONLY_KEYS = {
	// Block support definitions.
	'block-editor/src/hooks/': [ 'edit', 'isMatch', 'useBlockProps' ],
};

const ASSIGNMENTS = new Map( [
	[ K.EqualsToken, null ],
	[ K.PlusEqualsToken, K.PlusToken ],
	[ K.MinusEqualsToken, K.MinusToken ],
] );
const OPERATORS = new Map( [
	[ K.EqualsEqualsEqualsToken, 'is_same' ],
	[ K.LessThanToken, '<' ],
	[ K.LessThanEqualsToken, '<=' ],
	[ K.GreaterThanToken, '>' ],
	[ K.GreaterThanEqualsToken, '>=' ],
	[ K.MinusToken, '-' ],
	[ K.AsteriskToken, '*' ],
	[ K.SlashToken, '/' ],
] );

const snake = ( name ) => name.replace( /([a-z0-9])([A-Z])/g, '$1_$2' ).replace( /[^A-Za-z0-9]+/g, '_' ).toLowerCase();
const quote = ( string ) =>
	/[^\x20-\x7e]/.test( string )
		? '"' + JSON.stringify( string ).slice( 1, -1 ).replace( /\$/g, '\\$' ).replace( /\\u([0-9a-f]{4})/g, '\\u{$1}' ) + '"'
		: "'" + string.replace( /[\\']/g, '\\$&' ) + "'";
const key = ( name ) => `[${ quote( name ) }]`;
const indent = ( code ) => code.replace( /^(?=.)/gm, '\t' );

class Compiler {
	/**
	 * @param {string}   packagesDir The `gutenberg/packages` directory.
	 * @param {string[]} rootFiles   Files to start from.
	 */
	constructor( packagesDir, rootFiles ) {
		this.packagesDir = packagesDir;
		this.program = ts.createProgram( rootFiles, {
			allowJs: true,
			jsx: ts.JsxEmit.Preserve,
			module: ts.ModuleKind.Preserve,
			moduleResolution: ts.ModuleResolutionKind.Bundler,
			noLib: true,
			paths: { '@wordpress/*': [ path.join( packagesDir, '*/src' ) ] },
			resolveJsonModule: true,
			skipLibCheck: true,
			target: ts.ScriptTarget.ESNext,
			types: [],
		} );
		this.checker = this.program.getTypeChecker();
		this.names = new Map(); // Declaration → method name.
		this.methods = new Map(); // Method name → { code, calls } or { error }.
	}

	fail( node, message ) {
		const file = node.getSourceFile();
		const { line } = file.getLineAndCharacterOfPosition( node.getStart() );
		throw new Unsupported( `${ message } (${ this.relative( file ) }:${ line + 1 })` );
	}

	relative( file ) {
		return path.relative( this.packagesDir, file.fileName ).split( path.sep ).join( '/' );
	}

	getSourceFile( file ) {
		const sourceFile = this.program.getSourceFile( path.join( this.packagesDir, file ) );
		if ( ! sourceFile ) {
			throw new Unsupported( `${ file } does not exist` );
		}
		return sourceFile;
	}

	getExport( sourceFile, name ) {
		const symbol = this.checker
			.getExportsOfModule( this.checker.getSymbolAtLocation( sourceFile ) )
			.find( ( candidate ) => candidate.name === name );
		if ( ! symbol ) {
			throw new Unsupported( `${ this.relative( sourceFile ) } does not export ${ name }` );
		}
		return this.unalias( symbol );
	}

	unalias( symbol ) {
		return symbol.flags & ts.SymbolFlags.Alias ? this.checker.getAliasedSymbol( symbol ) : symbol;
	}

	// The symbol of the value that a name refers to, in the file that declares it.
	getSymbol( identifier ) {
		const symbol = this.getLocalSymbol( identifier );
		return symbol && this.unalias( symbol );
	}

	getLocalSymbol( identifier ) {
		return ts.isShorthandPropertyAssignment( identifier.parent )
			? this.checker.getShorthandAssignmentValueSymbol( identifier.parent )
			: this.checker.getSymbolAtLocation( identifier );
	}

	/**
	 * Compiles a declaration to a method, unless that happened before.
	 *
	 * @return {string} The method's name.
	 */
	compile( declaration, name ) {
		if ( this.names.has( declaration ) ) {
			return this.names.get( declaration );
		}

		const file = this.relative( declaration.getSourceFile() );
		const method = snake( `${ file.replace( '/src/', '/' ).replace( /(\/index)?\.\w+$/, '' ) }_${ name }` );
		if ( this.methods.has( method ) ) {
			this.fail( declaration, `Two declarations compile to ${ method }()` );
		}
		this.names.set( declaration, method );
		this.methods.set( method, {} );

		try {
			const scope = new Scope( this );
			const code = scope.method( method, declaration );
			this.methods.set( method, { code: `// packages/${ file }\n${ code }`, calls: scope.calls } );
		} catch ( error ) {
			if ( ! ( error instanceof Unsupported ) ) {
				throw error;
			}
			this.methods.set( method, { error: error.message } );
		}
		return method;
	}

	compileExport( file, name ) {
		const sourceFile = this.getSourceFile( file );
		return this.compile( this.getExport( sourceFile, name ).declarations[ 0 ], name );
	}

	/**
	 * Returns every method that a method needs to run, or throws.
	 */
	collect( method, collected = new Set() ) {
		if ( ! collected.has( method ) ) {
			const { error, calls } = this.methods.get( method );
			if ( error ) {
				throw new Unsupported( error );
			}
			collected.add( method );
			calls.forEach( ( call ) => this.collect( call, collected ) );
		}
		return collected;
	}

	/**
	 * Finds what a name refers to outside of the function that uses it.
	 *
	 * @return {Object} Either `{ native }` or `{ method, isFunction }`.
	 */
	resolve( identifier ) {
		const local = this.getLocalSymbol( identifier );
		if ( ! local ) {
			this.fail( identifier, `Unknown name ${ identifier.text }` );
		}

		const imported = local.declarations?.[ 0 ];
		const statement = imported && ts.findAncestor( imported, ts.isImportDeclaration );
		if ( statement ) {
			const exportName = ts.isImportSpecifier( imported ) ? ( imported.propertyName ?? imported.name ).text : 'default';
			const native = NATIVE_FUNCTIONS[ `${ statement.moduleSpecifier.text }#${ exportName }` ];
			if ( native ) {
				return { native };
			}
		}
		return this.resolveSymbol( this.unalias( local ), identifier );
	}

	resolveSymbol( symbol, node ) {
		// Leaves out types, overloads and packages without source files.
		const declaration = symbol.declarations?.find(
			( candidate ) =>
				( candidate.body ||
					candidate.initializer ||
					ts.isBindingElement( candidate ) ||
					ts.isExportAssignment( candidate ) ||
					isJson( candidate ) ) &&
				! candidate.getSourceFile().isDeclarationFile
		);
		if ( ! declaration ) {
			this.fail( node, `No source for ${ node.getText() }` );
		}
		const native = NATIVE_FUNCTIONS[ `${ this.relative( declaration.getSourceFile() ) }#${ symbol.name }` ];
		if ( native ) {
			return { native };
		}

		// const { name } = unlock( privateApis );
		if ( ts.isBindingElement( declaration ) ) {
			const { initializer } = declaration.parent.parent;
			if ( initializer && ts.isCallExpression( initializer ) && initializer.expression.getText() === 'unlock' ) {
				return this.resolveLocked( initializer.arguments[ 0 ], ( declaration.propertyName ?? declaration.name ).text );
			}
			if ( initializer && ts.isObjectBindingPattern( declaration.parent ) ) {
				return { method: this.compile( declaration, symbol.name ), isFunction: false };
			}
		}
		if ( isJson( declaration ) ) {
			return { method: this.compile( declaration, 'json' ), isFunction: false };
		}

		if ( ts.isFunctionDeclaration( declaration ) ) {
			return { method: this.compile( declaration, symbol.name ), isFunction: true };
		}
		if ( ts.isVariableDeclaration( declaration ) && declaration.initializer ) {
			const isFunction = isFunctionExpression( unwrap( declaration.initializer ) );
			return { method: this.compile( declaration, symbol.name ), isFunction };
		}
		if ( ts.isExportAssignment( declaration ) ) {
			return { method: this.compile( declaration, symbol.name ), isFunction: false };
		}
		this.fail( node, `Cannot compile the declaration of ${ node.getText() }` );
	}

	// Finds a member in the `lock( privateApis, { … } )` call next to the declaration of `privateApis`.
	resolveLocked( privateApis, name ) {
		const { declarations } = this.unalias( this.checker.getSymbolAtLocation( privateApis ) );
		for ( const statement of declarations[ 0 ].getSourceFile().statements ) {
			const call = ts.isExpressionStatement( statement ) && statement.expression;
			if ( call && ts.isCallExpression( call ) && call.expression.getText() === 'lock' ) {
				const member = call.arguments[ 1 ].properties.find( ( property ) => property.name?.getText() === name );
				if ( member ) {
					return this.resolve( ts.isPropertyAssignment( member ) ? member.initializer : member.name );
				}
			}
		}
		this.fail( privateApis, `No private API ${ name }` );
	}
}

const isJson = ( node ) => ts.isSourceFile( node ) && ts.isJsonSourceFile( node );
const isFunctionExpression = ( node ) => ts.isArrowFunction( node ) || ts.isFunctionExpression( node );

function unwrap( node ) {
	while (
		ts.isParenthesizedExpression( node ) ||
		ts.isAsExpression( node ) ||
		ts.isNonNullExpression( node ) ||
		ts.isSatisfiesExpression( node )
	) {
		node = node.expression;
	}
	return node;
}

/**
 * Compiles the code of one method.
 */
class Scope {
	constructor( compiler ) {
		this.compiler = compiler;
		this.calls = new Set();
		this.temporaries = 0;
		// The functions around the current node, with the outer variables that each one uses.
		this.functions = [];
	}

	fail( node, message = `Unsupported ${ K[ node.kind ] }` ) {
		this.compiler.fail( node, message );
	}

	temporary() {
		return `$_${ ++this.temporaries }`;
	}

	method( name, declaration ) {
		if ( ts.isBindingElement( declaration ) ) {
			return this.constant( name, this.bindingElement( declaration ) );
		}
		if ( isJson( declaration ) ) {
			return this.constant( name, this.expression( declaration.statements[ 0 ].expression ) );
		}
		const value = unwrap( declaration.initializer ?? declaration.expression ?? declaration );
		if ( ts.isFunctionDeclaration( value ) || isFunctionExpression( value ) ) {
			const { parameters, body } = this.function( value );
			return `protected static function ${ name }(${ parameters }) {\n${ indent( body ) }}`;
		}
		return this.constant( name, this.expression( value ) );
	}

	constant( name, value ) {
		return `protected static function ${ name }() {\n\tstatic $value = null;\n\treturn $value ??= ${ value };\n}`;
	}

	// const { name, ...rest } = value;
	bindingElement( node ) {
		const { elements, parent } = node.parent;
		const value = this.expression( parent.initializer );
		const getName = ( element ) => this.propertyName( element.propertyName ?? element.name );
		return node.dotDotDotToken
			? `self::omit( ${ value }, array( ${ elements.filter( ( element ) => element !== node ).map( getName ).join( ', ' ) } ) )`
			: `( ${ value }[${ getName( node ) }] ?? null )`;
	}

	/* Functions. */

	function( node ) {
		this.checkArgumentChanges( node );
		this.functions.push( { node, captured: new Set() } );

		let setup = '';
		const parameters = node.parameters
			.filter( ( { name } ) => name.text !== 'this' )
			.map( ( { name, initializer, dotDotDotToken } ) => {
				const variable = ts.isIdentifier( name ) ? `$${ name.text }` : this.temporary();
				if ( initializer ) {
					setup += `${ variable } ??= ${ this.expression( initializer ) };\n`;
				}
				if ( ! ts.isIdentifier( name ) ) {
					setup += this.destructure( name, variable );
				}
				return dotDotDotToken ? `...${ variable }` : `${ variable } = null`;
			} )
			.join( ', ' );
		const body = ts.isBlock( node.body )
			? node.body.statements.map( ( statement ) => this.statement( statement ) ).join( '' )
			: `return ${ this.expression( node.body ) };\n`;

		const { captured } = this.functions.pop();
		return { parameters: parameters && ` ${ parameters } `, body: setup + body, captured };
	}

	closure( node ) {
		const { parameters, body, captured } = this.function( node );
		const use = captured.size ? ` use ( ${ [ ...captured ].map( ( name ) => `&$${ name }` ).join( ', ' ) } )` : '';
		return `static function (${ parameters })${ use } {\n${ indent( body ) }}`;
	}

	/**
	 * Refuses functions that change an argument without returning it.
	 */
	checkArgumentChanges( node ) {
		const changed = new Set();
		const returned = new Set();
		const parameters = new Set( node.parameters.map( ( { name } ) => name.getText() ) );
		const visit = ( child ) => {
			if ( ts.isReturnStatement( child ) && child.expression ) {
				const value = unwrap( child.expression );
				returned.add( value.getText() );
				// `return { ...attributes, other }` also has the changes.
				if ( ts.isObjectLiteralExpression( value ) ) {
					value.properties.filter( ts.isSpreadAssignment ).forEach( ( { expression } ) => returned.add( expression.getText() ) );
				}
			}
			let target = null;
			if ( ts.isBinaryExpression( child ) && ASSIGNMENTS.has( child.operatorToken.kind ) ) {
				target = child.left;
			} else if ( ts.isDeleteExpression( child ) ) {
				target = child.expression;
			} else if ( ts.isCallExpression( child ) && ARRAY_CHANGES.has( child.expression.name?.text ) ) {
				target = child.expression;
			} else if ( ts.isCallExpression( child ) && child.expression.getText() === 'Object.assign' ) {
				target = child.arguments[ 0 ];
			}
			if ( target && ! ts.isIdentifier( unwrap( target ) ) ) {
				while ( unwrap( target ).expression ) {
					target = unwrap( target ).expression;
				}
				changed.add( target.getText() );
			}
			ts.forEachChild( child, visit );
		};
		visit( node.body );
		for ( const name of changed ) {
			if ( parameters.has( name ) && ! returned.has( name ) ) {
				this.fail( node, `The argument ${ name } is changed for the caller` );
			}
		}
	}

	/* Statements. */

	block( node ) {
		return ts.isBlock( node )
			? node.statements.map( ( statement ) => this.statement( statement ) ).join( '' )
			: this.statement( node );
	}

	statement( node ) {
		switch ( node.kind ) {
			case K.InterfaceDeclaration:
			case K.TypeAliasDeclaration:
			case K.EmptyStatement:
				return '';

			case K.Block:
				return this.block( node );

			case K.VariableStatement:
				return node.declarationList.declarations
					.map( ( { name, initializer } ) => this.assign( name, initializer ? this.expression( initializer ) : 'null' ) )
					.join( '' );

			case K.FunctionDeclaration:
				return `$${ node.name.text } = ${ this.closure( node ) };\n`;

			case K.ReturnStatement:
				return `return ${ node.expression ? this.expression( node.expression ) : 'null' };\n`;

			case K.IfStatement: {
				const otherwise = node.elseStatement ? ` else {\n${ indent( this.block( node.elseStatement ) ) }}` : '';
				return `if ( ${ this.condition( node.expression ) } ) {\n${ indent( this.block( node.thenStatement ) ) }}${ otherwise }\n`;
			}

			case K.ForOfStatement: {
				const item = this.temporary();
				const [ { name } ] = node.initializer.declarations;
				const body = this.assign( name, item ) + this.block( node.statement );
				return `foreach ( self::iterate( ${ this.expression( node.expression ) } ) as ${ item } ) {\n${ indent( body ) }}\n`;
			}

			case K.ForInStatement: {
				const [ { name } ] = node.initializer.declarations;
				const body = indent( this.block( node.statement ) );
				return `foreach ( self::object_keys( ${ this.expression( node.expression ) } ) as $${ name.text } ) {\n${ body }}\n`;
			}

			case K.ForStatement: {
				const { declarations } = node.initializer;
				const setup = declarations.map( ( { name, initializer } ) => `$${ name.text } = ${ this.expression( initializer ) }` );
				const head = `${ setup.join( ', ' ) }; ${ this.condition( node.condition ) }; ${ this.expression( node.incrementor ) }`;
				return `for ( ${ head } ) {\n${ indent( this.block( node.statement ) ) }}\n`;
			}

			case K.SwitchStatement: {
				const subject = this.temporary();
				const clauses = node.caseBlock.clauses.map( ( clause ) => {
					const label = clause.expression ? `case self::is_same( ${ subject }, ${ this.expression( clause.expression ) } )` : 'default';
					return `${ label }:\n${ indent( clause.statements.map( ( child ) => this.statement( child ) ).join( '' ) ) }`;
				} );
				return `${ subject } = ${ this.expression( node.expression ) };\nswitch ( true ) {\n${ indent( clauses.join( '' ) ) }}\n`;
			}

			case K.BreakStatement:
				return 'break;\n';

			case K.ContinueStatement: {
				const target = ts.findAncestor( node, ( parent ) => ts.isIterationStatement( parent, false ) || ts.isSwitchStatement( parent ) );
				return ts.isSwitchStatement( target ) ? 'continue 2;\n' : 'continue;\n';
			}

			case K.ExpressionStatement:
				return this.expressionStatement( unwrap( node.expression ) );
		}
		this.fail( node );
	}

	expressionStatement( node ) {
		if ( ts.isDeleteExpression( node ) ) {
			return `unset( ${ this.target( unwrap( node.expression ) ) } );\n`;
		}
		if ( ts.isCallExpression( node ) ) {
			const callee = unwrap( node.expression );
			if ( callee.getText() === 'Object.assign' ) {
				const target = this.target( unwrap( node.arguments[ 0 ] ) );
				const sources = node.arguments.slice( 1 ).map( ( source ) => `self::object( ${ this.expression( source ) } )` );
				return `${ target } = array_replace( ${ [ target, ...sources ].join( ', ' ) } );\n`;
			}
			if ( ts.isIdentifier( callee ) && ! this.isLocal( callee ) && ! this.compiler.resolve( callee ).native ) {
				this.fail( node, 'The result of a function is not used, so it must change something else' );
			}
		}
		return `${ this.expression( node ) };\n`;
	}

	assign( target, value ) {
		return ts.isIdentifier( target ) ? `$${ target.text } = ${ value };\n` : this.destructure( target, value );
	}

	destructure( pattern, value ) {
		let code = '';
		let source = value;
		if ( ! /^\$\w+$/.test( value ) ) {
			source = this.temporary();
			code += `${ source } = ${ value };\n`;
		}
		if ( ts.isArrayBindingPattern( pattern ) ) {
			code += `${ source } = self::iterate( ${ source } );\n`;
		}

		const used = [];
		pattern.elements.forEach( ( element, index ) => {
			if ( ts.isOmittedExpression( element ) ) {
				return;
			}
			if ( element.dotDotDotToken ) {
				const rest = ts.isArrayBindingPattern( pattern )
					? `array_slice( ${ source }, ${ index } )`
					: `self::omit( ${ source }, array( ${ used.join( ', ' ) } ) )`;
				code += this.assign( element.name, rest );
				return;
			}
			const name = ts.isArrayBindingPattern( pattern ) ? index : this.propertyName( element.propertyName ?? element.name );
			used.push( name );
			const fallback = element.initializer ? this.expression( element.initializer ) : 'null';
			code += this.assign( element.name, `${ source }[${ name }] ?? ${ fallback }` );
		} );
		return code;
	}

	/* Expressions. */

	// A PHP expression that is a boolean.
	condition( node ) {
		node = unwrap( node );
		if ( ts.isPrefixUnaryExpression( node ) && node.operator === K.ExclamationToken ) {
			return `! ${ this.condition( node.operand ) }`;
		}
		if ( ts.isBinaryExpression( node ) ) {
			const operator = { [ K.AmpersandAmpersandToken ]: '&&', [ K.BarBarToken ]: '||' }[ node.operatorToken.kind ];
			if ( operator ) {
				return `( ${ this.condition( node.left ) } ${ operator } ${ this.condition( node.right ) } )`;
			}
			if ( [ K.EqualsEqualsEqualsToken, K.ExclamationEqualsEqualsToken, K.InKeyword ].includes( node.operatorToken.kind ) ) {
				return this.expression( node );
			}
		}
		return `self::truthy( ${ this.expression( node ) } )`;
	}

	expression( node ) {
		node = unwrap( node );
		switch ( node.kind ) {
			case K.NullKeyword:
				return 'null';
			case K.TrueKeyword:
				return 'true';
			case K.FalseKeyword:
				return 'false';
			case K.NumericLiteral:
				return node.text;
			case K.StringLiteral:
			case K.NoSubstitutionTemplateLiteral:
				return quote( node.text );
			case K.RegularExpressionLiteral:
				return this.regularExpression( node );
			case K.Identifier:
				return this.identifier( node );
			case K.ArrowFunction:
			case K.FunctionExpression:
				return this.closure( node );
			case K.JsxElement:
			case K.JsxSelfClosingElement:
			case K.JsxFragment:
				return this.jsx( node );
			case K.CallExpression:
				return this.call( node );
			case K.BinaryExpression:
				return this.binary( node );
			case K.ObjectLiteralExpression:
				return this.object( node );
			case K.ArrayLiteralExpression:
				return this.array( node.elements );

			case K.TemplateExpression: {
				const parts = [ quote( node.head.text ) ];
				node.templateSpans.forEach( ( span ) => {
					parts.push( `self::string( ${ this.expression( span.expression ) } )`, quote( span.literal.text ) );
				} );
				return `( ${ parts.filter( ( part ) => part !== "''" ).join( ' . ' ) } )`;
			}

			case K.PropertyAccessExpression:
			case K.ElementAccessExpression: {
				if ( node.name?.text === 'length' ) {
					return `self::length( ${ this.expression( node.expression ) } )`;
				}
				const member = this.member( node );
				return member ? this.reference( member ) : `( ${ this.access( node ) } ?? null )`;
			}

			case K.ConditionalExpression: {
				const [ whenTrue, whenFalse ] = [ node.whenTrue, node.whenFalse ].map( ( branch ) => this.expression( branch ) );
				return `( ${ this.condition( node.condition ) } ? ${ whenTrue } : ${ whenFalse } )`;
			}

			case K.PrefixUnaryExpression: {
				if ( node.operator === K.ExclamationToken ) {
					return `( ${ this.condition( node ) } )`;
				}
				if ( node.operator === K.MinusToken ) {
					return `( -self::number( ${ this.expression( node.operand ) } ) )`;
				}
				break;
			}

			case K.PostfixUnaryExpression:
				return `${ this.target( node.operand ) }${ ts.tokenToString( node.operator ) }`;

			case K.TypeOfExpression:
				return `self::type_of( ${ this.expression( node.expression ) } )`;

			case K.NewExpression: {
				const args = ( node.arguments ?? [] ).map( ( argument ) => this.expression( argument ) );
				if ( node.expression.getText() === 'Set' ) {
					return `self::unique( ${ args.join( ', ' ) } )`;
				}
				if ( node.expression.getText() === 'RegExp' ) {
					return `self::reg_exp( ${ args.join( ', ' ) } )`;
				}
				const { native } = this.compiler.resolve( node.expression );
				if ( native ) {
					return `self::${ native }( ${ args.join( ', ' ) } )`;
				}
			}
		}
		this.fail( node );
	}

	regularExpression( node ) {
		const [ , source, flags ] = node.text.match( /^\/(.*)\/(\w*)$/s );
		const pattern = source.replace( /\\u([0-9a-f]{4})/gi, '\\x{$1}' ).replace( /~/g, '\\~' );
		return `array( 'regex' => ${ quote( `~${ pattern }~uD${ flags.replace( /[gu]/g, '' ) }` ) }, 'global' => ${ flags.includes( 'g' ) } )`;
	}

	// Whether a name is declared in the method that is being compiled.
	isLocal( identifier ) {
		const symbol = this.compiler.getLocalSymbol( identifier );
		const declaration = symbol?.valueDeclaration;
		const index = declaration
			? this.functions.findIndex( ( { node } ) => declaration.getStart() >= node.getStart() && declaration.end <= node.end && declaration !== node )
			: -1;
		if ( index === -1 || declaration.getSourceFile() !== this.functions[ 0 ].node.getSourceFile() ) {
			return false;
		}
		// Closures have to capture it, when the declaration is outside of them.
		this.functions.slice( index ).forEach( ( { node, captured } ) => {
			if ( declaration.getStart() < node.getStart() || declaration.end > node.end ) {
				captured.add( identifier.text );
			}
		} );
		return true;
	}

	identifier( node ) {
		if ( node.text === 'undefined' ) {
			return 'null';
		}
		if ( this.isLocal( node ) ) {
			return `$${ node.text }`;
		}
		if ( GLOBAL_FUNCTIONS.has( node.text ) ) {
			return `self::closure( '${ snake( node.text ) }' )`;
		}
		return this.reference( this.compiler.resolve( node ) );
	}

	// The PHP value for something that is declared outside of this method.
	reference( { native, method, isFunction } ) {
		if ( native ) {
			return `self::closure( '${ native }' )`;
		}
		this.calls.add( method );
		return isFunction ? `self::closure( '${ method }' )` : `self::${ method }()`;
	}

	member( node ) {
		const text = node.getText();
		if ( NATIVE_MEMBERS[ text ] ) {
			return { native: NATIVE_MEMBERS[ text ] };
		}
		if ( COMPILED_MEMBERS[ text ] ) {
			return { method: this.compiler.compileExport( ...COMPILED_MEMBERS[ text ] ), isFunction: true };
		}
		return null;
	}

	propertyName( name ) {
		if ( ts.isComputedPropertyName( name ) ) {
			return `self::string( ${ this.expression( name.expression ) } )`;
		}
		return quote( name.text );
	}

	// `$a['b']`, which is only defined when the member exists.
	access( node ) {
		node = unwrap( node );
		if ( ts.isPropertyAccessExpression( node ) && ! this.member( node ) ) {
			return this.access( node.expression ) + key( node.name.text );
		}
		if ( ts.isElementAccessExpression( node ) ) {
			const index = this.expression( node.argumentExpression );
			// The keys of objects are strings, also for values such as `undefined`.
			return `${ this.access( node.expression ) }[${ ts.isLiteralExpression( node.argumentExpression ) ? index : `self::string( ${ index } )` }]`;
		}
		return this.expression( node );
	}

	// Something that can be assigned to.
	target( node ) {
		node = unwrap( node );
		let root = node;
		while ( ts.isPropertyAccessExpression( root ) || ts.isElementAccessExpression( root ) ) {
			root = unwrap( root.expression );
		}
		if ( ! ts.isIdentifier( root ) || ! this.isLocal( root ) ) {
			this.fail( node, 'Assignment to something that is not a local variable' );
		}
		return this.access( node );
	}

	binary( node ) {
		const { left, right } = node;
		const operator = node.operatorToken.kind;

		if ( ASSIGNMENTS.has( operator ) ) {
			const combined = ASSIGNMENTS.get( operator );
			const value = combined ? this.operation( combined, this.expression( left ), this.expression( right ) ) : this.expression( right );
			return `${ this.target( left ) } = ${ value }`;
		}
		if ( operator === K.QuestionQuestionToken ) {
			return `( ${ this.expression( left ) } ?? ${ this.expression( right ) } )`;
		}
		if ( operator === K.BarBarToken || operator === K.AmpersandAmpersandToken ) {
			const value = this.temporary();
			const test = `self::truthy( ${ value } = ${ this.expression( left ) } )`;
			return operator === K.BarBarToken
				? `( ${ test } ? ${ value } : ${ this.expression( right ) } )`
				: `( ${ test } ? ${ this.expression( right ) } : ${ value } )`;
		}
		if ( operator === K.InKeyword ) {
			return `self::has_own_property( ${ this.expression( right ) }, ${ this.expression( left ) } )`;
		}
		if ( operator === K.ExclamationEqualsEqualsToken ) {
			return `! self::is_same( ${ this.expression( left ) }, ${ this.expression( right ) } )`;
		}
		return this.operation( operator, this.expression( left ), this.expression( right ) ) ?? this.fail( node, `Unsupported operator ${ node.operatorToken.getText() }` );
	}

	operation( operator, left, right ) {
		if ( operator === K.PlusToken ) {
			return `self::add( ${ left }, ${ right } )`;
		}
		if ( operator === K.EqualsEqualsEqualsToken ) {
			return `self::is_same( ${ left }, ${ right } )`;
		}
		const symbol = OPERATORS.get( operator );
		return symbol && `( self::number( ${ left } ) ${ symbol } self::number( ${ right } ) )`;
	}

	array( elements ) {
		return this.spread( elements, ( element ) => this.expression( element ), 'array_merge', ( value ) => `self::iterate( ${ value } )` );
	}

	object( node ) {
		const file = this.compiler.relative( node.getSourceFile() );
		const [ , skipped ] = Object.entries( EDITOR_ONLY_KEYS ).find( ( [ directory ] ) => file.startsWith( directory ) ) ?? [ null, [] ];
		const properties = node.properties.filter( ( { name } ) => ! skipped.includes( name?.text ) );
		return this.spread(
			properties,
			( property ) => {
				const name = this.propertyName( property.name );
				if ( ts.isShorthandPropertyAssignment( property ) ) {
					return `${ name } => ${ this.identifier( property.name ) }`;
				}
				if ( ts.isPropertyAssignment( property ) ) {
					return `${ name } => ${ this.expression( property.initializer ) }`;
				}
				if ( ts.isMethodDeclaration( property ) ) {
					return `${ name } => ${ this.closure( property ) }`;
				}
				this.fail( property );
			},
			'array_replace',
			( value ) => `self::object( ${ value } )`
		);
	}

	// Joins literals and `...spreads`.
	spread( elements, compile, join, cast ) {
		const parts = [];
		let literals = [];
		const flush = () => {
			if ( literals.length ) {
				parts.push( `array(\n${ indent( literals.map( ( literal ) => `${ literal },\n` ).join( '' ) ) })` );
				literals = [];
			}
		};
		elements.forEach( ( element ) => {
			if ( ts.isSpreadElement( element ) || ts.isSpreadAssignment( element ) || ts.isJsxSpreadAttribute( element ) ) {
				flush();
				parts.push( cast( this.expression( element.expression ) ) );
			} else {
				literals.push( compile( element ) );
			}
		} );
		flush();
		if ( parts.length < 2 ) {
			return parts[ 0 ] ?? 'array()';
		}
		return `${ join }( ${ parts.join( ', ' ) } )`;
	}

	call( node ) {
		const callee = unwrap( node.expression );
		const args = node.arguments.map( ( argument ) =>
			ts.isSpreadElement( argument )
				? `...self::iterate( ${ this.expression( argument.expression ) } )`
				: this.expression( argument )
		);
		const list = args.length ? `( ${ args.join( ', ' ) } )` : '()';
		// PHP can call a string. `self::call()` refuses that, because it may come from an attribute.
		const dynamic = () => `self::call( ${ [ this.expression( callee ), ...args ].join( ', ' ) } )`;

		if ( GLOBAL_FUNCTIONS.has( callee.getText() ) ) {
			return `self::${ snake( callee.getText() ) }${ list }`;
		}

		if ( ts.isPropertyAccessExpression( callee ) ) {
			const member = this.member( callee );
			if ( member ) {
				if ( member.method ) {
					this.calls.add( member.method );
				}
				return `self::${ member.native ?? member.method }${ list }`;
			}
			const name = callee.name.text;
			// `value.split( '|' ).pop()` only needs the last part.
			if ( name === 'pop' && ts.isCallExpression( unwrap( callee.expression ) ) ) {
				return `( self::slice( ${ this.expression( callee.expression ) }, -1 )[0] ?? null )`;
			}
			if ( ARRAY_CHANGES.has( name ) ) {
				return `${ ARRAY_CHANGES.get( name ) }( ${ [ this.target( callee.expression ), ...args ].join( ', ' ) } )`;
			}
			if ( METHODS.has( name ) ) {
				const call = ( subject ) => `self::${ snake( name ) }( ${ [ subject, ...args ].join( ', ' ) } )`;
				// In `a?.b().c()`, a missing `a` skips both calls.
				if ( ! ts.isOptionalChain( node ) ) {
					return call( this.expression( callee.expression ) );
				}
				const subject = this.temporary();
				return `( null === ( ${ subject } = ${ this.expression( callee.expression ) } ) ? null : ${ call( subject ) } )`;
			}
			if ( name === 'reverse' ) {
				const target = this.target( callee.expression );
				return `( ${ target } = array_reverse( ${ target } ) )`;
			}
			// Such as `Number.isSafeInteger()`. Otherwise, only the call would fail, and nobody would see it here.
			if ( UNSUPPORTED_METHODS.has( name ) || ( GLOBAL_FUNCTIONS.has( callee.expression.getText() ) && ! this.isLocal( callee.expression ) ) ) {
				this.fail( callee, `Unsupported method ${ name }()` );
			}
			return dynamic();
		}

		if ( ts.isIdentifier( callee ) && ! this.isLocal( callee ) ) {
			const resolved = this.compiler.resolve( callee );
			if ( resolved.native || resolved.isFunction ) {
				if ( resolved.method ) {
					this.calls.add( resolved.method );
				}
				return `self::${ resolved.native ?? resolved.method }${ list }`;
			}
		}
		return dynamic();
	}

	jsx( node ) {
		const opening = ts.isJsxElement( node ) ? node.openingElement : node;
		const children = ( node.children ?? [] )
			.map( ( child ) => {
				if ( ts.isJsxText( child ) ) {
					// JSX drops the whitespace around line breaks.
					const lines = child.text.split( /\r?\n/ );
					const text = lines
						.map( ( line, index ) => line.replace( index ? /^\s+/ : /^$/, '' ).replace( index < lines.length - 1 ? /\s+$/ : /^$/, '' ) )
						.filter( Boolean )
						.join( ' ' );
					return text && quote( text );
				}
				if ( ts.isJsxExpression( child ) ) {
					return child.expression && this.expression( child.expression );
				}
				return this.expression( child );
			} )
			.filter( Boolean );
		const childList = `array( ${ children.join( ', ' ) } )`;

		if ( ts.isJsxFragment( node ) ) {
			return childList;
		}

		const { tagName } = opening;
		const isIntrinsic = ts.isIdentifier( tagName ) && /^[a-z]/.test( tagName.text );
		const props = this.spread(
			opening.attributes.properties,
			( { name, initializer } ) => {
				let value = 'true';
				if ( initializer ) {
					value = this.expression( ts.isJsxExpression( initializer ) ? initializer.expression : initializer );
				}
				return `${ quote( name.getText() ) } => ${ value }`;
			},
			'array_replace',
			( value ) => `self::object( ${ value } )`
		);
		const type = isIntrinsic ? quote( tagName.text ) : this.expression( tagName );
		return `self::element( ${ [ type, props, ...( children.length ? [ childList ] : [] ) ].join( ', ' ) } )`;
	}
}

module.exports = { Compiler, Scope, Unsupported, unwrap };
