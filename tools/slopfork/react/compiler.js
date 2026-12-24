/**
 * Compiles a JavaScript module to PHP 8.4.
 *
 * The code runs on the classes in `src/wp-includes/react/src/JS/`, which define how values map:
 *
 * - `undefined` is PHP's `null`, and `null` is `Nil::Null`.
 * - Strings, booleans and numbers are the same in PHP. Whole numbers are integers.
 * - Everything else is an object: `Obj`, `Arr`, `Func` and so on.
 *
 * A module becomes a class. Its functions are static methods and its variables static properties,
 * so calling a function costs no more than in PHP code that was written by hand. Functions inside
 * of functions become closures.
 *
 * It expects one module as bundlers write it. Imports refer to modules that exist in PHP.
 */

const { createHash } = require( 'crypto' );
const acorn = require( 'acorn' );
const { findLazy, isMutator } = require( './lazy' );
const { analyze, isFunction, patternNames } = require( './scope' );

class Unsupported extends Error {}

/** Functions of global objects that are called directly. */
const NATIVE_CLASSES = { Math: 'MathApi', Object: 'ObjectApi', JSON: 'Json' };
const NATIVE_FUNCTIONS = {
	'Array.isArray': 'ArrayProto::isArray',
	'Array.from': 'ArrayProto::from',
	'Number.isInteger': 'NumberProto::isInteger',
	'Number.isNaN': 'NumberProto::isNaN',
	'Number.isFinite': 'NumberProto::isFinite',
	'String.fromCharCode': 'StringProto::fromCharCode',
};

/** Classes that have the exports of a module as static methods. */
const NATIVE_MODULES = {
	react: {
		class: '\\WordPress\\React\\Api\\React',
		functions: new Set(
			'Children cache cacheSignal cloneElement createContext createElement createRef forwardRef isValidElement lazy memo startTransition use useActionState useCallback useContext useDebugValue useDeferredValue useEffect useEffectEvent useId useImperativeHandle useInsertionEffect useLayoutEffect useMemo useOptimistic useReducer useRef useState useSyncExternalStore useTransition'
				.split( ' ' )
				.slice( 1 )
		),
	},
};

/** Hooks that never call their function on the server, and the position of the function. */
const EFFECTS = { __proto__: null, useEffect: 0, useImperativeHandle: 1, useInsertionEffect: 0, useLayoutEffect: 0 };

const STRING_METHODS = new Set( 'charAt concat padEnd padStart repeat replace replaceAll slice substr substring toLowerCase toString toUpperCase trim trimEnd trimStart'.split( ' ' ) );
const BOOLEAN_METHODS = new Set( [ 'endsWith', 'hasOwnProperty', 'includes', 'startsWith' ] );
const JSX_MODULES = [ 'react/jsx-runtime', 'react/jsx-dev-runtime' ];

const COMPARISONS = { '<': 'lt', '>': 'gt', '<=': 'le', '>=': 'ge' };
const ARITHMETIC = { '-': 'sub', '*': 'mul', '/': 'div', '%': 'mod', '**': 'pow' };
const BITWISE = new Set( [ '|', '&', '^', '<<', '>>', '>>>' ] );

const RESERVED_VARIABLES = new Set( [ 'this', 'GLOBALS', '_SERVER', '_GET', '_POST', '_FILES', '_COOKIE', '_SESSION', '_REQUEST', '_ENV' ] );
const INTERNAL_NAMES = {
	this: '_this',
	'new.target': '_target',
	arguments: '_arguments',
	'%class': '_class',
	'%parent': '_parent',
	'%proto': '_proto',
	'%fields': '_fields',
};
const RESERVED_METHODS = new Set( [ 'class', 'exports', 'init', '__construct', '__destruct', '__call', '__callstatic', '__get', '__set', '__isset', '__unset', '__sleep', '__wakeup', '__serialize', '__unserialize', '__tostring', '__invoke', '__set_state', '__clone', '__debuginfo' ] );

/** Writes a string for PHP, as UTF-8. Half of a surrogate pair becomes three bytes. */
function quote( string ) {
	if ( ! /[^\x20-\x7e\u00a0-\u2027\u202a-\ud7ff\ue000-\uffff]/.test( string.replace( /[\ud800-\udbff][\udc00-\udfff]/g, '' ) ) ) {
		return "'" + string.replace( /[\\']/g, '\\$&' ) + "'";
	}
	return (
		'"' +
		string.replace( /[\ud800-\udbff][\udc00-\udfff]|[^]/g, ( char ) => {
			if ( char.length === 2 ) {
				return char;
			}
			const code = char.charCodeAt( 0 );
			if ( code >= 0xd800 && code <= 0xdfff ) {
				return [ 0xe0 | ( code >> 12 ), 0x80 | ( ( code >> 6 ) & 0x3f ), 0x80 | ( code & 0x3f ) ].map( ( byte ) => `\\x${ byte.toString( 16 ) }` ).join( '' );
			}
			if ( code < 0x20 || code === 0x7f ) {
				return { 9: '\\t', 10: '\\n', 13: '\\r' }[ code ] ?? `\\x${ code.toString( 16 ).padStart( 2, '0' ) }`;
			}
			if ( char === '\u2028' || char === '\u2029' ) {
				return `\\u{${ code.toString( 16 ) }}`;
			}
			return /["\\$]/.test( char ) ? '\\' + char : char;
		} ) +
		'"'
	);
}

const number = ( value ) => {
	if ( Number.isNaN( value ) ) {
		return 'NAN';
	}
	if ( ! Number.isFinite( value ) ) {
		return value > 0 ? 'INF' : '-INF';
	}
	if ( Object.is( value, -0 ) ) {
		return '-0.0';
	}
	if ( Number.isSafeInteger( value ) ) {
		return String( value );
	}
	const text = String( value );
	return /[.e]/.test( text ) ? text : text + '.0';
};

const propertyKey = ( { key } ) => quote( String( key.name ?? key.value ) );

/** Returns whether it makes no difference when code runs that has this default value. */
const isConstant = ( node ) =>
	( node.type === 'Literal' && ! node.regex ) ||
	( node.type === 'UnaryExpression' && isConstant( node.argument ) ) ||
	( node.type === 'Identifier' && ( node.binding ? node.binding.isModule && ! node.binding.reassigned && node.binding.kind !== 'import' : node.name === 'undefined' ) ) ||
	( node.type === 'ArrayExpression' && ! node.elements.length ) ||
	( node.type === 'ObjectExpression' && ! node.properties.length ) ||
	( isFunction( node ) && ! node.id );

/** Returns whether a part of an object pattern only assigns a property to a variable. */
const isPlain = ( { type, computed, value } ) =>
	type === 'Property' && ! computed && ( value.type === 'AssignmentPattern' ? value.left.type === 'Identifier' && !! value.left.binding && isConstant( value.right ) : value.type === 'Identifier' && !! value.binding );

const indent = ( code ) => code.replace( /^(?=.)/gm, '\t' );

class Compiler {
	/**
	 * @param {string} source
	 * @param {Object} options
	 * @param {string} options.name
	 * @param {Object} options.links The compiled files that it imports, by the source of the import: the name of the `file`, and
	 *                               its `exports`, which is `exported` of its compiler. Without them, the names are read when they are used.
	 * @param {string[]} options.pure The variables from files that only declare something, and have no side effects.
	 */
	constructor( source, { name = 'module', links = {}, pure = [] } = {} ) {
		this.source = source;
		this.links = links;
		this.pure = new Set( pure );
		this.className = `Module_${ createHash( 'sha256' ).update( name ).update( source ).digest( 'hex' ).slice( 0, 16 ) }`;
		/** How other files get the exports. */
		this.exported = {};
		this.name = name;
		this.usedNames = new Set( [ '_', ...Object.values( INTERNAL_NAMES ) ] );
		this.usedMethods = new Set( RESERVED_METHODS );
		this.methods = [];
		this.statics = new Map();
		this.temporary = 0;
		this.privateId = 0;
		this.templates = 0;
		this.typing = new Set();
		this.assumptions = 0; // How many variables have a type that only one of their values is known to have.
	}

	fail( node, message ) {
		const { line, column } = acorn.getLineInfo( this.source, node.start );
		throw new Unsupported( `${ message } (${ this.name }:${ line }:${ column + 1 })` );
	}

	compile() {
		const annotated = new Set();
		const onComment = ( isBlock, text, start, end ) => /^\s*[@#]__PURE__\s*$/.test( text ) && annotated.add( end + this.source.slice( end ).search( /[^\s(]/ ) );
		const program = acorn.parse( this.source, { ecmaVersion: 'latest', sourceType: 'module', allowHashBang: true, onComment } );
		const module = analyze( program );
		findLazy( program, { annotated, pure: this.pure, linked: ( binding ) => this.linked( binding ) } );
		this.func = module;
		this.breakables = [];
		this.privates = [];

		for ( const binding of module.declared ) {
			if ( binding.isModule && binding.kind !== 'import' ) {
				this.statics.set( this.variableName( binding ), 'null' );
			}
		}

		// Functions exist before any other code runs.
		const hoisted = module.scope.functions.map( ( node ) => this.assignFunction( node ) ).join( '' );
		const body = program.body.map( ( node ) => this.statement( node ) ).join( '' );
		const exports = this.exports( program );
		const { className } = this;
		const imports = [ ...new Set( program.body.map( ( node ) => this.links[ node.source?.value ] ).filter( Boolean ) ) ].map( ( link ) => `${ this.load( link, 'run' ) };
` ).join( '' );
		const statics = [ ...this.statics ].map( ( [ name, value ] ) => `public static $${ name } = ${ value };\n` ).join( '' );

		return `<?php
// This file is generated. Do not edit it.

namespace WordPress\\React\\Compiled;

use WordPress\\React\\{Element, Modules};
use WordPress\\React\\JS\\{Accessor, Arr, ArrayProto, AsyncGen, BigInt, Func, Gen, Json, MathApi, Nil, NumberProto, Obj, ObjectApi, Promise, Realm, RegExp, Rt, StringProto, Sym};

${ imports && imports + '\n' }final class ${ className } {
${ indent( `${ statics }
public static function init(): void {
${ indent( `${ hoisted }${ body }` ) }}

public static function exports(): Obj {
	return new Obj( array( ${ exports } ) );
}
${ this.methods.join( '' ) }` ) }
}

${ className }::init();

return ${ className }::exports( ... );
`.replace( /[ \t]+$/gm, '' );
	}

	/** Returns the code that runs a linked file, if it did not run before. */
	load( { file }, method = 'load' ) {
		return `Modules::${ method }( __DIR__ . ${ quote( `/${ file }` ) } )`;
	}

	/** Returns the code for an export of another module. */
	import( source, name ) {
		const link = this.links[ source ];
		const module = link ? this.load( link ) : `Modules::get( ${ quote( source ) } )`;
		return name === '*' ? module : ( link?.exports?.[ name ].value ?? `${ module }->get( ${ quote( name ) } )` );
	}

	/** Returns what is known about an import from a linked file. */
	linked( binding ) {
		return binding?.kind === 'import' ? this.links[ binding.source ]?.exports?.[ binding.imported ] : null;
	}

	/** Lets other files use an export without looking it up. */
	export( name, binding ) {
		const outside = ( code ) => code?.replace( /\bself::/g, `${ this.className }::` );
		const value = this.read( binding );
		this.exported[ name ] = this.linked( binding ) ?? {
			value: outside( value ),
			method: outside( this.method( binding ) ),
			type: binding.reassigned || binding.kind === 'class' ? 'unknown' : this.bindingType( binding ),
			returns: this.returnType( binding ),
			isLive: binding.reassigned,
			isMutator: isMutator( binding, ( other ) => this.linked( other ) ),
		};
		return `${ quote( name ) } => ${ this.exported[ name ].isLive ? `new Accessor( new Func( static fn () => ${ value }, is_arrow: true ) )` : value }`;
	}

	exports( program ) {
		const exports = [];
		for ( const node of program.body ) {
			if ( node.type === 'ExportDefaultDeclaration' ) {
				this.exported.default = { value: `${ this.className }::$export_default` };
				exports.push( `'default' => self::$export_default` );
			} else if ( node.type === 'ExportNamedDeclaration' ) {
				if ( node.declaration ) {
					const ids = node.declaration.id ? [ node.declaration.id ] : node.declaration.declarations.flatMap( ( { id } ) => [ ...patternNames( id ) ] );
					ids.forEach( ( id ) => exports.push( this.export( id.name, program.scope.find( id.name ) ) ) );
				}
				for ( const { local, exported } of node.specifiers ) {
					const name = exported.name ?? exported.value;
					if ( node.source ) {
						const value = this.import( node.source.value, local.name ?? local.value );
						this.exported[ name ] = { value };
						exports.push( `${ quote( name ) } => ${ value }` );
					} else {
						exports.push( this.export( name, local.binding ) );
					}
				}
			} else if ( node.type === 'ExportAllDeclaration' ) {
				this.fail( node, '`export *` has to be resolved by the bundler' );
			}
		}
		return exports.join( ', ' );
	}

	// Names.

	unique( name, used, key = name ) {
		let result = name;
		for ( let index = 2; used.has( key === name ? result : result.toLowerCase() ); index++ ) {
			result = `${ name }_${ index }`;
		}
		used.add( key === name ? result : result.toLowerCase() );
		return result;
	}

	variableName( binding ) {
		if ( binding.alias ) {
			return this.variableName( binding.scope.bindings.get( binding.alias ) );
		}
		if ( ! binding.php ) {
			if ( INTERNAL_NAMES[ binding.name ] && binding.kind === 'internal' ) {
				binding.php = INTERNAL_NAMES[ binding.name ];
				if ( binding.name !== 'this' ) {
					// Classes can be nested, and an arrow function can use the outer one.
					binding.php = this.unique( binding.php + '_', this.usedNames );
				}
			} else {
				const clean = binding.name.replace( /\$/g, 'S_' ).replace( /[^\w\x80-\uffff]/g, '_' );
				binding.php = this.unique( RESERVED_VARIABLES.has( clean ) || /^_\d/.test( clean ) ? `${ clean }_` : clean, this.usedNames );
			}
		}
		return binding.php;
	}

	variable( binding ) {
		return binding.isModule ? `self::$${ this.variableName( binding ) }` : `$${ this.variableName( binding ) }`;
	}

	temp() {
		return `$_${ ++this.temporary }`;
	}

	/** Returns the code for the value of a variable. */
	read( binding ) {
		if ( binding.kind === 'import' ) {
			return this.import( binding.source, binding.imported );
		}
		if ( binding.isModule && binding.lazy ) {
			const node = binding.init ?? binding.node;
			const method = this.directMethod( binding );
			// A function is quick to create, so it needs no method for that.
			return method
				? `( ${ this.variable( binding ) } ??= ${ this.createFunction( `self::${ method }( ... )`, node, binding.name ) } )`
				: `( ${ this.variable( binding ) } ?? self::${ this.lazyMethod( binding ) }() )`;
		}
		return this.variable( binding );
	}

	/** Returns the method that creates a value when something reads it. */
	lazyMethod( binding ) {
		return ( binding.lazyMethod ??= this.unique( `${ this.variableName( binding ) }_value`, this.usedMethods, 'method' ) );
	}

	/** Assigns a variable of the module, or lets its value wait. */
	assign( binding, value ) {
		if ( ! binding.isModule || ! binding.lazy ) {
			return `${ this.variable( binding ) } = ${ value };\n`;
		}
		if ( ! this.directMethod( binding ) ) {
			this.methods.push( `\npublic static function ${ this.lazyMethod( binding ) }() {\n\treturn ${ this.variable( binding ) } = ${ indent( value ).trimStart() };\n}\n` );
		}
		return '';
	}

	/** Returns the method of a function that can be called directly. */
	directMethod( binding ) {
		if ( ! binding?.isModule || binding.reassigned || binding.kind === 'import' ) {
			return null;
		}
		const node = binding.kind === 'function' ? binding.node : binding.kind === 'const' ? binding.init : null;
		if ( ! node || ! isFunction( node ) || node.async || node.generator || node.ownName ) {
			return null;
		}
		return ( node.method ??= this.unique( this.variableName( binding ), this.usedMethods, 'method' ) );
	}

	/** Returns the code for that method. */
	method( binding ) {
		const name = this.directMethod( binding );
		return name ? `self::${ name }` : this.linked( binding )?.method;
	}

	// Types, as far as they are obvious: string, number, boolean, function, object, undefined, null, or unknown.

	type( node ) {
		switch ( node?.type ) {
			case 'Literal':
				return node.regex ? 'object' : node.bigint ? 'unknown' : node.value === null ? 'null' : typeof node.value;
			case 'TemplateLiteral':
				return 'string';
			case 'ObjectExpression':
			case 'ArrayExpression':
			case 'NewExpression':
				return 'object';
			case 'ArrowFunctionExpression':
			case 'FunctionExpression':
			case 'FunctionDeclaration':
			case 'ClassExpression':
				return 'function';
			case 'UnaryExpression':
				return { '!': 'boolean', typeof: 'string', void: 'undefined', delete: 'boolean' }[ node.operator ] ?? ( this.type( node.argument ) === 'number' || node.operator === '+' ? 'number' : 'unknown' );
			case 'UpdateExpression':
				return this.type( node.argument );
			case 'BinaryExpression': {
				if ( /^([!=]==?|[<>]=?|in|instanceof)$/.test( node.operator ) ) {
					return 'boolean';
				}
				const left = this.type( node.left );
				const right = this.type( node.right );
				if ( node.operator === '+' && ( left === 'string' || right === 'string' ) ) {
					return 'string';
				}
				return left === 'number' && right === 'number' ? 'number' : 'unknown';
			}
			case 'AssignmentExpression':
				if ( node.operator === '=' ) {
					return this.type( node.right );
				}
				if ( /^(\?\?|\|\||&&)=$/.test( node.operator ) ) {
					return this.merge( this.type( node.left ), this.type( node.right ) );
				}
				return this.type( { type: 'BinaryExpression', operator: node.operator.slice( 0, -1 ), left: node.left, right: node.right } );
			case 'LogicalExpression':
			case 'ConditionalExpression':
				return this.merge( this.type( node.left ?? node.consequent ), this.type( node.right ?? node.alternate ) );
			case 'SequenceExpression':
				return this.type( node.expressions.at( -1 ) );
			case 'CallExpression': {
				const { callee } = node;
				if ( callee.type === 'MemberExpression' && ! callee.computed && ! node.optional && ! callee.optional ) {
					const name = callee.property.name;
					if ( callee.object.type === 'Identifier' && ! callee.object.binding && callee.object.name === 'Math' ) {
						return 'number';
					}
					const type = this.type( callee.object );
					if ( type === 'string' ) {
						return STRING_METHODS.has( name ) ? 'string' : BOOLEAN_METHODS.has( name ) ? 'boolean' : 'unknown';
					}
				}
				if ( callee.type === 'Identifier' && ! callee.binding ) {
					return { String: 'string', Number: 'number', Boolean: 'boolean', parseInt: 'number', parseFloat: 'number', encodeURIComponent: 'string' }[ callee.name ] ?? 'unknown';
				}
				return callee.type === 'Identifier' ? this.returnType( callee.binding ) : 'unknown';
			}
			case 'Identifier': {
				const { binding } = node;
				if ( ! binding ) {
					return node.name === 'undefined' ? 'undefined' : 'unknown';
				}
				return this.bindingType( binding );
			}
		}
		return 'unknown';
	}

	merge( a, b ) {
		return a === b ? a : 'unknown';
	}

	bindingType( binding ) {
		if ( binding.kind === 'import' ) {
			return this.linked( binding )?.type ?? 'unknown';
		}
		if ( binding.type ) {
			return binding.type;
		}
		if ( ! [ 'const', 'let', 'var', 'function' ].includes( binding.kind ) || this.typing.has( binding ) || ! binding.writes.length ) {
			// Something that depends on itself keeps the type that the other values have.
			return ( this.typing.has( binding ) && binding.assumed ) || 'unknown';
		}
		// Hoisted code can see `undefined` before the first assignment.
		if ( binding.writes.some( ( value ) => ! value ) || ( binding.kind !== 'const' && binding.captors.length ) || binding.kind === 'var' ) {
			return ( binding.type = 'unknown' );
		}
		this.typing.add( binding );
		binding.assumed = this.typing.size > 40 ? 'unknown' : this.type( binding.writes[ 0 ] );
		this.assumptions += binding.writes.length > 1 ? 1 : 0;
		const type = binding.writes.map( ( value ) => this.type( value ) ).reduce( ( a, b ) => this.merge( a, b ) );
		this.assumptions -= binding.writes.length > 1 ? 1 : 0;
		this.typing.delete( binding );
		if ( this.typing.size === 0 ) {
			binding.type = type;
		}
		return type;
	}

	/** Returns the type of what a function returns. */
	returnType( binding ) {
		if ( ! this.directMethod( binding ) ) {
			return this.linked( binding )?.returns ?? 'unknown';
		}
		if ( binding.returns || this.assumptions ) {
			return binding.returns ?? 'unknown'; // An assumption can turn out to be wrong.
		}
		const node = binding.kind === 'function' ? binding.node : binding.init;
		const { body } = node;
		if ( body.type === 'BlockStatement' && ! [ 'ReturnStatement', 'ThrowStatement' ].includes( body.body.at( -1 )?.type ) ) {
			return ( binding.returns = 'unknown' );
		}
		binding.returns = 'unknown'; // For a function that calls itself.
		const values = body.type === 'BlockStatement' ? node.func.returns : [ body ];
		return ( binding.returns = values.length ? values.map( ( value ) => ( value ? this.type( value ) : 'undefined' ) ).reduce( this.merge ) : 'unknown' );
	}

	// Functions.

	/** Runs a function with the state for the code inside of another function. */
	inside( func, callback ) {
		const { func: outer, breakables } = this;
		this.func = func;
		this.breakables = [];
		const result = callback();
		this.func = outer;
		this.breakables = breakables;
		return result;
	}

	uses( func ) {
		const names = new Map();
		for ( const binding of func.captures ) {
			names.set( this.variableName( binding ), binding.alias ? binding.scope.bindings.get( binding.alias ).byReference : binding.byReference );
		}
		return names.size ? ` use ( ${ [ ...names ].map( ( [ name, reference ] ) => `${ reference ? '&' : '' }$${ name }` ).join( ', ' ) } )` : '';
	}

	/** Compiles parameters. Returns the list for PHP, and the code that has to run first. */
	params( node ) {
		const { func } = node;
		const list = [];
		let setup = func.usesArguments ? `$${ this.variableName( func.scope.bindings.get( 'arguments' ) ) } = new Arr( array_slice( func_get_args(), 1 ) );\n` : '';
		for ( const param of node.params ) {
			const target = param.type === 'AssignmentPattern' ? param.left : param;
			if ( param.type === 'RestElement' ) {
				const rest = param.argument.type === 'Identifier' ? this.variable( param.argument.binding ) : this.temp();
				list.push( `...${ rest }` );
				setup += `${ rest } = new Arr( ${ rest } );\n`;
				if ( param.argument.type !== 'Identifier' ) {
					setup += this.bindStatement( param.argument, rest );
				}
				continue;
			}
			const name = target.type === 'Identifier' ? this.variable( target.binding ) : this.temp();
			list.push( `${ name } = null` );
			if ( param !== target ) {
				setup += `${ name } ??= ${ this.expression( param.right ) };\n`;
			}
			if ( target.type !== 'Identifier' ) {
				setup += this.bindStatement( target, name );
			}
		}
		return { list, setup };
	}

	/** Compiles the statements in a function, with its hoisted functions and variables. */
	body( func, statements ) {
		const vars = func.declared.filter( ( binding ) => binding.kind === 'var' );
		return [
			vars.length ? `${ vars.map( ( binding ) => this.variable( binding ) ).join( ' = ' ) } = null;\n` : '',
			...func.scope.functions.map( ( node ) => this.assignFunction( node ) ),
			...statements.map( ( node ) => this.statement( node ) ),
		].join( '' );
	}

	/** Returns the parameters and the body of a function. */
	implementation( node ) {
		const { func } = node;
		return this.inside( func, () => {
			const { list, setup } = this.params( node );
			const self = func.kind === 'arrow' ? '$_' : `$${ this.variableName( func.scope.bindings.get( 'this' ) ) }`;
			const body = node.body.type === 'BlockStatement' ? this.body( func, node.body.body ) : `return ${ this.expression( node.body ) };\n`;
			return {
				params: [ `${ self } = null`, ...list ].join( ', ' ),
				setup,
				body: `${ node.generator && ! func.hasYield ? 'if ( false ) {\n\tyield;\n}\n' : '' }${ body }`,
			};
		} );
	}

	/** Returns the number of arguments that `length` reports. */
	arity( node ) {
		const index = node.params.findIndex( ( { type } ) => type === 'AssignmentPattern' || type === 'RestElement' );
		return index === -1 ? node.params.length : index;
	}

	closure( node ) {
		const { params, setup, body } = this.implementation( node );
		const { func } = node;
		if ( node.generator ) {
			if ( ! setup ) {
				return `static function ( ${ params } )${ this.uses( func ) } {\n${ indent( body ) }}`;
			}
			// The call evaluates the parameters, and the body runs later.
			const bindings = [ ...func.captures, ...[ ...func.scope.bindings.values() ].filter( ( { kind, name } ) => kind === 'param' || ( name === 'arguments' && func.usesArguments ) ) ];
			const names = new Set( [ '$_this', ...bindings.map( ( binding ) => `&$${ this.variableName( binding ) }` ) ] );
			const inner = `static function () use ( ${ [ ...names ].join( ', ' ) } ) {\n${ indent( body ) }}`;
			return `static function ( ${ params } )${ this.uses( func ) } {\n${ indent( `${ setup }return ( ${ inner } )();\n` ) }}`;
		}
		const closure = `static function ( ${ params } )${ this.uses( func ) } {\n${ indent( setup + body ) }}`;
		return node.async ? `Rt::${ func.hasAwait ? 'async' : 'sync' }( ${ closure } )` : closure;
	}

	createFunction( closure, node, name ) {
		return `new Func( ${ closure }, ${ quote( name ) }, ${ this.arity( node ) }${ node.func.kind === 'arrow' || node.func.kind === 'method' ? ', true' : '' } )`;
	}

	functionValue( node, name = node.id?.name ?? '' ) {
		const create = ( closure ) => {
			const special = node.generator ? ( node.async ? 'asyncGenerator' : 'generator' ) : node.async ? 'asyncFunction' : null;
			return special ? `Rt::${ special }( ${ closure }, ${ quote( name ) }, ${ this.arity( node ) } )` : this.createFunction( closure, node, name );
		};
		if ( node.method ) {
			// It is also a static method.
			const { params, setup, body } = this.implementation( node );
			this.methods.push( `\npublic static function ${ node.method }( ${ params } ) {\n${ indent( setup + body ) }}\n` );
			return create( `self::${ node.method }( ... )` );
		}
		if ( node.ownName?.captors.length ) {
			// It calls itself by its own name.
			const own = `$${ this.variableName( node.ownName ) }`;
			node.ownName.mode = true;
			return `[ ${ own } = &Rt::slot(), ${ own } = ${ create( this.closure( node ) ) } ][1]`;
		}
		return create( this.closure( node ) );
	}

	assignFunction( node ) {
		if ( ! node.id ) {
			return '';
		}
		this.directMethod( node.id.binding );
		return this.assign( node.id.binding, this.functionValue( node ) );
	}

	// Classes.

	classValue( node, name = node.id?.name ?? '' ) {
		const { func } = node;
		const id = ++this.privateId;
		const members = node.body.body;
		const names = new Map();
		for ( const { key } of members ) {
			if ( key?.type === 'PrivateIdentifier' ) {
				names.set( key.name, quote( `\0#${ key.name }:${ id }` ) );
			}
		}
		this.privates.push( names );

		const code = this.inside( func, () => {
			const internal = ( internalName ) => `$${ this.variableName( func.scope.bindings.get( internalName ) ) }`;
			const [ self, parent, proto, fields ] = [ '%class', '%parent', '%proto', '%fields' ].map( internal );
			const constructor = members.find( ( member ) => member.kind === 'constructor' );
			let result = `${ parent } = ${ node.superClass ? this.expression( node.superClass ) : 'null' };\n`;
			result += `${ self } = Rt::defineClass( ${ quote( name ) }, ${ constructor ? this.arity( constructor.value ) : 0 }, ${ parent }, ${ node.superClass ? 'true' : 'false' } );\n`;
			result += `${ proto } = ${ self }->props['prototype'];\n`;

			const key = ( member ) => {
				if ( member.key.type === 'PrivateIdentifier' ) {
					return names.get( member.key.name );
				}
				return member.computed ? `Rt::key( ${ this.expression( member.key ) } )` : quote( String( member.key.name ?? member.key.value ) );
			};
			const fieldKeys = [];
			let instance = '';
			let statics = '';
			for ( const member of members ) {
				if ( member === constructor ) {
					continue;
				}
				if ( member.static || member.type === 'StaticBlock' ) {
					( member.func ?? member.value.func ).isStatic = true;
				}
				if ( member.type === 'StaticBlock' ) {
					const block = this.inside( member.func, () => this.body( member.func, member.body ) );
					statics += `( static function ( $_this )${ this.uses( member.func ) } {\n${ indent( block ) }} )( ${ self } );\n`;
				} else if ( member.type === 'PropertyDefinition' ) {
					let memberKey = key( member );
					if ( member.computed ) {
						// Runs once, when the class is created.
						const variable = this.temp();
						result += `${ variable } = ${ memberKey };\n`;
						memberKey = variable;
						fieldKeys.push( variable );
					}
					const fieldName = member.computed ? '' : member.key.name ?? String( member.key.value );
					if ( member.static ) {
						const value = this.inside( member.func, () => ( member.value ? this.named( member.value, fieldName ) : 'null' ) );
						statics += `( static function ( $_this )${ this.uses( member.func ).replace( / \)$/, member.computed ? `, ${ memberKey } )` : ' )' ) || ( member.computed ? ` use ( ${ memberKey } )` : '' ) } {\n\t$_this->props[ ${ memberKey } ] = ${ value };\n} )( ${ self } );\n`;
					} else {
						const value = this.inside( node.fields, () => ( member.value ? this.named( member.value, fieldName ) : 'null' ) );
						instance += member.key.type === 'PrivateIdentifier' ? `$_this->props[ ${ memberKey } ] = ${ value };\n` : `$_this->define( ${ memberKey }, ${ value } );\n`;
					}
				} else {
					const isPrivate = member.key.type === 'PrivateIdentifier';
					const target = member.static ? self : proto;
					const value = this.functionValue( member.value, member.computed ? '' : `${ isPrivate ? '#' : '' }${ member.key.name ?? member.key.value }` );
					if ( isPrivate && ! member.static ) {
						// Every object has its private methods.
						const variable = this.temp();
						result += `${ variable } = ${ value };\n`;
						fieldKeys.push( variable );
						instance =
							( member.kind === 'method'
								? `Rt::privateMethod( $_this, ${ key( member ) }, ${ variable } );\n`
								: `Rt::accessor( $_this, ${ key( member ) }, ${ member.kind === 'get' ? `${ variable }, null` : `null, ${ variable }` } );\n` ) + instance;
					} else if ( member.kind === 'method' ) {
						result += `Rt::${ isPrivate ? 'privateMethod' : 'method' }( ${ target },${ key( member ) }, ${ value } );\n`;
					} else {
						result += `Rt::accessor( ${ target }, ${ key( member ) }, ${ member.kind === 'get' ? `${ value }, null` : `null, ${ value }` }, Obj::NOT_ENUMERABLE );\n`;
					}
				}
			}

			if ( instance ) {
				const keys = fieldKeys.join( ', ' );
				const uses = this.uses( node.fields );
				result += `${ fields } = static function ( $_this )${ keys ? ( uses ? uses.replace( / \)$/, `, ${ keys } )` ) : ` use ( ${ keys } )` ) : uses } {\n${ indent( instance ) }};\n`;
			} else {
				result += `${ fields } = null;\n`;
			}
			result += `${ self }->construct = ${ this.constructorValue( node, constructor?.value, { parent, fields } ) };\n`;
			return `${ result }${ statics }return ${ self };\n`;
		} );
		this.privates.pop();
		return `( static function ()${ this.uses( func ) } {\n${ indent( code ) }} )()`;
	}

	constructorValue( node, constructor, { parent, fields } ) {
		const derived = !! node.superClass;
		if ( ! constructor ) {
			const create = derived ? `Rt::construct( ${ parent }, $arguments, $target )` : 'new Obj( array(), Rt::targetPrototype( $target ) )';
			return `static function ( $target, ...$arguments ) use ( ${ parent }, ${ fields } ) {\n\t$_this = ${ create };\n\tif ( ${ fields } ) {\n\t\t${ fields }( $_this );\n\t}\n\treturn $_this;\n}`;
		}
		const { func } = constructor;
		return this.inside( func, () => {
			const { list, setup } = this.params( constructor );
			const target = `$${ this.variableName( func.scope.bindings.get( 'new.target' ) ) }`;
			const create = derived ? '$_this = null;\n' : `$_this = new Obj( array(), Rt::targetPrototype( ${ target } ) );\nif ( ${ fields } ) {\n\t${ fields }( $_this );\n}\n`;
			const body = this.body( func, constructor.body.body );
			return `static function ( ${ [ target, ...list ].join( ', ' ) } )${ this.uses( func ) } {\n${ indent( `${ create }${ setup }${ body }return $_this;\n` ) }}`;
		} );
	}

	privateKey( node ) {
		for ( let index = this.privates.length - 1; index >= 0; index-- ) {
			if ( this.privates[ index ].has( node.name ) ) {
				return this.privates[ index ].get( node.name );
			}
		}
		this.fail( node, `Private member #${ node.name } is not declared` );
	}

	// Patterns.

	/** Returns expressions that assign the parts of a value to a pattern. */
	bind( pattern, value ) {
		switch ( pattern.type ) {
			case 'Identifier':
				return [ pattern.binding ? `${ this.variable( pattern.binding ) } = ${ value }` : this.assignGlobal( pattern, value ) ];
			case 'MemberExpression':
				return [ this.assignMember( pattern, () => value ) ];
			case 'AssignmentPattern':
				return this.bind( pattern.left, `( ${ value } ) ?? ${ this.named( pattern.right, pattern.left.name ) }` );
			case 'ObjectPattern': {
				const source = this.temp();
				const keys = [];
				const hasRest = pattern.properties.at( -1 )?.type === 'RestElement';
				const named = hasRest ? pattern.properties.slice( 0, -1 ) : pattern.properties;
				if ( named.length > 1 && named.every( isPlain ) ) {
					const rest = () => this.bind( pattern.properties.at( -1 ).argument, `Rt::rest( ${ source }, array( ${ named.map( propertyKey ).join( ', ' ) } ) )` );
					return hasRest ? [ `${ source } = Rt::pattern( ${ value } )`, ...this.pick( named, source ), ...rest() ] : this.pick( named, value );
				}
				return [
					`${ source } = Rt::pattern( ${ value } )`,
					...pattern.properties.flatMap( ( property ) => {
						if ( property.type === 'RestElement' ) {
							return this.bind( property.argument, `Rt::rest( ${ source }, array( ${ keys.join( ', ' ) } ) )` );
						}
						let key = property.computed ? this.expression( property.key ) : propertyKey( property );
						const before = [];
						if ( property.computed && hasRest ) {
							const variable = this.temp();
							before.push( `${ variable } = Rt::key( ${ key } )` );
							key = variable;
						}
						keys.push( key );
						return [ ...before, ...this.bind( property.value, `Rt::get( ${ source }, ${ key } )` ) ];
					} ),
				];
			}
			case 'ArrayPattern': {
				const source = this.temp();
				const hasRest = pattern.elements.at( -1 )?.type === 'RestElement';
				return [
					`${ source } = ${ hasRest ? `Rt::list( ${ value } )` : `Rt::take( ${ value }, ${ pattern.elements.length } )` }`,
					...pattern.elements.flatMap( ( element, index ) => {
						if ( ! element ) {
							return [];
						}
						return element.type === 'RestElement'
							? this.bind( element.argument, `new Arr( array_slice( ${ source }, ${ index } ) )` )
							: this.bind( element, `${ source }[${ index }] ?? null` );
					} ),
				];
			}
		}
		this.fail( pattern, `Cannot assign to ${ pattern.type }` );
	}

	/** Reads several properties at once, for a pattern where the order of the parts makes no difference. */
	pick( properties, value ) {
		const targets = properties.map( ( property ) => property.value.left ?? property.value );
		return [
			`[ ${ targets.map( ( { binding } ) => this.variable( binding ) ).join( ', ' ) } ] = Rt::pick( ${ value }, array( ${ properties.map( propertyKey ).join( ', ' ) } ) )`,
			...properties.flatMap( ( property, index ) => ( property.value.right ? `${ this.variable( targets[ index ].binding ) } ??= ${ this.named( property.value.right, targets[ index ].name ) }` : [] ) ),
		];
	}

	bindStatement( pattern, value ) {
		return this.bind( pattern, value )
			.map( ( code ) => `${ code };\n` )
			.join( '' );
	}

	assignGlobal( node, value ) {
		return `Realm::assign( ${ quote( node.name ) }, ${ value } )`;
	}

	// Statements.

	/** Removes references to the variables of the last iteration. */
	renew( scope ) {
		const names = [ ...scope.bindings.values() ].filter( ( binding ) => binding.captors.length && binding.byReference && ! binding.isModule && ! [ 'var', 'internal' ].includes( binding.kind ) );
		return names.length && this.breakables.some( ( { loop } ) => loop ) ? `unset( ${ names.map( ( binding ) => this.variable( binding ) ).join( ', ' ) } );\n` : '';
	}

	block( node, breakable = null ) {
		if ( breakable ) {
			this.breakables.push( breakable );
		}
		let code;
		if ( node.type === 'BlockStatement' ) {
			code = this.renew( node.scope ) + node.scope.functions.map( ( item ) => this.assignFunction( item ) ).join( '' ) + node.body.map( ( item ) => this.statement( item ) ).join( '' );
		} else {
			code = this.statement( node );
		}
		if ( breakable ) {
			this.breakables.pop();
		}
		return `{\n${ indent( code ) }}`;
	}

	statement( node, label = null ) {
		switch ( node.type ) {
			case 'ExpressionStatement':
				return node.directive ? '' : this.expressionStatement( node.expression );
			case 'VariableDeclaration':
				return node.declarations.map( ( declarator ) => this.declarator( declarator, node.kind ) ).join( '' );
			case 'FunctionDeclaration':
			case 'EmptyStatement':
			case 'DebuggerStatement':
			case 'ImportDeclaration':
			case 'ExportAllDeclaration':
				return '';
			case 'ClassDeclaration':
				return node.id ? this.assign( node.id.binding, this.classValue( node ) ) : `self::$export_default = ${ this.classValue( node ) };\n`;
			case 'ExportNamedDeclaration':
				return node.declaration ? this.statement( node.declaration ) : '';
			case 'ExportDefaultDeclaration': {
				this.statics.set( 'export_default', 'null' );
				const { declaration } = node;
				if ( declaration.type === 'FunctionDeclaration' ) {
					return `self::$export_default = ${ declaration.id ? this.read( declaration.id.binding ) : this.functionValue( declaration, 'default' ) };\n`;
				}
				if ( declaration.type === 'ClassDeclaration' ) {
					return declaration.id
						? `${ this.statement( declaration ) }self::$export_default = ${ this.read( declaration.id.binding ) };\n`
						: `self::$export_default = ${ this.classValue( declaration, 'default' ) };\n`;
				}
				return `self::$export_default = ${ this.named( declaration, 'default' ) };\n`;
			}
			case 'ReturnStatement': {
				const value = node.argument ? this.expression( node.argument ) : 'null';
				if ( this.func.kind === 'constructor' ) {
					return node.argument ? `return Rt::constructed( ${ value }, $_this );\n` : 'return $_this;\n';
				}
				return `return ${ value };\n`;
			}
			case 'BlockStatement':
				if ( label ) {
					return `do ${ this.block( node, { label } ) } while ( false );\n`;
				}
				return this.block( node ).slice( 2, -1 ).replace( /^\t/gm, '' );
			case 'IfStatement': {
				let code = `if ( ${ this.condition( node.test ) } ) ${ this.block( node.consequent ) }`;
				if ( node.alternate ) {
					code += node.alternate.type === 'IfStatement' ? ` else${ this.statement( node.alternate ).trimEnd() }` : ` else ${ this.block( node.alternate ) }`;
				}
				return `${ code }\n`;
			}
			case 'WhileStatement':
				return `while ( ${ this.condition( node.test ) } ) ${ this.block( node.body, { loop: true, label } ) }\n`;
			case 'DoWhileStatement':
				return `do ${ this.block( node.body, { loop: true, label } ) } while ( ${ this.condition( node.test ) } );\n`;
			case 'ForStatement':
				return this.forStatement( node, label );
			case 'ForInStatement':
			case 'ForOfStatement':
				return this.forEach( node, label );
			case 'SwitchStatement':
				return this.switchStatement( node, label );
			case 'BreakStatement':
			case 'ContinueStatement':
				return this.jump( node );
			case 'LabeledStatement':
				if ( /^(For|While|DoWhile|Switch|Block|Labeled)/.test( node.body.type ) ) {
					return this.statement( node.body, [ ...( label ?? [] ), node.label.name ] );
				}
				return `do ${ this.block( node.body, { label: [ node.label.name ] } ) } while ( false );\n`;
			case 'ThrowStatement':
				return `throw Rt::throwable( ${ this.expression( node.argument ) } );\n`;
			case 'TryStatement': {
				let code = `try ${ this.block( node.block ) }`;
				if ( node.handler ) {
					const { param, body, scope } = node.handler;
					const error = this.temp();
					const setup = this.renew( scope ) + ( param ? this.bindStatement( param, `Rt::caught( ${ error } )` ) : `Rt::caught( ${ error } );\n` );
					code += ` catch ( \\Throwable ${ error } ) {\n${ indent( setup ) }${ this.block( body ).slice( 2 ) }`;
				}
				if ( node.finalizer ) {
					code += ` finally ${ this.block( node.finalizer, { isFinally: true } ) }`;
				}
				return `${ code }\n`;
			}
		}
		this.fail( node, `${ node.type } is not supported` );
	}

	/** Leaves out the value of an expression where nothing uses it. */
	expressionStatement( node ) {
		if ( node.type === 'SequenceExpression' ) {
			return node.expressions.map( ( item ) => this.expressionStatement( item ) ).join( '' );
		}
		if ( node.type === 'AssignmentExpression' && node.operator === '=' && /Pattern$/.test( node.left.type ) ) {
			return this.bindStatement( node.left, this.expression( node.right ) );
		}
		if ( node.type === 'LogicalExpression' && node.operator !== '??' ) {
			const test = this.condition( node.left );
			return `if ( ${ node.operator === '&&' ? test : `! ( ${ test } )` } ) {\n${ indent( this.expressionStatement( node.right ) ) }}\n`;
		}
		if ( node.type === 'ConditionalExpression' ) {
			return `if ( ${ this.condition( node.test ) } ) {\n${ indent( this.expressionStatement( node.consequent ) ) }} else {\n${ indent( this.expressionStatement( node.alternate ) ) }}\n`;
		}
		if ( node.type === 'UpdateExpression' ) {
			return `${ this.expression( { ...node, prefix: true } ) };\n`;
		}
		if ( node.type === 'Literal' || ( node.type === 'Identifier' && node.binding ) ) {
			return '';
		}
		return `${ this.expression( node ) };\n`;
	}

	declarator( { id, init }, kind ) {
		if ( ! init ) {
			// `var x;` keeps the value that it has.
			return kind === 'var' || id.binding.isModule ? '' : `${ this.variable( id.binding ) } = null;\n`;
		}
		if ( id.type === 'Identifier' ) {
			this.directMethod( id.binding );
			return this.assign( id.binding, this.named( init, id.name ) );
		}
		return this.bindStatement( id, this.expression( init ) );
	}

	/** Compiles a value, which gets a name if it is a function without one. */
	named( node, name ) {
		if ( isFunction( node ) && ! node.id ) {
			return this.functionValue( node, name );
		}
		if ( node.type === 'ClassExpression' && ! node.id ) {
			return this.classValue( node, name );
		}
		return this.expression( node );
	}

	forStatement( node, label ) {
		const captured = [ ...node.scope.bindings.values() ].filter( ( binding ) => binding.captors.length && binding.byReference );
		const init = ! node.init ? '' : node.init.type === 'VariableDeclaration' ? this.statement( node.init ) : this.expressionStatement( node.init );
		const test = node.test ? this.condition( node.test ) : '';
		const breakable = { loop: true, label };

		if ( captured.length ) {
			// Closures keep the variables of their iteration, so each one gets its own.
			const first = this.temp();
			const update = node.update ? this.expressionStatement( node.update ) : '';
			const copies = captured
				.map( ( binding ) => {
					const [ variable, copy ] = [ this.variable( binding ), this.temp() ];
					return `${ copy } = ${ variable };\nunset( ${ variable } );\n${ variable } = ${ copy };\n`;
				} )
				.join( '' );
			const start = `if ( ! ${ first } ) {\n${ indent( copies + update ) }}\n${ first } = false;\n${ test ? `if ( ! ( ${ test } ) ) {\n\tbreak;\n}\n` : '' }`;
			return `${ this.renew( node.scope ) }${ init }${ first } = true;\nwhile ( true ) {\n${ indent( start ) }${ this.block( node.body, breakable ).slice( 2 ) }\n`;
		}

		const updates = ! node.update ? [] : node.update.type === 'SequenceExpression' ? node.update.expressions : [ node.update ];
		const update = updates.map( ( item ) => this.expression( item.type === 'UpdateExpression' ? { ...item, prefix: true } : item ) ).join( ', ' );
		return `${ init }for ( ; ${ test }; ${ update } ) ${ this.block( node.body, breakable ) }\n`;
	}

	forEach( node, label ) {
		const source = this.expression( node.right );
		const body = this.source.slice( node.body.start, node.body.end );
		let iterable = `Rt::${ /\bdelete\b/.test( body ) ? 'forInLive' : 'forIn' }( ${ source } )`;
		if ( node.type === 'ForOfStatement' ) {
			// Only code that changes the array needs to see the changes. A function that the loop calls can do that, too.
			const mutates = /[\w\])]\s*(\?\.\s*)?[(`]|\bnew\b|\.\s*length\b/.test( body.replace( /\b(if|for|while|switch|return|typeof)\s*\(/g, '$1 ' ) );
			iterable = node.await ? `AsyncGen::iterate( ${ source } )` : `Rt::${ mutates ? 'iterate' : 'each' }( ${ source } )`;
		}
		const isDeclaration = node.left.type === 'VariableDeclaration';
		const target = isDeclaration ? node.left.declarations[ 0 ].id : node.left;
		const breakable = { loop: true, label };
		if ( target.type === 'Identifier' && target.binding && ! ( target.binding.captors.length && target.binding.byReference ) && ! target.binding.isModule ) {
			return `foreach ( ${ iterable } as ${ this.variable( target.binding ) } ) ${ this.block( node.body, breakable ) }\n`;
		}
		const item = this.temp();
		this.breakables.push( breakable );
		const setup = ( isDeclaration ? this.renew( node.scope ) : '' ) + this.bindStatement( target, item );
		this.breakables.pop();
		return `foreach ( ${ iterable } as ${ item } ) {\n${ indent( setup ) }${ this.block( node.body, breakable ).slice( 2 ) }\n`;
	}

	switchStatement( node, label ) {
		const value = this.temp();
		const discriminant = this.expression( node.discriminant );
		const type = this.type( node.discriminant );
		this.breakables.push( { isSwitch: true, label } );
		const functions = this.renew( node.scope ) + node.scope.functions.map( ( item ) => this.assignFunction( item ) ).join( '' );
		const cases = node.cases
			.map( ( { test, consequent } ) => {
				const head = test ? `case ${ this.equals( value, type, this.expression( test ), this.type( test ) ) }:` : 'default:';
				return `${ head }\n${ indent( consequent.map( ( item ) => this.statement( item ) ).join( '' ) ) }`;
			} )
			.join( '' );
		this.breakables.pop();
		return `${ value } = ${ discriminant };\n${ functions }switch ( true ) {\n${ indent( cases ) }}\n`;
	}

	jump( node ) {
		const isBreak = node.type === 'BreakStatement';
		let depth = 0;
		for ( let index = this.breakables.length - 1; index >= 0; index-- ) {
			const breakable = this.breakables[ index ];
			if ( breakable.isFinally ) {
				this.fail( node, 'Leaving a `finally` block is not supported' );
			}
			depth++;
			const matches = node.label ? breakable.label?.includes( node.label.name ) : breakable.loop || ( isBreak && breakable.isSwitch );
			if ( matches ) {
				return `${ isBreak ? 'break' : 'continue' }${ depth > 1 ? ` ${ depth }` : '' };\n`;
			}
		}
		this.fail( node, 'There is nothing to jump to' );
	}

	// Expressions.

	/** Compiles an expression to a condition. */
	condition( node ) {
		if ( node.type === 'LogicalExpression' && node.operator !== '??' ) {
			return `( ${ this.condition( node.left ) } ${ node.operator } ${ this.condition( node.right ) } )`;
		}
		if ( node.type === 'UnaryExpression' && node.operator === '!' ) {
			return `! ${ this.condition( node.argument ) }`;
		}
		const code = this.expression( node );
		switch ( this.type( node ) ) {
			case 'boolean':
				return `( ${ code } )`;
			case 'string':
				return `( '' !== ( ${ code } ) )`;
			case 'object':
			case 'function':
				return `( ( ${ code } ) !== null )`;
		}
		return `Rt::truthy( ${ code } )`;
	}

	equals( left, leftType, right, rightType ) {
		const exact = [ 'string', 'boolean', 'undefined', 'null', 'function', 'object' ];
		if ( exact.includes( leftType ) || exact.includes( rightType ) ) {
			return `( ${ left } ) === ( ${ right } )`;
		}
		return /^\d+$/.test( right ) && /^\$\w+$/.test( left ) ? `( ${ right } === ${ left } || ${ right }.0 === ${ left } )` : `Rt::same( ${ left }, ${ right } )`;
	}

	/** Compiles `typeof value === 'function'` and others that do not need the name of the type. */
	typeTest( left, right ) {
		const isKnown = left.type === 'UnaryExpression' && left.operator === 'typeof' && right.type === 'Literal' && ( left.argument.type !== 'Identifier' || left.argument.binding );
		const test = isKnown && { __proto__: null, boolean: '\\is_bool', function: 'Rt::callable', string: '\\is_string', undefined: 'null ===' }[ right.value ];
		return test ? ( test.endsWith( '=' ) ? `( ${ test } ( ${ this.expression( left.argument ) } ) )` : `${ test }( ${ this.expression( left.argument ) } )` ) : null;
	}

	string( node ) {
		const code = this.expression( node );
		return this.type( node ) === 'string' ? ( /^('[^']*'|\$\w+)$/.test( code ) ? code : `( ${ code } )` ) : `Rt::str( ${ code } )`;
	}

	args( list ) {
		const first = list.findIndex( ( { type } ) => type === 'SpreadElement' );
		return list.map( ( item, index ) => {
			if ( item.type === 'SpreadElement' ) {
				return `...Rt::list( ${ this.expression( item.argument ) } )`;
			}
			// In PHP, only other spreads can come after a spread.
			return first !== -1 && index > first ? `...array( ${ this.expression( item ) } )` : this.expression( item );
		} );
	}

	/** Returns the code for a property name. */
	key( node ) {
		if ( node.property.type === 'PrivateIdentifier' ) {
			return this.privateKey( node.property );
		}
		return node.computed ? this.expression( node.property ) : quote( node.property.name );
	}

	/** Returns the name of a global object, if code does not declare its own. */
	globalName( node ) {
		return node.type === 'Identifier' && ! node.binding ? node.name : null;
	}

	importOf( node ) {
		const { binding } = node.type === 'Identifier' ? node : {};
		return binding?.kind === 'import' ? binding : null;
	}

	/** Returns the native method that a function refers to. */
	nativeFunction( callee ) {
		let source, name;
		const imported = this.importOf( callee );
		if ( imported ) {
			( { source, imported: name } = imported );
		} else if ( callee.type === 'MemberExpression' && ! callee.computed && ! callee.optional ) {
			const object = this.importOf( callee.object );
			if ( object && [ '*', 'default' ].includes( object.imported ) ) {
				source = object.source;
				name = callee.property.name;
			}
		}
		const module = Object.hasOwn( NATIVE_MODULES, source ?? '' ) ? NATIVE_MODULES[ source ] : null;
		return module?.functions.has( name ) ? `${ module.class }::${ name }` : null;
	}

	call( node ) {
		const { callee } = node;
		const jsx = this.importOf( callee );
		if ( jsx && JSX_MODULES.includes( jsx.source ) && /^jsx/.test( jsx.imported ) ) {
			return this.element( node );
		}
		const effect = this.effect( callee );
		const list = node.arguments.map( ( item, index ) => ( index === effect && isFunction( item ) ? { type: 'Literal', value: null } : item ) );
		const args = this.args( list );
		const native = this.nativeFunction( callee );
		if ( native ) {
			return `${ native }( ${ [ 'null', ...args ].join( ', ' ) } )`;
		}

		if ( callee.type === 'Super' ) {
			const self = `$${ this.variableName( callee.self ) }`;
			const fields = `$${ this.variableName( callee.fields ) }`;
			const create = `Rt::construct( $${ this.variableName( callee.parentClass ) }, array( ${ args.join( ', ' ) } ), $${ this.variableName( callee.target ) } )`;
			return `[ ${ self } = ${ create }, ${ fields } ? ${ fields }( ${ self } ) : null, ${ self } ][2]`;
		}

		if ( callee.type === 'MemberExpression' ) {
			if ( callee.object.type === 'Super' ) {
				return `Rt::call( ${ [ this.expression( callee ), `$${ this.variableName( callee.object.self ) }`, ...args ].join( ', ' ) } )`;
			}
			const global = this.globalName( callee.object );
			if ( global && ! callee.computed ) {
				const name = callee.property.name;
				if ( Object.hasOwn( NATIVE_FUNCTIONS, `${ global }.${ name }` ) ) {
					return `${ NATIVE_FUNCTIONS[ `${ global }.${ name }` ] }( ${ [ 'null', ...args ].join( ', ' ) } )`;
				}
				if ( Object.hasOwn( NATIVE_CLASSES, global ) && /^[a-z]\w*$/.test( name ) && ! ( name in Object.prototype ) ) {
					return `${ NATIVE_CLASSES[ global ] }::${ name }( ${ [ 'null', ...args ].join( ', ' ) } )`;
				}
			}
			const object = this.expression( callee.object );
			if ( callee.property.type === 'PrivateIdentifier' ) {
				const self = this.temp();
				return `Rt::call( Rt::getPrivate( ${ self } = ${ object }, ${ this.key( callee ) } ), ${ [ self, ...args ].join( ', ' ) } )`;
			}
			return this.invoke( object, this.key( callee ), args );
		}

		if ( callee.type === 'Identifier' ) {
			const { binding } = callee;
			const method = this.method( binding );
			if ( method ) {
				return `${ method }( ${ [ 'null', ...args ].join( ', ' ) } )`;
			}
			if ( binding && this.bindingType( binding ) === 'function' && ! binding.reassigned && binding.kind !== 'class' ) {
				return `( ${ this.read( binding ) }->call )( ${ [ 'null', ...args ].join( ', ' ) } )`;
			}
			if ( ! binding && node.arguments.length === 1 && node.arguments[ 0 ].type !== 'SpreadElement' ) {
				if ( callee.name === 'String' ) {
					return `Rt::display( ${ args[ 0 ] } )`;
				}
				if ( callee.name === 'Boolean' ) {
					return `Rt::truthy( ${ args[ 0 ] } )`;
				}
			}
		}
		if ( callee.type === 'ChainExpression' && callee.expression.type === 'MemberExpression' ) {
			// `( a?.b )()` has `a` as `this`, but does not stop when it is missing.
			const self = this.temp();
			return `Rt::call( ${ [ `[ ${ self } = null, ${ this.chain( callee.expression, ( code ) => code, self ) } ][1]`, self, ...args ].join( ', ' ) } )`;
		}
		return this.callValue( this.expression( callee ), 'null', args );
	}

	/** Returns the variable that code reads, which has a value after that, or null for other code. */
	variableIn( code ) {
		const [ , variable, lazy ] = code.match( /^(?:((?:\w+::)?\$\w+)|\( (\w+::\$\w+) \?\? \w+::\w+\(\) \))$/ ) ?? [];
		return variable ?? lazy ?? null;
	}

	/** Calls a function. Without `Rt::call()` for the usual case, because PHP would create an array of the arguments. */
	callValue( value, self, args ) {
		const variable = this.variableIn( value );
		return variable ? `( ${ value } instanceof Func ? ${ variable }->call : Rt::callee( ${ variable } ) )( ${ [ self, ...args ].join( ', ' ) } )` : `Rt::call( ${ [ value, self, ...args ].join( ', ' ) } )`;
	}

	/** Calls a method, in the same way. */
	invoke( object, key, args ) {
		const variable = this.variableIn( object );
		return variable ? `Rt::methodOf( ${ object }, ${ key } )( ${ [ variable, ...args ].join( ', ' ) } )` : `Rt::invoke( ${ [ object, key, ...args ].join( ', ' ) } )`;
	}

	/** Returns the position of the function that a hook does not call on the server, or -1. */
	effect( callee, depth = 0 ) {
		const native = this.nativeFunction( callee );
		if ( native ) {
			return EFFECTS[ native.split( '::' )[ 1 ] ] ?? -1;
		}
		switch ( callee.type ) {
			case 'MemberExpression': {
				// Libraries copy the exports of React to use hooks that older versions do not have.
				const { init } = callee.object.binding ?? {};
				const original = init?.type === 'ObjectExpression' && init.properties.length === 1 ? init.properties[ 0 ].argument : null;
				return original ? this.effect( { ...callee, object: original }, depth ) : -1;
			}
			case 'ConditionalExpression':
				return this.effect( callee.consequent, depth ) === 0 && this.effect( callee.alternate, depth ) === 0 ? 0 : -1;
			case 'LogicalExpression':
				return callee.operator === '??' ? this.effect( callee.left, depth ) : -1;
			case 'ArrowFunctionExpression':
				return callee.body.type === 'BlockStatement' && ! callee.body.body.length && callee.params.every( ( { type } ) => type === 'Identifier' ) ? 0 : -1;
			case 'Identifier':
				return callee.binding?.init && depth < 5 ? this.effect( callee.binding.init, depth + 1 ) : -1;
		}
		return -1;
	}

	/** Compiles `jsx( type, props, key )`. */
	element( node ) {
		const [ type, props, key ] = node.arguments;
		const simple = props?.type === 'ObjectExpression' && props.properties.every( ( property ) => property.type === 'Property' && ! property.computed && property.kind === 'init' );
		const values = props?.type === 'ObjectExpression' ? this.props( props ) : `Rt::merge( ${ props ? this.expression( props ) : 'null' } )`;
		const args = [ this.expression( type ), values ];
		if ( key ) {
			args.push( this.type( key ) === 'string' ? this.expression( key ) : `Element::key( ${ this.expression( key ) } )` );
		}
		return `${ simple ? 'new Element' : 'Element::jsx' }( ${ args.join( ', ' ) } )`;
	}

	/** Compiles the properties of an object literal to a PHP array. */
	props( node ) {
		const parts = [ [] ];
		const accessors = new Map();
		let spread = false;
		for ( const property of node.properties ) {
			if ( property.type === 'SpreadElement' ) {
				spread = true;
				parts.push( this.expression( property.argument ), [] );
				continue;
			}
			const name = property.computed ? null : String( property.key.name ?? property.key.value );
			const key = name === null ? `Rt::key( ${ this.expression( property.key ) } )` : quote( name );
			if ( property.kind === 'init' ) {
				const value = property.method ? this.functionValue( property.value, name ?? '' ) : this.named( property.value, name ?? '' );
				parts.at( -1 ).push( `${ key } => ${ value }` );
				continue;
			}
			const accessor = accessors.get( key ) ?? {};
			accessor[ property.kind ] = this.functionValue( property.value, name ?? '' );
			if ( accessors.has( key ) ) {
				accessor.write();
				continue;
			}
			accessors.set( key, accessor );
			const list = parts.at( -1 );
			const index = list.length;
			accessor.write = () => {
				list[ index ] = `${ key } => new Accessor( ${ accessor.get ?? 'null' }, ${ accessor.set ?? 'null' } )`;
			};
			accessor.write();
		}
		const code = ( part ) => {
			if ( typeof part === 'string' ) {
				return part;
			}
			const line = part.join( ', ' );
			return ! part.length ? 'array()' : line.length > 100 || line.includes( '\n' ) ? `array(\n${ indent( part.map( ( item ) => `${ item },\n` ).join( '' ) ) })` : `array( ${ line } )`;
		};
		if ( ! spread ) {
			return code( parts[ 0 ] );
		}
		return `Rt::merge( ${ parts.filter( ( part ) => typeof part === 'string' || part.length ).map( code ).join( ', ' ) } )`;
	}

	/**
	 * Compiles an assignment to a property.
	 *
	 * @param {Object}   node
	 * @param {Function} value     Gets code that reads the current value, and returns code for the new one.
	 * @param {boolean=} isLogical Whether it only sometimes assigns. Then `value` also gets a function that returns code for that.
	 */
	assignMember( node, value, isLogical ) {
		if ( node.object.type === 'Super' ) {
			const store = ( code ) => `Rt::set( $${ this.variableName( node.object.self ) }, ${ this.key( node ) }, ${ code } )`;
			return isLogical ? `( ${ value( this.expression( node ), store ) } )` : store( value( this.expression( node ) ) );
		}
		const isPrivate = node.property.type === 'PrivateIdentifier';
		const [ get, set ] = isPrivate ? [ 'Rt::getPrivate', 'Rt::setPrivate' ] : [ 'Rt::get', 'Rt::set' ];
		if ( value.length === 0 ) {
			return `${ set }( ${ this.expression( node.object ) }, ${ this.key( node ) }, ${ value() } )`;
		}
		const object = this.temp();
		let key = this.key( node );
		let first = key;
		if ( node.computed ) {
			const variable = this.temp();
			first = `${ variable } = Rt::key( ${ key } )`;
			key = variable;
		}
		if ( isLogical ) {
			const read = `${ get }( ${ object } = ${ this.expression( node.object ) }, ${ first } )`;
			return `( ${ value( read, ( code ) => `${ set }( ${ object }, ${ key }, ${ code } )` ) } )`;
		}
		return `${ set }( ${ object } = ${ this.expression( node.object ) }, ${ first }, ${ value( `${ get }( ${ object }, ${ key } )` ) } )`;
	}

	/** Compiles `+`, `-` and `*` of two numbers. Whole numbers above 2^53 become floats, like all numbers of JavaScript. */
	calculate( operator, left, right ) {
		// Counting to 2^53 would take years.
		if ( operator !== '*' && /^(\$\w+ \d{1,9}|\d{1,9} \$\w+)$/.test( `${ left } ${ right }` ) ) {
			return `( ${ left } ${ operator } ${ right } )`;
		}
		const result = this.temp();
		if ( operator !== '*' ) {
			return `( ( ${ result } = ${ left } ${ operator } ${ right } ) <= 9007199254740992 && ${ result } >= -9007199254740992 ? ${ result } : (float) ${ result } )`;
		}
		const [ a, b ] = [ left, right ].map( ( code ) => ( /^\$?\w+$/.test( code ) ? [ code, code ] : ( ( variable ) => [ `( ${ variable } = ${ code } )`, variable ] )( this.temp() ) ) );
		// The product can also be -0.
		return `( ( ${ result } = ${ a[ 0 ] } * ${ b[ 0 ] } ) && ${ result } <= 9007199254740992 && ${ result } >= -9007199254740992 ? ${ result } : Rt::mul( ${ a[ 1 ] }, ${ b[ 1 ] } ) )`;
	}

	/** Compiles `left operator right` for code whose types are known. */
	binary( operator, left, leftType, right, rightType ) {
		const numbers = leftType === 'number' && rightType === 'number';
		if ( numbers && '+-*'.includes( operator ) ) {
			return this.calculate( operator, left, right );
		}
		if ( operator === '+' ) {
			const primitive = [ 'string', 'number', 'boolean', 'undefined', 'null' ];
			if ( ( leftType === 'string' || rightType === 'string' ) && primitive.includes( leftType ) && primitive.includes( rightType ) ) {
				const text = ( code, type ) => ( type === 'string' ? code : `Rt::str( ${ code } )` );
				return `( ${ text( left, leftType ) } . ${ text( right, rightType ) } )`;
			}
			return `Rt::add( ${ left }, ${ right } )`;
		}
		if ( operator in ARITHMETIC ) {
			return `Rt::${ ARITHMETIC[ operator ] }( ${ left }, ${ right } )`;
		}
		if ( BITWISE.has( operator ) ) {
			return `Rt::bit( '${ operator }', ${ left }, ${ right } )`;
		}
		if ( operator in COMPARISONS ) {
			return numbers ? `( ${ left } ${ operator } ${ right } )` : `Rt::${ COMPARISONS[ operator ] }( ${ left }, ${ right } )`;
		}
	}

	assignment( node ) {
		const { left, right, operator } = node;
		if ( operator === '=' ) {
			if ( /Pattern$/.test( left.type ) ) {
				const value = this.temp();
				return this.sequence( [ `${ value } = ${ this.expression( right ) }`, ...this.bind( left, value ), value ] );
			}
			const value = this.named( right, left.name );
			return left.type === 'Identifier' ? `( ${ this.bind( left, value )[ 0 ] } )` : this.assignMember( left, () => value );
		}

		const binaryOperator = operator.slice( 0, -1 );
		const logical = [ '??', '||', '&&' ].includes( binaryOperator );
		const combine = ( current, store = ( code ) => code ) => {
			const value = store( logical ? this.named( right, left.name ) : this.expression( right ) );
			if ( binaryOperator === '??' ) {
				return `Rt::nn( ${ current } ) ?? ${ value }`;
			}
			if ( logical ) {
				const variable = this.temp();
				return `( Rt::truthy( ${ variable } = ${ current } ) ? ${ binaryOperator === '||' ? `${ variable } : ${ value }` : `${ value } : ${ variable }` } )`;
			}
			return this.binary( binaryOperator, current, this.type( left ), value, this.type( right ) );
		};
		if ( left.type === 'Identifier' ) {
			return `( ${ this.bind( left, combine( this.expression( left ) ) )[ 0 ] } )`;
		}
		return this.assignMember( left, combine, logical );
	}

	update( node ) {
		const { argument, operator, prefix } = node;
		const change = operator === '++' ? 1 : -1;
		const isVariable = argument.type === 'Identifier';
		if ( isVariable && argument.binding && this.type( argument ) === 'number' ) {
			const variable = this.expression( argument );
			return prefix ? `${ operator }${ variable }` : `${ variable }${ operator }`;
		}
		const old = this.temp();
		const increase = ( current ) => `Rt::increase( ${ prefix ? current : `${ old } = Rt::numeric( ${ current } )` }, ${ change } )`;
		const code = isVariable ? `( ${ this.bind( argument, increase( this.expression( argument ) ) )[ 0 ] } )` : this.assignMember( argument, increase );
		return prefix ? code : this.sequence( [ code, old ] );
	}

	sequence( codes ) {
		return `[ ${ codes.join( ', ' ) } ][${ codes.length - 1 }]`;
	}

	isChain( node ) {
		return ( node.type === 'MemberExpression' && ( node.optional || this.isChain( node.object ) ) ) || ( node.type === 'CallExpression' && ( node.optional || this.isChain( node.callee ) ) );
	}

	/**
	 * Compiles `a?.b.c`, which is `undefined` as a whole when `a` is missing.
	 *
	 * @param {Object}   node
	 * @param {Function} wrap Gets the code for the value, and returns the code that uses it.
	 * @param {string=}  self The variable that gets the object of the last property.
	 * @param {Function} read Returns the code for the last property of an object.
	 */
	chain( node, wrap, self, read = ( member, object ) => this.member( member, object ) ) {
		if ( ! this.isChain( node ) ) {
			return wrap( this.expression( node ) );
		}
		const guard = ( optional, code, use ) => {
			if ( ! optional ) {
				return use( code );
			}
			const variable = this.temp();
			return `( null === ( ${ variable } = Rt::nn( ${ code } ) ) ? null : ${ use( variable ) } )`;
		};
		if ( node.type === 'MemberExpression' ) {
			return this.chain( node.object, ( object ) => guard( node.optional, object, ( value ) => wrap( read( node, self ? `${ self } = ${ value }` : value ) ) ) );
		}
		const { callee } = node;
		if ( callee.type === 'MemberExpression' && callee.object.type !== 'Super' ) {
			return this.chain( callee.object, ( object ) =>
				guard( callee.optional, object, ( value ) => {
					if ( ! node.optional && callee.property.type !== 'PrivateIdentifier' ) {
						return wrap( this.invoke( value, this.key( callee ), this.args( node.arguments ) ) );
					}
					const self = this.temp();
					return guard( node.optional, this.member( callee, `${ self } = ${ value }` ), ( method ) => wrap( this.callValue( method, self, this.args( node.arguments ) ) ) );
				} )
			);
		}
		if ( callee.type === 'ChainExpression' && callee.expression.type === 'MemberExpression' ) {
			const self = this.temp();
			const method = this.chain( callee.expression, ( code ) => code, self );
			return guard( node.optional, method, ( value ) => wrap( `Rt::call( ${ [ value, self, ...this.args( node.arguments ) ].join( ', ' ) } )` ) );
		}
		return this.chain( callee, ( code ) => guard( node.optional, code, ( value ) => wrap( this.callValue( value, 'null', this.args( node.arguments ) ) ) ) );
	}

	/** Compiles reading a property of a value. */
	member( node, object ) {
		return `${ node.property.type === 'PrivateIdentifier' ? 'Rt::getPrivate' : 'Rt::get' }( ${ object }, ${ this.key( node ) } )`;
	}

	expression( node ) {
		switch ( node.type ) {
			case 'Literal':
				if ( node.regex ) {
					return `new RegExp( ${ quote( node.regex.pattern ) }, ${ quote( node.regex.flags ) } )`;
				}
				if ( node.bigint ) {
					return `new BigInt( ${ quote( BigInt( node.bigint ).toString() ) } )`;
				}
				return node.value === null ? 'Nil::Null' : typeof node.value === 'string' ? quote( node.value ) : typeof node.value === 'number' ? number( node.value ) : String( node.value );

			case 'TemplateLiteral': {
				const parts = [];
				node.quasis.forEach( ( { value }, index ) => {
					if ( value.cooked !== '' ) {
						parts.push( quote( value.cooked ) );
					}
					if ( node.expressions[ index ] ) {
						parts.push( this.string( node.expressions[ index ] ) );
					}
				} );
				return parts.length === 0 ? "''" : parts.length === 1 ? parts[ 0 ] : `( ${ parts.join( ' . ' ) } )`;
			}

			case 'TaggedTemplateExpression': {
				const name = `template_${ ++this.templates }`;
				this.statics.set( name, 'null' );
				const { quasis, expressions } = node.quasi;
				const cooked = quasis.map( ( { value } ) => ( value.cooked === null || value.cooked === undefined ? 'null' : quote( value.cooked ) ) );
				const template = `self::$${ name } ??= Rt::template( array( ${ cooked.join( ', ' ) } ), array( ${ quasis.map( ( { value } ) => quote( value.raw ) ).join( ', ' ) } ) )`;
				const args = [ template, ...expressions.map( ( item ) => this.expression( item ) ) ];
				if ( node.tag.type === 'MemberExpression' ) {
					return `Rt::invoke( ${ [ this.expression( node.tag.object ), this.key( node.tag ), ...args ].join( ', ' ) } )`;
				}
				return `Rt::call( ${ [ this.expression( node.tag ), 'null', ...args ].join( ', ' ) } )`;
			}

			case 'Identifier':
				if ( node.binding ) {
					return this.read( node.binding );
				}
				if ( node.name === 'undefined' ) {
					return 'null';
				}
				return { NaN: 'NAN', Infinity: 'INF' }[ node.name ] ?? `Realm::read( ${ quote( node.name ) } )`;

			case 'ThisExpression':
				return node.binding ? `$${ this.variableName( node.binding ) }` : 'null';

			case 'MetaProperty':
				return node.meta.name === 'new' ? ( node.binding ? this.variable( node.binding ) : 'null' ) : "Realm::global( 'import.meta' )";

			case 'ArrayExpression':
				if ( node.elements.includes( null ) && ! node.elements.some( ( item ) => item?.type === 'SpreadElement' ) ) {
					const items = node.elements.flatMap( ( item, index ) => ( item ? `${ index } => ${ this.expression( item ) }` : [] ) );
					return `Arr::sparse( array( ${ items.join( ', ' ) } ), ${ node.elements.length } )`;
				}
				return node.elements.length ? `new Arr( array( ${ node.elements.map( ( item ) => ( item ? this.args( [ item ] )[ 0 ] : 'null' ) ).join( ', ' ) } ) )` : 'new Arr()';

			case 'ObjectExpression': {
				const proto = node.properties.find( ( property ) => property.type === 'Property' && ! property.computed && ! property.shorthand && ! property.method && ( property.key.name ?? property.key.value ) === '__proto__' );
				if ( proto ) {
					const props = this.props( { ...node, properties: node.properties.filter( ( property ) => property !== proto ) } );
					return `ObjectApi::setPrototypeOf( null, new Obj( ${ props } ), ${ this.expression( proto.value ) } )`;
				}
				const home = node.scope.bindings.get( '%proto' );
				if ( home.captors.length ) {
					home.mode = true;
					const [ variable, props ] = [ `$${ this.variableName( home ) }`, this.props( node ) ];
					return `[ ${ variable } = &Rt::slot(), ${ variable } = new Obj( ${ props } ) ][1]`;
				}
				return node.properties.length ? `new Obj( ${ this.props( node ) } )` : 'new Obj()';
			}

			case 'FunctionExpression':
			case 'ArrowFunctionExpression':
				return this.functionValue( node );

			case 'ClassExpression':
				return this.classValue( node );

			case 'MemberExpression': {
				if ( node.object.type === 'Super' ) {
					return `Rt::superGet( ${ this.superHome( node.object ) }, ${ this.key( node ) }, $${ this.variableName( node.object.self ) } )`;
				}
				if ( this.isChain( node ) ) {
					return this.chain( node, ( code ) => code );
				}
				const imported = this.importOf( node.object );
				if ( imported && imported.imported === 'default' && imported.source in NATIVE_MODULES && ! node.computed ) {
					return `Modules::get( ${ quote( imported.source ) } )->get( ${ this.key( node ) } )`;
				}
				return this.member( node, this.expression( node.object ) );
			}

			case 'ChainExpression':
				return this.chain( node.expression, ( code ) => code );

			case 'CallExpression':
				return this.call( node );

			case 'NewExpression':
				return `Rt::construct( ${ this.expression( node.callee ) }${ node.arguments.length ? `, array( ${ this.args( node.arguments ).join( ', ' ) } )` : '' } )`;

			case 'ImportExpression':
				return this.links[ node.source.value ] ? `Modules::import( static fn (): Obj => ${ this.load( this.links[ node.source.value ] ) } )` : `Modules::import( ${ this.expression( node.source ) } )`;

			case 'UnaryExpression':
				return this.unary( node );

			case 'BinaryExpression': {
				const { left, right, operator } = node;
				if ( operator === 'in' ) {
					return left.type === 'PrivateIdentifier'
						? `Rt::hasPrivate( ${ this.expression( right ) }, ${ this.privateKey( left ) } )`
						: `Rt::in( ${ this.expression( left ) }, ${ this.expression( right ) } )`;
				}
				if ( operator === 'instanceof' ) {
					return `Rt::instanceof( ${ this.expression( left ) }, ${ this.expression( right ) } )`;
				}
				const typeTest = /^[!=]==?$/.test( operator ) && this.typeTest( left, right );
				if ( typeTest ) {
					return operator[ 0 ] === '!' ? `! ${ typeTest }` : typeTest;
				}
				const [ a, b ] = [ this.expression( left ), this.expression( right ) ];
				const [ aType, bType ] = [ this.type( left ), this.type( right ) ];
				if ( /^[!=]==?$/.test( operator ) ) {
					const isNullish = ( type ) => type === 'null' || type === 'undefined';
					let code;
					if ( operator.length === 3 ) {
						code = this.equals( a, aType, b, bType );
					} else if ( isNullish( bType ) || isNullish( aType ) ) {
						code = `null === Rt::nn( ${ isNullish( bType ) ? a : b } )`;
					} else {
						code = `Rt::loose( ${ a }, ${ b } )`;
					}
					return operator[ 0 ] === '!' ? `! ( ${ code } )` : `( ${ code } )`;
				}
				return this.binary( operator, a, aType, b, bType );
			}

			case 'LogicalExpression': {
				const { left, right, operator } = node;
				if ( operator === '??' ) {
					return `( Rt::nn( ${ this.expression( left ) } ) ?? ${ this.expression( right ) } )`;
				}
				const type = this.type( left );
				if ( type === 'boolean' && this.type( right ) === 'boolean' ) {
					return `( ${ this.expression( left ) } ${ operator } ${ this.expression( right ) } )`;
				}
				const isSimple = left.type === 'Identifier' && left.binding && left.binding.kind !== 'import';
				const variable = isSimple ? this.expression( left ) : this.temp();
				const value = isSimple ? variable : `${ variable } = ${ this.expression( left ) }`;
				const test = type === 'boolean' ? value : `Rt::truthy( ${ value } )`;
				return operator === '&&' ? `( ( ${ test } ) ? ${ this.expression( right ) } : ${ variable } )` : `( ( ${ test } ) ? ${ variable } : ${ this.expression( right ) } )`;
			}

			case 'ConditionalExpression':
				return `( ${ this.condition( node.test ) } ? ${ this.expression( node.consequent ) } : ${ this.expression( node.alternate ) } )`;

			case 'AssignmentExpression':
				return this.assignment( node );

			case 'UpdateExpression':
				return this.update( node );

			case 'SequenceExpression':
				return this.sequence( node.expressions.map( ( item ) => this.expression( item ) ) );

			case 'AwaitExpression':
				return `Promise::await( ${ this.expression( node.argument ) } )`;

			case 'YieldExpression':
				if ( node.delegate ) {
					return `( yield from ${ this.func.node.async ? 'AsyncGen' : 'Gen' }::delegate( ${ this.expression( node.argument ) } ) )`;
				}
				return `( yield ${ node.argument ? this.expression( node.argument ) : 'null' } )`;
		}
		this.fail( node, `${ node.type } is not supported` );
	}

	superHome( node ) {
		let { func } = node;
		while ( func?.kind === 'arrow' ) {
			func = func.parent;
		}
		if ( ! node.proto ) {
			this.fail( node, '`super` is only supported in methods' );
		}
		return `$${ this.variableName( func.isStatic ? node.ctor : node.proto ) }`;
	}

	unary( node ) {
		const { operator, argument } = node;
		switch ( operator ) {
			case '!':
				return `! ${ this.condition( argument ) }`;
			case '-':
				if ( argument.type === 'Literal' && typeof argument.value === 'number' ) {
					return number( -argument.value );
				}
				return `Rt::neg( ${ this.expression( argument ) } )`;
			case '+':
				return this.type( argument ) === 'number' ? this.expression( argument ) : `Rt::num( ${ this.expression( argument ) } )`;
			case '~':
				return `Rt::not( ${ this.expression( argument ) } )`;
			case 'void':
				return argument.type === 'Literal' ? 'null' : `[ ${ this.expression( argument ) }, null ][1]`;
			case 'typeof':
				if ( argument.type === 'Identifier' && ! argument.binding && argument.name !== 'undefined' ) {
					return `Rt::typeof( Realm::has( ${ quote( argument.name ) } ) ? Realm::global( ${ quote( argument.name ) } ) : null )`;
				}
				return `Rt::typeof( ${ this.expression( argument ) } )`;
			case 'delete':
				if ( argument.type === 'MemberExpression' ) {
					return `Rt::delete( ${ this.expression( argument.object ) }, ${ this.key( argument ) } )`;
				}
				if ( argument.type === 'ChainExpression' && argument.expression.type === 'MemberExpression' ) {
					return `( ${ this.chain( argument.expression, ( code ) => code, null, ( node, object ) => `Rt::delete( ${ object }, ${ this.key( node ) } )` ) } ?? true )`;
				}
				return argument.type === 'Identifier' ? 'true' : `[ ${ this.expression( argument ) }, true ][1]`;
		}
	}
}

/**
 * Compiles the files of a bundle that import each other.
 *
 * Those that others import come first, so that they can use the exports without looking them up.
 *
 * @param {Array}  files What rolldown generated.
 * @param {string} name  What makes the names of the classes different from those of other bundles.
 * @return {Object[]} The name and the code of each PHP file.
 */
function compileFiles( files, name ) {
	const links = Object.fromEntries( files.map( ( { fileName } ) => [ `./${ fileName }`, { file: fileName.replace( /js$/, 'php' ) } ] ) );
	const results = new Map();
	const compile = ( { fileName, code, imports, pure } ) => {
		const link = links[ `./${ fileName }` ];
		if ( ! results.has( link ) ) {
			results.set( link, null );
			files.filter( ( other ) => imports.includes( other.fileName ) ).forEach( compile );
			const compiler = new Compiler( code, { name: `${ name }/${ fileName }`, links, pure } );
			results.set( link, { file: link.file, code: compiler.compile() } );
			link.exports = compiler.exported;
		}
	};
	files.forEach( compile );
	return [ ...results.values() ];
}

module.exports = { Compiler, Unsupported, compileFiles };
