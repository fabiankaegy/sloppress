import { useSelect } from '@wordpress/data';
import {
	store as coreStore,
	privateApis as coreDataPrivateApis,
} from '@wordpress/core-data';
import { __unstableStripHTML as stripHTML } from '@wordpress/dom';
import type { IconType } from '@wordpress/components';
import {
	PATTERN_POST_TYPE,
	TEMPLATE_PART_POST_TYPE,
	TEMPLATE_POST_TYPES,
} from '../../store/constants';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

const { getTemplateInfo } = unlock( coreDataPrivateApis );

/**
 * Returns what the header shows of a post, a template or a pattern.
 *
 * @param postType The post type.
 * @param postId   The ID.
 * @return The title, which can be empty, the icon, and whether other pages show it too.
 */
export default function useDocument(
	postType?: string | null,
	postId?: string | number | null
): { title: string; icon: IconType; isShared: boolean } {
	return useSelect(
		( select ) => {
			const { getCurrentTheme, getEditedEntityRecord } =
				select( coreStore );
			const record = getEditedEntityRecord(
				'postType',
				postType!,
				postId!
			) as { title?: string; area?: string } | undefined;
			const title = TEMPLATE_POST_TYPES.includes( postType! )
				? getTemplateInfo( {
						templateTypes:
							getCurrentTheme()?.default_template_types ?? [],
						template: record,
					} ).title
				: record?.title;
			return {
				title: stripHTML( title ?? '' ),
				icon: unlock( select( editorStore ) ).getPostIcon( postType!, {
					area: record?.area,
				} ),
				isShared:
					postType === PATTERN_POST_TYPE ||
					postType === TEMPLATE_PART_POST_TYPE,
			};
		},
		[ postType, postId ]
	);
}
