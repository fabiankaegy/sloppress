import { callFunction } from '@wordpress/routes-admin-app';
import type { ActionResult } from '../../admin-post-list/types';
import { getPatterns } from './items';
import type { ExportedFile, NewPattern, PatternItem } from './types';

/*
 * The functions of PHP for the patterns. They are in `wp-admin/includes/admin-app-patterns.php`.
 */

export const runPatternAction = (
	action: string,
	ids: string[],
	value?: string | string[]
) =>
	callFunction< ActionResult >(
		'patterns/run-action',
		action,
		ids,
		value ?? null
	);

export const createPattern = ( pattern: NewPattern ) =>
	callFunction< { title: string; editUrl: string } >(
		'patterns/create',
		pattern
	);

export const exportPatterns = ( ids: string[] ) =>
	callFunction< ExportedFile[] >( 'patterns/export', ids );

/**
 * Renames a category, or deletes it.
 *
 * @param id    The ID of the category.
 * @param label The new name, or null.
 */
export const saveCategory = ( id: number, label: string | null ) =>
	callFunction< void >( 'patterns/change-category', id, label );

export const setFavorite = ( id: string, isFavorite: boolean ) =>
	callFunction< void >( 'patterns/set-favorite', id, isFavorite );

/** Returns the patterns together with those of the pattern directory. */
export const getAllPatterns = async () =>
	getPatterns( await callFunction< PatternItem[] >( 'patterns/get-all' ) );
