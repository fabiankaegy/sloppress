/**
 * Components that use PHP functions, inside of a block that people edit.
 *
 * PHP renders them whenever their data changes. Elements that they get, such as `children`, stay in
 * the browser: PHP only gets a slot for each of them, and returns it where the element belongs.
 */

import { isValidElement, startTransition, Suspense, use, useEffect, useState } from 'react';
import apiFetch from '@wordpress/api-fetch';
import { Warning } from '@wordpress/block-editor';
import { Spinner } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { readRows, Slots } from '@wordpress/react-server';
import { Block } from './block';

const DELAY = 300;

const hasElement = ( value ) => isValidElement( value ) || ( Array.isArray( value ) && value.some( hasElement ) );

/** Separates the data in props from the elements, which it puts into `slots`. */
function splitProps( id, props, slots ) {
	const data = {};
	const nodes = {};
	const convert = ( node, path ) => {
		if ( Array.isArray( node ) ) {
			return node.map( ( item, index ) => convert( item, `${ path }/${ item?.key ?? index }` ) );
		}
		if ( ! isValidElement( node ) ) {
			return node ?? null;
		}
		slots.set( path, node );
		return { slot: path, key: node.key };
	};
	for ( const [ name, value ] of Object.entries( props ) ) {
		if ( hasElement( value ) ) {
			nodes[ name ] = convert( value, name );
		} else {
			data[ name ] = value;
		}
	}
	return JSON.stringify( { component: id, props: data, nodes }, ( name, value ) => {
		if ( typeof value === 'function' || isValidElement( value ) ) {
			throw new Error( `The component ${ id } uses PHP functions, so in the editor it can only get data and elements. The prop \`${ name }\` has something else.` );
		}
		return value;
	} );
}

/** Creates the component that stands for one that only PHP can run. */
export const component = ( id ) =>
	function PhpComponent( props ) {
		const { postId } = use( Block );
		const currentPostId = useSelect( ( select ) => select( 'core/editor' )?.getCurrentPostId(), [] );
		const post = Number( postId ?? currentPostId ) || 0;
		const slots = new Map();
		const body = splitProps( id, props, slots );
		const [ { tree, error }, setResult ] = useState( {} );
		const isEmpty = tree === undefined && ! error;

		useEffect( () => {
			const controller = new AbortController();
			const timeout = setTimeout(
				async () => {
					try {
						const { rows } = await apiFetch( { path: `/wp-react/v1/render?post=${ post }`, method: 'POST', headers: { 'Content-Type': 'application/json' }, body, signal: controller.signal } );
						const next = await readRows( rows );
						if ( ! controller.signal.aborted ) {
							startTransition( () => setResult( { tree: next } ) );
						}
					} catch ( reason ) {
						if ( ! controller.signal.aborted ) {
							setResult( { error: reason.message } );
						}
					}
				},
				isEmpty ? 0 : DELAY
			);
			return () => {
				clearTimeout( timeout );
				controller.abort();
			};
			// The first request has no delay, but its result is no reason for another.
			// eslint-disable-next-line react-hooks/exhaustive-deps
		}, [ body, post ] );

		if ( error ) {
			return <Warning>{ error }</Warning>;
		}
		return isEmpty ? (
			<Spinner />
		) : (
			<Suspense fallback={ <Spinner /> }>
				<Slots value={ slots }>{ tree }</Slots>
			</Suspense>
		);
	};
