'use server';

import { refresh } from '@wordpress/react-server';
// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import {
	wp_admin_app_create_template,
	wp_admin_app_get_uses,
	wp_admin_app_run_template_action,
	wp_admin_app_save_post_list_view,
	wp_admin_app_search_template_items,
} from 'wordpress';
import type { ViewOverrides } from '../../admin-post-list/types';
import type { ChoiceItems, NewTemplate } from './types';

/*
 * Each PHP function checks the nonce and what the user can do.
 */

export async function runTemplateAction(
	postType: string,
	nonce: string,
	action: string,
	ids: string[],
	value?: string
) {
	const result = wp_admin_app_run_template_action(
		postType,
		nonce,
		action,
		ids,
		value
	);
	refresh();
	return result;
}

export async function createTemplate(
	postType: string,
	nonce: string,
	template: NewTemplate
) {
	const result = wp_admin_app_create_template( postType, nonce, template );
	refresh();
	return result;
}

export async function getUses(
	postType: string,
	nonce: string,
	ids: string[]
) {
	return wp_admin_app_get_uses( postType, nonce, ids );
}

export async function searchItems(
	nonce: string,
	{ type, name }: ChoiceItems,
	search: string
) {
	return wp_admin_app_search_template_items( nonce, type, name, search );
}

export async function saveTemplatesView(
	postType: string,
	nonce: string,
	changes: ViewOverrides | null
) {
	wp_admin_app_save_post_list_view( postType, nonce, changes );
	refresh();
}
