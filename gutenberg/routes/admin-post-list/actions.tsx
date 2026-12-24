'use server';

import { refresh } from '@wordpress/react-server';
// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import {
	wp_admin_app_create_post_form,
	wp_admin_app_find_pages,
	wp_admin_app_get_all_posts,
	wp_admin_app_get_field_elements,
	wp_admin_app_get_homepage_settings,
	wp_admin_app_get_post_list_form,
	wp_admin_app_get_post_list_screen,
	wp_admin_app_get_quick_edit,
	wp_admin_app_run_post_action,
	wp_admin_app_save_homepage_settings,
	wp_admin_app_save_post_form,
	wp_admin_app_save_post_list_view,
	wp_admin_app_save_quick_edit,
} from 'wordpress';
import { HomepageSettings } from './homepage-settings';
import { getView } from './list-view';
import { PostPane } from './post-pane';
import { QuickEdit } from './quick-edit';
import type { ChosenPage, PostDetail, ViewOverrides } from './types';

/*
 * Each PHP function checks the nonce and what the user can do.
 */

export async function runAction(
	postType: string,
	nonce: string,
	action: string,
	ids: number[],
	value?: number | string,
	hasSteps?: boolean
) {
	const result = wp_admin_app_run_post_action(
		postType,
		nonce,
		action,
		ids,
		value
	);
	if ( ! hasSteps ) {
		refresh();
	}
	return result;
}

/** Returns all posts that match what the list shows, on all pages. */
export async function getAllPosts( postType: string, nonce: string ) {
	return wp_admin_app_get_all_posts(
		postType,
		nonce,
		getView( wp_admin_app_get_post_list_screen( postType ) )
	);
}

export async function saveView(
	postType: string,
	nonce: string,
	changes: ViewOverrides | null
) {
	wp_admin_app_save_post_list_view( postType, nonce, changes );
	refresh();
}

export async function getFieldElements(
	postType: string,
	nonce: string,
	field: string
) {
	return wp_admin_app_get_field_elements( postType, nonce, field );
}

export async function openQuickEdit(
	postType: string,
	nonce: string,
	ids: number[]
) {
	return (
		<QuickEdit { ...wp_admin_app_get_quick_edit( postType, nonce, ids ) } />
	);
}

export async function saveQuickEdit(
	postType: string,
	nonce: string,
	ids: number[],
	changes: Record< string, unknown >,
	hasSteps?: boolean
) {
	const result = wp_admin_app_save_quick_edit(
		postType,
		nonce,
		ids,
		changes
	);
	if ( ! hasSteps ) {
		refresh();
	}
	return result;
}

/** Returns the form of a post, or null when the user can not edit it. This only reads. */
export async function openPost(
	postType: string,
	nonce: string,
	id: number
): Promise< PostDetail | null > {
	const data = wp_admin_app_get_post_list_form( postType, nonce, id );
	return data && { id: data.id, form: <PostPane data={ data } /> };
}

/** Creates a post, and returns its empty form. */
export async function createPost(
	postType: string,
	nonce: string
): Promise< PostDetail > {
	const data = wp_admin_app_create_post_form( postType, nonce );
	return { id: data.id, form: <PostPane data={ data } /> };
}

/** Saves the form of a post, and returns the new list with it. */
export async function savePost(
	postType: string,
	nonce: string,
	id: number,
	changes: Record< string, unknown >
) {
	const result = wp_admin_app_save_post_form( postType, nonce, id, changes );
	refresh();
	return result;
}

export async function openHomepageSettings( nonce: string ) {
	return (
		<HomepageSettings { ...wp_admin_app_get_homepage_settings( nonce ) } />
	);
}

export async function findPages( nonce: string, search: string ) {
	return wp_admin_app_find_pages( nonce, search );
}

export async function saveHomepageSettings(
	nonce: string,
	homepage: ChosenPage | null,
	posts: ChosenPage | null
) {
	const result = wp_admin_app_save_homepage_settings(
		nonce,
		homepage,
		posts
	);
	refresh();
	return result;
}
