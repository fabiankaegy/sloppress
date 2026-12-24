/**
 * Finds the constants of a module that can wait until something reads them.
 *
 * A page uses few of the components in a library, but PHP starts from nothing for each request. So creating all of them
 * can take longer than rendering the page.
 */

const acorn = require( 'acorn' );
const { isFunction } = require( './scope' );

/** Functions of React that only create something. */
const REACT = new Set( [ 'createContext', 'createElement', 'forwardRef', 'jsx', 'jsxs', 'lazy', 'memo' ] );
const REACT_MODULES = new Set( [ 'react', 'react/jsx-runtime', '@wordpress/element' ] );

/** Returns the parts of a node that are nodes. */
const children = ( node ) =>
	Object.entries( node )
		.filter( ( [ key ] ) => key !== 'binding' && key !== 'func' && key !== 'scope' && key !== 'ownName' )
		.flatMap( ( [ , value ] ) => value )
		.filter( ( value ) => typeof value?.type === 'string' );

/** Returns the variable of the module that an expression such as `a.b.c` starts with. */
function moduleRoot( node ) {
	while ( node.type === 'MemberExpression' ) {
		node = node.object;
	}
	return node.binding?.isModule ? node.binding : null;
}

/** Methods that change their object. */
const MUTATORS = new Set( [ 'add', 'clear', 'delete', 'push', 'register', 'set', 'splice', 'unshift' ] );
/** Functions of `Object` that change their first argument. */
const OBJECT_MUTATORS = new Set( [ 'assign', 'defineProperties', 'defineProperty', 'setPrototypeOf' ] );

/** Returns whether an expression or a statement changes something of the module, itself or with the functions that it calls. */
function changesModule( node, linked ) {
	if ( /^(Assignment|Update)Expression$/.test( node.type ) && moduleRoot( node.left ?? node.argument ) ) {
		return true;
	}
	if ( node.type === 'CallExpression' || node.type === 'NewExpression' ) {
		const { callee } = node;
		if ( callee.type === 'MemberExpression' && ! callee.computed ) {
			if ( MUTATORS.has( callee.property.name ) && moduleRoot( callee.object ) ) {
				return true;
			}
			if ( callee.object.name === 'Object' && OBJECT_MUTATORS.has( callee.property.name ) && node.arguments[ 0 ] && moduleRoot( node.arguments[ 0 ] ) ) {
				return true;
			}
		}
		// Some functions remember what they warned about.
		if ( callee.binding && ! callee.name.startsWith( 'warn' ) && isMutator( callee.binding, linked ) ) {
			return true;
		}
	}
	// Functions run later, unless they are called here or a method such as `map()` calls them.
	const calls = node.type === 'CallExpression' && node.callee.type === 'MemberExpression';
	return children( node ).some( ( child ) => ( ! isFunction( child ) || calls || child === node.callee ) && changesModule( child, linked ) );
}

/** Returns whether calling a function changes something of its module, such as a registry. */
function isMutator( binding, linked ) {
	if ( binding.kind === 'import' ) {
		return linked( binding )?.isMutator ?? false;
	}
	if ( ! binding.isModule ) {
		return false;
	}
	if ( binding.isMutator === undefined ) {
		binding.isMutator = false; // For a function that calls itself.
		const node = binding.kind === 'function' || binding.kind === 'class' ? binding.node : binding.init;
		if ( node?.body?.type === 'ClassBody' ) {
			// What `new` runs. Other methods run later.
			const parts = node.body.body.map( ( { type, kind, value } ) => ( kind === 'constructor' ? value.body : type === 'PropertyDefinition' && value ) );
			binding.isMutator = changesModule( node, linked ) || parts.some( ( part ) => part && changesModule( part, linked ) ) || ( !! node.superClass?.binding && isMutator( node.superClass.binding, linked ) );
		} else {
			binding.isMutator = !! node && isFunction( node ) && changesModule( node, linked );
		}
	}
	return binding.isMutator;
}

const statementsOf = ( program ) => program.body.map( ( node ) => ( /^Export(Named|Default)Declaration$/.test( node.type ) && node.declaration ? node.declaration : node ) );

/** Returns the names of the variables in the code of a file, if it does nothing else than declaring them. */
function findDeclared( code ) {
	const statements = statementsOf( acorn.parse( code, { ecmaVersion: 'latest', sourceType: 'module' } ) );
	const isDeclaring = statements.every(
		( { type, directive, expression } ) =>
			/Declaration$/.test( type ) ||
			directive ||
			// The name of a component. Reading the component for that creates it.
			( expression?.type === 'AssignmentExpression' && expression.left.property?.name === 'displayName' && expression.right.type === 'Literal' )
	);
	return isDeclaring ? statements.flatMap( ( { id, declarations = [ { id } ] } ) => declarations.map( ( declarator ) => declarator.id?.name ).filter( Boolean ) ) : [];
}

/**
 * Sets `lazy` for the variables that can wait.
 *
 * @param {Object}      program
 * @param {Object}      options
 * @param {Set<number>} options.annotated Where the calls start that have a comment that says that they have no side effects.
 * @param {Set<string>} options.pure      The names that `createPureFinder()` found.
 * @param {Function}    options.linked    Returns what is known about an import.
 */
function findLazy( program, { annotated, pure, linked } ) {
	/** Returns whether a variable always has the same value. */
	const isConstant = ( binding ) => !! binding?.isModule && ! binding.reassigned && ! linked( binding )?.isLive;

	/** The name of a function of React. */
	const reactName = ( callee ) => {
		const { binding } = callee.type === 'MemberExpression' ? callee.object : callee;
		if ( binding?.kind !== 'import' || ! REACT_MODULES.has( binding.source ) ) {
			return null;
		}
		return callee.type === 'MemberExpression' ? callee.property.name : binding.imported;
	};

	/** Returns whether creating a value reads nothing that can change, and changes nothing. */
	const isPlain = ( node ) => {
		switch ( node?.type ) {
			case undefined:
			case 'Literal':
			case 'FunctionExpression':
			case 'ArrowFunctionExpression':
				return true;
			case 'Identifier':
				return node.binding ? isConstant( node.binding ) : [ 'undefined', 'NaN', 'Infinity' ].includes( node.name );
			case 'MemberExpression':
				return ! node.computed && node.object.binding?.kind === 'import';
			case 'TemplateLiteral':
				return ! node.expressions.length;
			case 'UnaryExpression':
				return node.argument.type === 'Literal';
			case 'ArrayExpression':
				return node.elements.every( ( element ) => ! element || isPlain( element ) );
			case 'ObjectExpression':
				return node.properties.every( ( { type, computed, value } ) => type === 'Property' && ! computed && isPlain( value ) );
			case 'NewExpression':
			case 'CallExpression': {
				const { callee } = node;
				// Rolldown adds the comment to some more, for example `new Map()`.
				return ( annotated.has( node.start ) || ( node.type === 'CallExpression' && REACT.has( reactName( callee ) ) ) ) && node.arguments.every( isPlain );
			}
		}
		return false;
	};

	/** Returns whether code in a file without side effects depends on when it runs. */
	const dependsOnTime = ( node, isCalled = false ) => {
		if ( isFunction( node ) && ! isCalled ) {
			return false;
		}
		if ( /^(Await|Yield)Expression$/.test( node.type ) || ( node.type === 'Identifier' && node.binding?.isModule && ! isConstant( node.binding ) ) ) {
			return true;
		}
		return children( node ).some( ( child ) => dependsOnTime( child, isCalled || ( node.type === 'CallExpression' && child === node.callee && isFunction( child ) ) ) );
	};

	// What nothing reads could be there for what it does.
	const read = new Set();
	const findReads = ( node ) => {
		if ( node.type === 'Identifier' ) {
			read.add( node.binding );
		}
		( /^(VariableDeclarator|FunctionDeclaration|ClassDeclaration)$/.test( node.type ) && node.id?.type === 'Identifier' ? children( { ...node, id: null } ) : children( node ) ).forEach( findReads );
	};
	findReads( program );

	/** Reading a number from a variable costs less than everything here. */
	const isCheap = ( node ) => ( node.type === 'Literal' && ! node.regex ) || node.type === 'Identifier' || node.type === 'UnaryExpression';

	const canWait = ( binding, node ) => pure.has( binding.name ) && read.has( binding ) && ! dependsOnTime( node ) && ! changesModule( node, linked );

	for ( const node of statementsOf( program ) ) {
		if ( node.type === 'FunctionDeclaration' && node.id ) {
			node.id.binding.lazy = ! node.id.binding.reassigned;
		} else if ( node.type === 'ClassDeclaration' && node.id ) {
			node.id.binding.lazy = ! node.id.binding.reassigned && canWait( node.id.binding, node );
		} else if ( node.type === 'VariableDeclaration' ) {
			for ( const { id, init } of node.declarations ) {
				if ( id.type === 'Identifier' && init && ! isCheap( init ) ) {
					id.binding.lazy = ! id.binding.reassigned && ( isPlain( init ) || canWait( id.binding, init ) );
				}
			}
		}
	}
}

/** Finds the variables in a bundle that are from files without side effects, as their packages say. */
function createPureFinder() {
	const files = new Set();
	return {
		plugin: {
			name: 'pure-files',
			generateBundle() {
				for ( const id of this.getModuleIds() ) {
					if ( this.getModuleInfo( id ).moduleSideEffects === false ) {
						files.add( id );
					}
				}
			},
		},
		find: ( { modules } ) => Object.entries( modules ).flatMap( ( [ id, { code } ] ) => ( code && files.has( id ) ? findDeclared( code ) : [] ) ),
	};
}

module.exports = { createPureFinder, findLazy, isMutator };
