import type { Block } from '@wordpress/blocks';
import type { PatternCategory } from '../sidebar-navigation-screen-patterns/types';

/**
 * An item of the patterns list: a theme pattern, a user pattern or a template
 * part. The list mixes the three, so the properties that only some of them
 * have are optional.
 */
export interface PatternItem {
	type: string;
	id?: number | string;
	name?: string;
	slug?: string;
	title?: string | { rendered?: string; raw?: string };
	description?: string;
	excerpt?: { raw?: string };
	keywords?: string[];
	categories?: string[];
	blockTypes?: string[];
	source?: string;
	modified?: string;
	area?: string;
	wp_pattern_category?: number[];
	wp_pattern_sync_status?: string;
	synced?: boolean;
	syncedContent?: string;
}

/**
 * A pattern category that a user created, as `getUserPatternCategories`
 * returns it.
 */
export interface UserPatternCategory {
	id: number;
	name: string;
	label: string;
	slug: string;
	description: string;
}

/**
 * The result of `usePatterns` for the user patterns of every category, which
 * also holds the categories that users created.
 */
export interface UserPatternsResult {
	patterns: PatternItem[];
	isResolving: boolean;
	categories: UserPatternCategory[];
}

/**
 * The permissions of the listed records, keyed by the id of the record.
 */
export type PatternPermissions = Record< string, unknown >;

export interface SearchItemsConfig {
	categoryId?: string;
	hasCategory?: (
		item: PatternItem,
		categoryId: string | undefined
	) => boolean | number | undefined;
	/** Returns the labels to search in. */
	getCategories?: ( item: PatternItem ) => string[] | undefined;
}

export interface UsePatternsOptions {
	search?: string;
	syncStatus?: string;
}

/**
 * A list item with its content. Theme patterns come with their `blocks`, so
 * `content.raw` is only parsed for the other items.
 */
export interface PreviewFieldProps {
	item: PatternItem & {
		blocks?: Block[];
		content: { raw: string };
		viewportWidth?: number;
	};
}

export interface PatternsActionsProps {
	categoryId: string;
	type: string;
}

export interface CategoryMenuItemProps {
	category: PatternCategory;
	onClose: () => void;
}
