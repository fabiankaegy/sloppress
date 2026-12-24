'use server';

// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import {
	wp_admin_app_get_saved_post_boxes,
	wp_admin_app_lock_post,
	wp_admin_app_preview_post_form,
	wp_admin_app_save_post_form,
} from 'wordpress';

/*
 * Each PHP function checks the nonce and what the user can do.
 */

export async function savePost(
	postType: string,
	nonce: string,
	id: number,
	changes: Record< string, unknown >
) {
	return wp_admin_app_save_post_form( postType, nonce, id, changes );
}

export async function previewPost(
	postType: string,
	nonce: string,
	id: number,
	changes: Record< string, unknown >
) {
	return wp_admin_app_preview_post_form( postType, nonce, id, changes );
}

export async function getSavedBoxes(
	postType: string,
	nonce: string,
	id: number,
	url: string
) {
	return wp_admin_app_get_saved_post_boxes( postType, nonce, id, url );
}

export async function lockPost(
	postType: string,
	nonce: string,
	id: number,
	isTakeOver?: boolean
) {
	return wp_admin_app_lock_post( postType, nonce, id, isTakeOver );
}
