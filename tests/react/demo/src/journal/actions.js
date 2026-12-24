'use server';

import { refresh } from '@wordpress/react-server';
import { __ } from '@wordpress/i18n';
import { get_post_meta, get_post_status, sanitize_text_field, sanitize_textarea_field, update_post_meta, wp_insert_comment } from 'wordpress';

export async function like( post ) {
	if ( get_post_status( post ) !== 'publish' ) {
		throw new Error( 'There is no such entry.' );
	}
	const count = Number( get_post_meta( post, 'react_demo_likes', true ) || 0 ) + 1;
	update_post_meta( post, 'react_demo_likes', count );
	refresh();
}

export async function reply( post, previous, form ) {
	const author = sanitize_text_field( form.get( 'author' ) ?? '' );
	const text = sanitize_textarea_field( form.get( 'text' ) ?? '' );
	if ( ! author || ! text ) {
		return { error: __( 'Please write your name and a reply.' ), author, text };
	}
	if ( get_post_status( post ) !== 'publish' ) {
		return { error: __( 'This entry does not exist.' ), author, text };
	}
	wp_insert_comment( { comment_post_ID: post, comment_author: author, comment_content: text, comment_approved: 1 } );
	refresh();
	return { message: __( 'Thank you for your reply.' ) };
}
