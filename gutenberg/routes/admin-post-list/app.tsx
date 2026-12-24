// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import {
	wp_admin_app_get_post_list_form,
	wp_admin_app_get_post_list_screen,
	wp_admin_app_get_posts,
} from 'wordpress';
import * as serverFunctions from './actions';
import { getCells, getTitleStatus } from './cells';
import { getView, getViewLayers, isSortedByRelevance } from './list-view';
import { PostList } from './post-list';
import { PostPane } from './post-pane';

/**
 * The list of posts, pages, or another post type, at the URL of the classic list:
 * `edit.php?post_type=page&post_status=draft&s=about&paged=2`.
 *
 * It renders in PHP. The browser gets the cells as they are, and only runs what is
 * around them.
 *
 * @param props
 * @param props.postType The post type.
 */
export default function AdminPostList( { postType }: { postType: string } ) {
	const screen = wp_admin_app_get_post_list_screen( postType );
	const view = getView( screen );
	const { items, ...pagination } = wp_admin_app_get_posts(
		postType,
		view,
		isSortedByRelevance( view, getViewLayers( screen ).defaultView )
	);

	const getForm = ( id: number ) =>
		wp_admin_app_get_post_list_form( postType, screen.nonce, id );
	const { edit } = screen.search;
	const isNew = edit === 'new';
	const form =
		( screen.hasForm &&
			! isNew &&
			( ( edit && getForm( parseInt( edit, 10 ) || 0 ) ) ||
				// A list opens with its first post.
				( view.type === 'list' &&
					items[ 0 ] &&
					getForm( items[ 0 ].id ) ) ) ) ||
		null;

	return (
		<PostList
			key={ postType }
			screen={ screen }
			view={ view }
			pagination={ pagination }
			detail={ form && { id: form.id, form: <PostPane data={ form } /> } }
			serverFunctions={ { ...serverFunctions } }
			items={ items.map( ( post ) => ( {
				id: post.id,
				title: post.title,
				level: post.level,
				status: post.status,
				statusLabel: getTitleStatus( post, view, screen ),
				states: post.states,
				actions: post.actions,
				link: post.link,
				revisions: post.revisions,
				order: post.order,
				rowActions: post.rowActions,
				record: post.record,
				sitePage: post.sitePage,
				editUrl: post.editUrl,
				cells: getCells( post, view, screen ),
			} ) ) }
		/>
	);
}
