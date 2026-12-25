import { useSelect, type CurriedSelectorsOf } from '@wordpress/data';
import {
	store as coreStore,
	privateApis as coreDataPrivateApis,
} from '@wordpress/core-data';
import { __unstableStripHTML as stripHTML } from '@wordpress/dom';
import { decodeEntities } from '@wordpress/html-entities';
import type { IconType } from '@wordpress/components';
import { page as pageIcon } from '@wordpress/icons';
import {
	PATTERN_POST_TYPE,
	TEMPLATE_PART_POST_TYPE,
	TEMPLATE_POST_TYPES,
} from '../../store/constants';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

const { getTemplateInfo } = unlock( coreDataPrivateApis );

interface DocumentInfo {
	/** The title, which can be empty. */
	title: string;
	icon: IconType;
	/** Whether other pages show it too. */
	isShared: boolean;
}

/**
 * Returns what the header and the command palette show of a post, a template or a pattern.
 *
 * @param select   The function of the registry.
 * @param postType The post type.
 * @param postId   The ID.
 */
export function getDocument(
	select: < S >( store: S ) => CurriedSelectorsOf< S >,
	postType?: string | null,
	postId?: string | number | null
): DocumentInfo {
	const { getCurrentTheme, getEditedEntityRecord } = select( coreStore );
	// Without an ID, it would load the whole list.
	const record = (
		postType && postId
			? getEditedEntityRecord( 'postType', postType, postId )
			: {}
	) as { title?: string; area?: string } | undefined;
	const title = TEMPLATE_POST_TYPES.includes( postType! )
		? getTemplateInfo( {
				templateTypes: getCurrentTheme()?.default_template_types ?? [],
				template: record,
			} ).title
		: record?.title;
	const icon = unlock( select( editorStore ) ).getPostIcon( postType!, {
		area: record?.area,
	} );
	return {
		title: decodeEntities( stripHTML( title ?? '' ) ),
		// The icons of plugins are filled, and look heavy next to the others.
		icon: typeof icon === 'string' ? pageIcon : icon,
		isShared:
			postType === PATTERN_POST_TYPE ||
			postType === TEMPLATE_PART_POST_TYPE,
	};
}

/**
 * Returns what the header shows of a post, a template or a pattern.
 *
 * @param postType The post type.
 * @param postId   The ID.
 */
export default function useDocument(
	postType?: string | null,
	postId?: string | number | null
): DocumentInfo {
	return useSelect(
		( select ) => getDocument( select, postType, postId ),
		[ postType, postId ]
	);
}
