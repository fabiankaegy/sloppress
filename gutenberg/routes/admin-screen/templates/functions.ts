import { callFunction } from '@wordpress/routes-admin-app';
import type { ActionResult } from '../../admin-post-list/types';
import type { ChoiceItems, FoundItem, NewTemplate } from './types';

/*
 * The functions of PHP for templates and template parts. They are in `wp-admin/includes/admin-app-templates.php`.
 */

export const runTemplateAction = (
	postType: string,
	action: string,
	ids: string[],
	value?: string
) =>
	callFunction< ActionResult >(
		'templates/run-action',
		postType,
		action,
		ids,
		value ?? null
	);

export const createTemplate = ( postType: string, template: NewTemplate ) =>
	callFunction< { id: string; title: string } >(
		'templates/create',
		postType,
		template
	);

export const searchItems = ( { type, name }: ChoiceItems, search: string ) =>
	callFunction< FoundItem[] >( 'templates/search-items', type, name, search );
