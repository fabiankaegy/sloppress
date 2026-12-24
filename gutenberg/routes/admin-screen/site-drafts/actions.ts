'use server';

import { refresh } from '@wordpress/react-server';
// eslint-disable-next-line camelcase -- The functions of PHP have the names that they have there.
import { wp_admin_app_run_site_draft_action } from 'wordpress';
import type { Action } from './types';

/*
 * The PHP function checks the nonce and what the user can do.
 */

export async function runAction(
	nonce: string,
	id: number,
	action: Action,
	args: Record< string, string | number > = {}
) {
	const result = wp_admin_app_run_site_draft_action(
		nonce,
		id,
		action,
		args
	);
	refresh();
	return result;
}
