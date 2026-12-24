/** What stories import instead of components: names that WordPress knows. A story is a tree of them. */

import { Children, Fragment, isValidElement } from 'react';

const BLOCK = Symbol.for( 'wordpress.block' );

/** Returns a component that stands for a block, for a synced pattern, or for blocks that never change. */
export function reference( name, pattern, meta, content ) {
	const Reference = () => null;
	Reference[ BLOCK ] = { name, pattern, inside: meta?.parameters.wordpress.inside, defaults: pattern ? meta?.args : meta?.parameters.wordpress.defaults, content };
	// Its examples and controls, for stories that someone writes.
	Reference.meta = meta;
	Reference.displayName = pattern ?? name;
	return Reference;
}

/** Any block of WordPress in a story: `<Block name="core/paragraph" content="Text" />`. */
export const Block = () => null;
Block[ BLOCK ] = {};

const isBlock = ( value ) => value && typeof value === 'object' && ( typeof value.name === 'string' || typeof value.markup === 'string' );

/** Turns the arguments for a pattern into an instance of it. What is the default follows the pattern, so it is left out. */
function toInstance( pattern, args, defaults = {} ) {
	const options = {};
	const content = {};
	const slots = [];
	for ( const [ key, value ] of Object.entries( args ).filter( ( [ name, item ] ) => item !== defaults[ name ] ) ) {
		const [ , type, name ] = key.match( /^(content|slot)\.(.+)$/ ) ?? [];
		if ( type === 'slot' ) {
			slots.push( { name: 'core/slot', attributes: { name }, innerBlocks: toBlocks( value ) } );
		} else if ( type === 'content' ) {
			content[ name ] = typeof value === 'string' ? { content: value } : value;
		} else if ( value !== undefined ) {
			options[ key ] = value;
		}
	}
	return { name: 'core/block', attributes: { ref: pattern, ...( Object.keys( options ).length && { options } ), ...( Object.keys( content ).length && { content } ) }, innerBlocks: slots };
}

/** Converts what a story renders to a list of blocks: elements, texts, and blocks as data. */
export function toBlocks( node, isInside = false ) {
	if ( Array.isArray( node ) ) {
		return node.flatMap( ( item ) => toBlocks( item, isInside ) );
	}
	if ( isBlock( node ) ) {
		return [ node ];
	}
	if ( typeof node === 'string' && node.trim() ) {
		return [ { name: 'core/paragraph', attributes: { content: node } } ];
	}
	if ( ! isValidElement( node ) ) {
		return [];
	}
	const { type, props } = node;
	if ( type === Fragment ) {
		return Children.toArray( props.children ).flatMap( ( child ) => toBlocks( child, isInside ) );
	}
	if ( ! type?.[ BLOCK ] ) {
		if ( typeof type === 'function' ) {
			return toBlocks( type( props ), isInside );
		}
		throw new Error( `A story can only have components and blocks, but this one has <${ type }>.` );
	}
	const { content, pattern, defaults, inside = [], name } = type[ BLOCK ];
	const { children, ...rest } = props;
	if ( content ) {
		return [ content ];
	}
	if ( name === null ) {
		return toBlocks( children, isInside );
	}
	if ( name === undefined ) {
		return [ createBlock( props.name, { ...rest, name: undefined }, children ) ];
	}
	if ( pattern ) {
		return [ toInstance( pattern, rest, defaults ) ];
	}
	const block = createBlock( name, rest, children, defaults );
	return [ isInside ? block : inside.reduceRight( ( inner, outer ) => ( { ...outer, innerBlocks: [ inner ] } ), block ) ];
}

/** The markup of a block does not have what is the default. */
function createBlock( name, rest, children, defaults = {} ) {
	const attributes = Object.fromEntries( Object.entries( rest ).filter( ( [ key, value ] ) => value !== undefined && value !== null && JSON.stringify( value ) !== JSON.stringify( defaults[ key ] ) ) );
	return { name, attributes, innerBlocks: isBlock( children ) || Array.isArray( children ) ? [ children ].flat().flatMap( ( child ) => toBlocks( child, true ) ) : Children.toArray( children ).flatMap( ( child ) => toBlocks( child, true ) ) };
}

/** Whether something that a story renders is for WordPress. Everything else is a normal component, such as a shared button. */
export const isForWordPress = ( node ) => ( Array.isArray( node ) ? node.some( isForWordPress ) : isBlock( node ) || ( isValidElement( node ) && ( Boolean( node.type?.[ BLOCK ] ) || isForWordPress( node.props.children ) ) ) );

/** Adds the examples, controls and parameters that someone wrote for a component to those of its generated stories. */
export const extend = ( meta, written = {} ) => ( {
	...meta,
	args: { ...meta.args, ...written.args },
	argTypes: { ...meta.argTypes, ...written.argTypes },
	parameters: { ...meta.parameters, ...written.parameters },
} );
