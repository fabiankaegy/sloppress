import { callFunction } from '@wordpress/routes-admin-app';
import type {
	ActionResult,
	Element,
	QuickEditData,
	QuickEditResult,
	ViewOverrides,
} from './types';

/*
 * The functions of PHP for the list of posts. They are in `wp-admin/includes/admin-app.php`.
 */

export const runPostAction = (
	postType: string,
	action: string,
	ids: number[],
	value?: number | string
) =>
	callFunction< ActionResult >(
		'posts/run-action',
		postType,
		action,
		ids,
		value ?? null
	);

export const saveView = ( postType: string, changes: ViewOverrides | null ) =>
	callFunction< void >( 'posts/save-view', postType, changes );

export const getFieldElements = ( postType: string, field: string ) =>
	callFunction< Element[] >( 'posts/get-field-elements', postType, field );

export const getQuickEdit = ( postType: string, ids: number[] ) =>
	callFunction< QuickEditData >( 'posts/get-quick-edit', postType, ids );

export const saveQuickEdit = (
	postType: string,
	ids: number[],
	changes: Record< string, unknown >
) =>
	callFunction< QuickEditResult >(
		'posts/save-quick-edit',
		postType,
		ids,
		changes
	);
