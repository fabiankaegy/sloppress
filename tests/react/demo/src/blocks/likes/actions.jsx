'use server';

import { refresh } from '@wordpress/react-server';
import { get_post_meta, get_post_status, update_post_meta } from 'wordpress';
import { Thanks } from './thanks';

export async function like( post ) {
	if ( get_post_status( post ) !== 'publish' ) {
		throw new Error( 'This post does not exist.' );
	}
	update_post_meta( post, 'react_demo_likes', Number( get_post_meta( post, 'react_demo_likes', true ) || 0 ) + 1 );
	refresh();
	return <Thanks />;
}
