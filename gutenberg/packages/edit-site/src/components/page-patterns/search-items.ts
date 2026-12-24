import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { unlock } from '../../lock-unlock';
import {
	TEMPLATE_PART_ALL_AREAS_CATEGORY,
	PATTERN_DEFAULT_CATEGORY,
	PATTERN_USER_CATEGORY,
	PATTERN_TYPES,
	TEMPLATE_PART_POST_TYPE,
} from '../../utils/constants';
import type { PatternItem, SearchItemsConfig } from './types';

const { searchPatterns } = unlock( blockEditorPrivateApis );

const getName = ( item: PatternItem ) => {
	if ( item.type === PATTERN_TYPES.user ) {
		return item.slug;
	}

	if ( item.type === TEMPLATE_PART_POST_TYPE ) {
		return '';
	}

	return item.name;
};

const getTitle = ( item: PatternItem ) => {
	if ( typeof item.title === 'string' ) {
		return item.title;
	}

	return item.title?.rendered || item.title?.raw;
};

const getDescription = ( item: PatternItem ) => {
	if ( item.type === PATTERN_TYPES.user ) {
		return item.excerpt?.raw;
	}

	return item.description;
};

const getContent = ( item: PatternItem ) => {
	// User patterns are posts, patterns from code have it as text.
	const { content } = item as { content?: string | { raw?: string } };
	// For a synced pattern from code, that is only a reference to it.
	return (
		item.syncedContent ??
		( typeof content === 'string' ? content : content?.raw )
	);
};

/**
 * Filters a pattern list by category, then ranks what is left by a search term.
 *
 * @param items       Item list.
 * @param searchInput Search input.
 * @param config      Category config.
 *
 * @return Filtered item list.
 */
export const searchItems = (
	items: PatternItem[] = [],
	searchInput = '',
	config: SearchItemsConfig = {}
): PatternItem[] => {
	const {
		categoryId,
		hasCategory = () => false,
		getCategories = ( { categories } ) => categories,
	} = config;

	// Category membership decides whether an item is eligible at all, so it is
	// a filter rather than part of the rank.
	const filter = ( item: PatternItem ) =>
		categoryId === PATTERN_DEFAULT_CATEGORY ||
		categoryId === TEMPLATE_PART_ALL_AREAS_CATEGORY ||
		( categoryId === PATTERN_USER_CATEGORY &&
			item.type === PATTERN_TYPES.user ) ||
		hasCategory( item, categoryId );

	return searchPatterns(
		items.filter( filter ),
		searchInput,
		( item: PatternItem ) => ( {
			title: getTitle( item ),
			name: getName( item ),
			keywords: item.keywords,
			categories: getCategories( item ),
			description: getDescription( item ),
			content: getContent( item ),
		} )
	);
};
