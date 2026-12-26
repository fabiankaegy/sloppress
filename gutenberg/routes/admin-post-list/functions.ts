import { callFunction } from '@wordpress/routes-admin-app';
import type {
	ActionResult,
	ChosenPage,
	Element,
	HomepageSettingsData,
	PageOption,
	PostGroup,
	QuickEditData,
	QuickEditResult,
	View,
	ViewOverrides,
} from './types';

/*
 * The functions of PHP for the list of posts. They are in `wp-admin/includes/admin-app.php`.
 */

/**
 * Runs an action on posts.
 *
 * @param postType The post type.
 * @param action   The name of the action.
 * @param ids      The IDs of the posts.
 * @param value    The new title, or the new order.
 * @param hasSteps Whether this is one of several steps. The answer does not have the new list then.
 */
export const runPostAction = (
	postType: string,
	action: string,
	ids: number[],
	value?: number | string,
	hasSteps?: boolean
) =>
	callFunction< ActionResult >(
		hasSteps ? 'posts/step-run-action' : 'posts/run-action',
		postType,
		action,
		ids,
		value ?? null
	);

export const saveView = ( postType: string, changes: ViewOverrides | null ) =>
	callFunction< void >( 'posts/save-view', postType, changes );

export const saveAsView = (
	postType: string,
	title: string,
	isShared: boolean,
	view: View,
	id = 0
) =>
	callFunction< { url: string } >(
		'views/save',
		postType,
		title,
		isShared,
		view,
		id
	);

export const trashView = ( postType: string, id: number, isUndo = false ) =>
	callFunction< { url: string } >( 'views/trash', postType, id, isUndo );

export const getFieldElements = ( postType: string, field: string ) =>
	callFunction< Element[] >( 'posts/get-field-elements', postType, field );

export const getQuickEdit = ( postType: string, ids: number[] ) =>
	callFunction< QuickEditData >( 'posts/get-quick-edit', postType, ids );

export const saveQuickEdit = (
	postType: string,
	ids: number[],
	changes: Record< string, unknown >,
	hasSteps?: boolean
) =>
	callFunction< QuickEditResult >(
		hasSteps ? 'posts/step-save-quick-edit' : 'posts/save-quick-edit',
		postType,
		ids,
		changes
	);

/**
 * Returns all posts that match what the list shows, on all pages.
 *
 * @param postType The post type.
 */
export const getAllPosts = ( postType: string ) =>
	callFunction< PostGroup[] >( 'posts/get-all', postType );

export const getHomepageSettings = () =>
	callFunction< HomepageSettingsData >( 'homepage/get-settings' );

export const findPages = ( search: string ) =>
	callFunction< PageOption[] >( 'homepage/find-pages', search );

export const saveHomepageSettings = (
	homepage: ChosenPage | null,
	posts: ChosenPage | null
) =>
	callFunction< { errors: string[] } >(
		'homepage/save-settings',
		homepage,
		posts
	);
