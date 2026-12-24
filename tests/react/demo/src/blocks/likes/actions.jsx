'use server';

import { refresh } from '@wordpress/react-server';
import { get_post_meta, get_post_status, update_post_meta } from 'wordpress';
import { Thanks } from './thanks';

function change( post, difference ) {
	if ( get_post_status( post ) !== 'publish' ) {
		throw new Error( 'This post does not exist.' );
	}
	update_post_meta( post, 'react_demo_likes', Math.max( 0, Number( get_post_meta( post, 'react_demo_likes', true ) || 0 ) + difference ) );
	refresh();
}

export async function like( post ) {
	change( post, 1 );
	return <Thanks post={ post } />;
}

export async function unlike( post ) {
	change( post, -1 );
}
