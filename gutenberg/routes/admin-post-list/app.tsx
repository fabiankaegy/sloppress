import { useMemo } from '@wordpress/element';
import { getCells, getTitleStatus } from './cells';
import { PostList } from './post-list';
import { rememberTermNames } from './terms-filter';
import type { PostListData, Screen } from './types';

/**
 * The list of posts, pages, or another post type, at the URL of the classic list:
 * `edit.php?post_type=page&post_status=draft&s=about&paged=2`.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.posts  The posts, and the view that they are for.
 */
export default function AdminPostList( {
	screen,
	posts: {
		view,
		isByRelevance,
		items,
		form,
		totalItems,
		totalPages,
		termNames,
	},
}: {
	screen: Screen;
	posts: PostListData;
} ) {
	// Before the filters show them.
	rememberTermNames( termNames );
	return (
		<PostList
			screen={ screen }
			view={ view }
			isByRelevance={ isByRelevance }
			form={ form }
			pagination={ useMemo(
				() => ( { totalItems, totalPages } ),
				[ totalItems, totalPages ]
			) }
			items={ useMemo(
				() =>
					items.map( ( post ) => ( {
						...post,
						statusLabel: getTitleStatus( post, view, screen ),
						cells: getCells( post, view, screen ),
					} ) ),
				[ items, view, screen ]
			) }
		/>
	);
}
