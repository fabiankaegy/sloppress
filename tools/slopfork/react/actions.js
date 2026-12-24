/**
 * Moves functions with `"use server"` out of the components that create them.
 *
 * The browser can only call functions that exist without a render. What such a function uses from
 * the component around it becomes arguments, which are bound when the component renders:
 *
 *     function Delete( { id } ) {
 *         async function remove() { 'use server'; await deletePost( id ); }
 *
 * becomes
 *
 *     const remove$action = server( async function remove( id ) { … } );
 *     function Delete( { id } ) {
 *         const remove = remove$action.bind( null, id );
 */

const { createHash } = require( 'crypto' );
const acorn = require( 'acorn' );
const { analyze, isFunction } = require( './scope' );

const hasDirective = ( node ) => isFunction( node ) && node.body.type === 'BlockStatement' && node.body.body.some( ( { directive } ) => directive === 'use server' );

/** Returns the innermost function with the directive, and its parent. */
function find( node, parent = null ) {
	if ( ! node || typeof node !== 'object' ) {
		return null;
	}
	for ( const key of Object.keys( node ) ) {
		const child = node[ key ];
		if ( ! child || typeof child !== 'object' || [ 'scope', 'func', 'binding' ].includes( key ) ) {
			continue;
		}
		const found = find( child, Array.isArray( node ) ? parent : node );
		if ( found ) {
			return found;
		}
	}
	return hasDirective( node ) ? { node, parent } : null;
}

/**
 * @param {string} source A bundled module.
 * @param {string} module The first part of the ids of the functions.
 * @return {string} The module with the functions at its end.
 */
function hoistActions( source, module ) {
	const ids = new Set();
	const actions = [];
	const lines = [];
	for ( ;; ) {
		const program = acorn.parse( source, { ecmaVersion: 'latest', sourceType: 'module' } );
		const found = find( program );
		if ( ! found ) {
			break;
		}
		const { node, parent } = found;
		analyze( program );
		const captured = [ ...node.func.captures ].filter( ( binding ) => ! binding.isOwnName );
		const name = node.id?.name ?? parent?.id?.name ?? 'action';
		const problem = ! node.async
			? 'has to be an async function'
			: captured.some( ( { kind } ) => kind === 'internal' )
				? 'cannot use `this` or `arguments` from outside'
				: captured.some( ( { reassigned } ) => reassigned )
					? `cannot use \`${ captured.find( ( { reassigned } ) => reassigned ).name }\`, because its value changes`
					: null;
		if ( problem ) {
			throw new Error( `The server function \`${ name }\` ${ problem }.` );
		}

		// The id depends on the code, so that a page that is still open never calls another function.
		const body = source.slice( node.body.start, node.body.end ).replace( /(['"])use server\1;?/, '' );
		const params = node.params.length ? source.slice( node.params[ 0 ].start, node.params.at( -1 ).end ) : '';
		const hash = createHash( 'sha256' ).update( `${ module } ${ name } ${ params } ${ body }` ).digest( 'hex' ).slice( 0, 12 );
		let id = `${ name }-${ hash }`;
		for ( let index = 2; ids.has( id ); index++ ) {
			id = `${ name }-${ hash }-${ index }`;
		}
		ids.add( id );

		const names = captured.map( ( binding ) => binding.name );
		const variable = `$action_${ actions.length }`;
		actions.push( id );
		lines.push( `const ${ variable } = $server( async function${ node.generator ? '*' : '' }( ${ [ ...names, params ].filter( Boolean ).join( ', ' ) } ) ${ body }, ${ JSON.stringify( module ) }, ${ JSON.stringify( id ) } );` );

		const bound = names.length ? `${ variable }.bind( null, ${ names.join( ', ' ) } )` : variable;
		const isExpression = node.type !== 'FunctionDeclaration';
		let replacement = isExpression ? bound : `var ${ name } = ${ bound };`;
		if ( parent?.type === 'Property' && ( parent.method || parent.shorthand ) ) {
			throw new Error( `The server function \`${ name }\` cannot be a method.` );
		}
		if ( ! isExpression ) {
			// Function declarations work before the line that they are on.
			const block = parent.body;
			const start = Array.isArray( block ) ? block.find( ( statement ) => ! statement.directive ).start : node.start;
			replacement += '\n';
			source = source.slice( 0, start ) + replacement + source.slice( start, node.start ) + source.slice( node.end );
		} else {
			source = source.slice( 0, node.start ) + replacement + source.slice( node.end );
		}
	}
	if ( ! lines.length ) {
		return source;
	}
	// Other modules of the bundle can use the functions while they load, so these come first.
	return `import { server as $server } from '@wordpress/react-server';\n${ lines.join( '\n' ) }\n${ source }`;
}

module.exports = { hoistActions };
