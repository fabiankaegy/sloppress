/**
 * Finds out which variable every name refers to, and how closures have to capture it.
 *
 * Closures in PHP list the variables that they use, by value or by reference. By value is faster,
 * and right for a variable that has its final value before the closure is created.
 */

const isFunction = ( node ) => /^(Arrow)?Function(Expression|Declaration)?$/.test( node.type ) || node.type === 'FunctionExpression';

class Binding {
	constructor( name, kind, scope ) {
		this.name = name;
		this.kind = kind; // var, let, const, param, function, class, catch, import, or internal.
		this.scope = scope;
		this.func = scope.func;
		this.reassigned = false;
		this.captors = []; // The outermost closures that use it.
		this.ready = -1; // Where in the source it has its value.
		this.node = null; // The declaration.
		this.init = null; // The value, if the declaration is `const x = value`.
		this.writes = []; // Every value that is assigned, for type inference.
	}

	get isModule() {
		return ! this.func.parent && this.scope === this.func.scope;
	}

	get byReference() {
		return ( this.mode ??=
			this.reassigned ||
			this.captors.some(
				( { node } ) =>
					node.start < this.ready ||
					// Hoisted functions get their values in the order of the source, so this one can need itself or a later one.
					( node.type === 'FunctionDeclaration' && ( ( this.ready >= 0 && this.kind !== 'param' ) || ( this.kind === 'function' && node.start <= this.node.start ) ) )
			) );
	}
}

class Scope {
	constructor( parent, node, func = parent.func ) {
		this.parent = parent;
		this.node = node;
		this.func = func;
		this.bindings = new Map();
		this.functions = []; // Function declarations, which are hoisted.
	}

	declare( name, kind ) {
		const target = kind === 'var' ? this.func.scope : this;
		let binding = target.bindings.get( name );
		if ( ! binding ) {
			binding = new Binding( name, kind, target );
			target.bindings.set( name, binding );
			target.func.declared.push( binding );
		} else {
			binding.reassigned = true;
		}
		return binding;
	}

	find( name ) {
		for ( let scope = this; scope; scope = scope.parent ) {
			const binding = scope.bindings.get( name );
			if ( binding ) {
				return binding;
			}
		}
		return null;
	}

	/** Finds a variable, and makes the closures between it and this scope capture it. */
	use( name ) {
		const binding = this.find( name );
		if ( binding && ! binding.isModule ) {
			let captor = null;
			for ( let func = this.func; func !== binding.func; func = func.parent ) {
				func.captures.add( binding );
				captor = func;
			}
			if ( captor && ! binding.captors.includes( captor ) ) {
				binding.captors.push( captor );
			}
		}
		return binding;
	}
}

class Func {
	constructor( node, parent, kind ) {
		this.node = node;
		this.parent = parent;
		this.kind = kind; // module, function, arrow, method, constructor, class, or fields.
		this.captures = new Set();
		this.declared = [];
		this.hasAwait = false;
		this.hasYield = false;
		this.usesArguments = false;
		this.returns = []; // The values of its `return` statements.
	}
}

/** Returns whether `new.target` has a value. */
function isInConstructor( func ) {
	while ( func.kind === 'arrow' ) {
		func = func.parent;
	}
	return func.kind === 'constructor';
}

/** Returns the names that a pattern declares. */
function* patternNames( pattern ) {
	switch ( pattern?.type ) {
		case 'Identifier':
			yield pattern;
			break;
		case 'ObjectPattern':
			for ( const property of pattern.properties ) {
				yield* patternNames( property.type === 'RestElement' ? property.argument : property.value );
			}
			break;
		case 'ArrayPattern':
			for ( const element of pattern.elements ) {
				yield* patternNames( element );
			}
			break;
		case 'AssignmentPattern':
			yield* patternNames( pattern.left );
			break;
		case 'RestElement':
			yield* patternNames( pattern.argument );
	}
}

function analyze( program ) {
	const module = new Func( program, null, 'module' );
	module.scope = new Scope( null, program, module );
	program.scope = module.scope;

	// First declare everything, because functions can use what comes after them.
	const block = ( statements, scope ) => {
		for ( let statement of statements ) {
			if ( /^Export(Named|Default)Declaration$/.test( statement.type ) && statement.declaration ) {
				statement = statement.declaration;
			}
			if ( statement.type === 'VariableDeclaration' && statement.kind !== 'var' ) {
				declareVariables( statement, scope );
			} else if ( statement.type === 'FunctionDeclaration' && statement.id ) {
				const binding = scope.declare( statement.id.name, 'function' );
				binding.node = statement;
				binding.ready = scope.parent && scope.func.scope === scope ? -1 : scope.node.start;
				binding.writes.push( statement );
				scope.functions.push( statement );
			} else if ( statement.type === 'ClassDeclaration' && statement.id ) {
				const binding = scope.declare( statement.id.name, 'class' );
				binding.node = statement;
				binding.ready = statement.end;
			}
		}
	};
	const declareVariables = ( declaration, scope ) => {
		for ( const declarator of declaration.declarations ) {
			for ( const id of patternNames( declarator.id ) ) {
				const binding = scope.declare( id.name, declaration.kind );
				binding.ready = Math.max( binding.ready, declarator.end );
				binding.node ??= declarator;
				if ( declarator.id === id ) {
					binding.init = binding.reassigned ? null : declarator.init;
					binding.writes.push( declarator.init );
				} else {
					binding.writes.push( null );
				}
			}
		}
	};

	const enterFunction = ( node, scope, kind ) => {
		const func = new Func( node, scope.func, kind );
		func.scope = new Scope( scope, node, func );
		node.func = func;
		if ( kind !== 'arrow' ) {
			const self = func.scope.declare( 'this', 'internal' );
			self.reassigned = kind === 'constructor' && !! scope.func.node.superClass;
			func.scope.declare( 'new.target', 'internal' );
			if ( kind !== 'fields' ) {
				func.scope.declare( 'arguments', 'internal' );
			}
		}
		return func;
	};

	const visitFunction = ( node, scope, kind = node.type === 'ArrowFunctionExpression' ? 'arrow' : 'function' ) => {
		if ( node.type === 'FunctionExpression' && node.id ) {
			// The name of a function expression is only visible inside of it.
			scope = new Scope( scope, node );
			const binding = scope.declare( node.id.name, 'function' );
			binding.node = node;
			binding.ready = node.end;
			binding.isOwnName = true;
			node.ownName = binding;
		}
		const func = enterFunction( node, scope, kind );
		for ( const param of node.params ) {
			for ( const id of patternNames( param ) ) {
				const binding = func.scope.declare( id.name, 'param' );
				binding.ready = param.end;
				binding.writes.push( null );
			}
		}
		for ( const param of node.params ) {
			visitPattern( param, func.scope );
		}
		if ( node.body.type === 'BlockStatement' ) {
			hoistVars( node.body, func.scope );
			block( node.body.body, func.scope );
			node.body.body.forEach( ( statement ) => visit( statement, func.scope ) );
		} else {
			visit( node.body, func.scope );
		}
	};

	const hoistVars = ( node, scope ) => {
		if ( ! node || typeof node !== 'object' || ( node.type && ( isFunction( node ) || /^Class/.test( node.type ) ) ) ) {
			return;
		}
		if ( node.type === 'VariableDeclaration' && node.kind === 'var' ) {
			declareVariables( node, scope );
		}
		for ( const key in node ) {
			if ( key !== 'scope' && typeof node[ key ] === 'object' ) {
				hoistVars( node[ key ], scope );
			}
		}
	};

	const write = ( target, value, scope ) => {
		if ( target.type === 'Identifier' ) {
			const binding = ( target.binding = scope.use( target.name ) );
			if ( binding ) {
				binding.reassigned = true;
				binding.init = null;
				binding.writes.push( value );
			}
		} else if ( target.type === 'MemberExpression' ) {
			visit( target, scope );
		} else {
			for ( const id of patternNames( target ) ) {
				write( id, null, scope );
			}
			visitPattern( target, scope );
		}
	};

	/** Visits the default values and the computed keys of a pattern. */
	const visitPattern = ( pattern, scope ) => {
		switch ( pattern?.type ) {
			case 'Identifier':
				pattern.binding = scope.use( pattern.name );
				break;
			case 'MemberExpression':
				visit( pattern, scope );
				break;
			case 'ObjectPattern':
				for ( const property of pattern.properties ) {
					if ( property.computed ) {
						visit( property.key, scope );
					}
					visitPattern( property.type === 'RestElement' ? property.argument : property.value, scope );
				}
				break;
			case 'ArrayPattern':
				pattern.elements.forEach( ( element ) => visitPattern( element, scope ) );
				break;
			case 'AssignmentPattern':
				visitPattern( pattern.left, scope );
				visit( pattern.right, scope );
				break;
			case 'RestElement':
				visitPattern( pattern.argument, scope );
		}
	};

	const visitClass = ( node, outer ) => {
		const wrapper = ( node.func = new Func( node, outer.func, 'class' ) );
		const scope = ( wrapper.scope = new Scope( outer, node, wrapper ) );
		for ( const name of [ '%class', '%parent', '%proto', '%fields' ] ) {
			scope.declare( name, 'internal' );
		}
		scope.privates = new Set();
		if ( node.id ) {
			const binding = scope.declare( node.id.name, 'internal' );
			binding.alias = '%class';
		}
		visit( node.superClass, scope );
		const fields = { type: 'Fields', start: node.start, end: node.end };
		node.fields = enterFunction( fields, scope, 'fields' );
		for ( const member of node.body.body ) {
			if ( member.computed ) {
				visit( member.key, scope );
			}
			if ( member.type === 'StaticBlock' ) {
				const func = enterFunction( member, scope, 'method' );
				member.body.forEach( ( statement ) => hoistVars( statement, func.scope ) );
				block( member.body, func.scope );
				member.body.forEach( ( statement ) => visit( statement, func.scope ) );
			} else if ( member.type === 'PropertyDefinition' ) {
				if ( member.static ) {
					const func = enterFunction( member, scope, 'method' );
					visit( member.value, func.scope );
				} else {
					visit( member.value, node.fields.scope );
				}
			} else {
				visitFunction( member.value, scope, member.kind === 'constructor' ? 'constructor' : 'method' );
			}
		}
		// Constructors create the object, and all of them set its fields.
		const constructor = node.body.body.find( ( member ) => member.kind === 'constructor' );
		if ( constructor ) {
			constructor.value.func.scope.use( '%fields' );
			constructor.value.func.scope.use( '%parent' );
		}
	};

	const visit = ( node, scope ) => {
		if ( ! node ) {
			return;
		}
		if ( Array.isArray( node ) ) {
			node.forEach( ( item ) => visit( item, scope ) );
			return;
		}
		switch ( node.type ) {
			case 'Identifier':
				node.binding = scope.use( node.name );
				if ( node.name === 'arguments' && node.binding?.kind === 'internal' ) {
					node.binding.func.usesArguments = true;
				}
				return;
			case 'ThisExpression':
				node.binding = scope.use( 'this' );
				return;
			case 'MetaProperty':
				node.binding = node.meta.name === 'new' && isInConstructor( scope.func ) ? scope.use( 'new.target' ) : null;
				return;
			case 'Super':
				node.self = scope.use( 'this' );
				node.func = scope.func;
				if ( node.isCall ) {
					node.target = scope.use( 'new.target' );
					node.parentClass = scope.use( '%parent' );
					node.fields = scope.use( '%fields' );
				} else {
					node.proto = scope.use( '%proto' );
					node.ctor = scope.use( '%class' );
				}
				return;
			case 'FunctionDeclaration':
				if ( node.id ) {
					node.id.binding = scope.find( node.id.name );
				}
				visitFunction( node, scope );
				return;
			case 'FunctionExpression':
			case 'ArrowFunctionExpression':
				visitFunction( node, scope );
				return;
			case 'ClassDeclaration':
				if ( node.id ) {
					node.id.binding = scope.find( node.id.name );
				}
				visitClass( node, scope );
				return;
			case 'ClassExpression':
				visitClass( node, scope );
				return;
			case 'MemberExpression':
				visit( node.object, scope );
				if ( node.computed ) {
					visit( node.property, scope );
				}
				return;
			case 'ObjectExpression': {
				// `super` in a method is the prototype of the object.
				const home = ( node.scope = new Scope( scope, node ) );
				home.declare( '%proto', 'internal' );
				for ( const property of node.properties ) {
					const isMethod = property.method || property.kind === 'get' || property.kind === 'set';
					if ( property.computed ) {
						visit( property.key, scope );
					}
					visit( property.type === 'SpreadElement' ? property : property.value, isMethod ? home : scope );
				}
				return;
			}
			case 'AwaitExpression':
				scope.func.hasAwait = true;
				visit( node.argument, scope );
				return;
			case 'ReturnStatement':
				scope.func.returns.push( node.argument );
				visit( node.argument, scope );
				return;
			case 'YieldExpression':
				scope.func.hasYield = true;
				visit( node.argument, scope );
				return;
			case 'AssignmentExpression':
				write( node.left, node.operator === '=' ? node.right : node, scope );
				visit( node.right, scope );
				return;
			case 'UpdateExpression':
				write( node.argument, node, scope );
				return;
			case 'VariableDeclaration':
				for ( const declarator of node.declarations ) {
					visitPattern( declarator.id, scope );
					visit( declarator.init, scope );
				}
				return;
			case 'BlockStatement': {
				const inner = ( node.scope = new Scope( scope, node ) );
				block( node.body, inner );
				visit( node.body, inner );
				return;
			}
			case 'SwitchStatement': {
				visit( node.discriminant, scope );
				const inner = ( node.scope = new Scope( scope, node ) );
				node.cases.forEach( ( { consequent } ) => block( consequent, inner ) );
				for ( const { test, consequent } of node.cases ) {
					visit( test, inner );
					visit( consequent, inner );
				}
				return;
			}
			case 'ForStatement': {
				const inner = ( node.scope = new Scope( scope, node ) );
				if ( node.init?.type === 'VariableDeclaration' && node.init.kind !== 'var' ) {
					declareVariables( node.init, inner );
				}
				visit( [ node.init, node.test, node.update, node.body ], inner );
				return;
			}
			case 'ForInStatement':
			case 'ForOfStatement': {
				if ( node.await ) {
					scope.func.hasAwait = true;
				}
				const inner = ( node.scope = new Scope( scope, node ) );
				visit( node.right, scope );
				if ( node.left.type === 'VariableDeclaration' ) {
					const { id } = node.left.declarations[ 0 ];
					if ( node.left.kind !== 'var' ) {
						for ( const name of patternNames( id ) ) {
							const binding = inner.declare( name.name, node.left.kind );
							binding.ready = node.left.end;
							binding.writes.push( null );
						}
					} else {
						for ( const name of patternNames( id ) ) {
							scope.find( name.name ).reassigned = true;
						}
					}
					visitPattern( id, inner );
				} else {
					write( node.left, null, scope );
				}
				visit( node.body, inner );
				return;
			}
			case 'CatchClause': {
				const inner = ( node.scope = new Scope( scope, node ) );
				for ( const id of patternNames( node.param ) ) {
					const binding = inner.declare( id.name, 'catch' );
					binding.ready = node.param.end;
					binding.writes.push( null );
				}
				visitPattern( node.param, inner );
				visit( node.body, inner );
				return;
			}
			case 'CallExpression':
				if ( node.callee.type === 'Super' ) {
					node.callee.isCall = true;
				}
				visit( node.callee, scope );
				visit( node.arguments, scope );
				return;
			case 'LabeledStatement':
				visit( node.body, scope );
				return;
			case 'BreakStatement':
			case 'ContinueStatement':
			case 'ImportDeclaration':
			case 'ExportAllDeclaration':
			case 'PrivateIdentifier':
			case 'TemplateElement':
			case 'Literal':
				return;
			case 'ExportNamedDeclaration':
				visit( node.declaration, scope );
				if ( ! node.source ) {
					node.specifiers.forEach( ( { local } ) => visit( local, scope ) );
				}
				return;
			case 'ExportDefaultDeclaration':
				visit( node.declaration, scope );
				return;
		}
		for ( const key in node ) {
			const child = node[ key ];
			if ( child && typeof child === 'object' && ( Array.isArray( child ) || child.type ) ) {
				visit( child, scope );
			}
		}
	};

	for ( const statement of program.body ) {
		if ( statement.type === 'ImportDeclaration' ) {
			for ( const specifier of statement.specifiers ) {
				const binding = module.scope.declare( specifier.local.name, 'import' );
				binding.source = statement.source.value;
				binding.imported =
					specifier.type === 'ImportNamespaceSpecifier'
						? '*'
						: specifier.type === 'ImportDefaultSpecifier'
							? 'default'
							: ( specifier.imported.name ?? specifier.imported.value );
			}
		}
	}
	hoistVars( program.body, module.scope );
	block( program.body, module.scope );
	program.body.forEach( ( statement ) => visit( statement, module.scope ) );
	return module;
}

module.exports = { analyze, isFunction, patternNames };
