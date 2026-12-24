import { addQueryArgs } from '@wordpress/url';

/**
 * Post types whose posts have an ID such as `twentytwentyfive//home`, because
 * most of them are files of the theme.
 */
const TEMPLATE_POST_TYPES = [ 'wp_template', 'wp_template_part' ];

export function isTemplatePostType( postType: string | undefined ): boolean {
	return TEMPLATE_POST_TYPES.includes( postType! );
}

/**
 * Returns the address of the editor for a post.
 *
 * @param postId     Post ID, or the ID of a template or template part.
 * @param revisionId Revision being previewed, if any.
 * @param postType   Post type, which only templates and template parts need.
 *
 * @return Post edit URL.
 */
export function getPostEditURL(
	postId: number | string,
	revisionId?: number | null,
	postType?: string
): string {
	return addQueryArgs( 'post.php', {
		...( isTemplatePostType( postType )
			? { post_type: postType, template: postId }
			: { post: postId } ),
		action: 'edit',
		...( revisionId && { revision: revisionId } ),
	} );
}

/**
 * Returns the address of the list that a post is in.
 *
 * @param postType Post type.
 * @param args     More arguments for `edit.php`, such as what happened to the post.
 *
 * @return URL of the list.
 */
export function getPostListURL(
	postType: string,
	args?: Record< string, string | number >
): string {
	if ( postType === 'wp_template' ) {
		return addQueryArgs( 'site-editor.php', { p: '/template' } );
	}
	if ( postType === 'wp_template_part' ) {
		return addQueryArgs( 'site-editor.php', {
			p: '/pattern',
			postType,
		} );
	}
	return addQueryArgs( 'edit.php', { ...args, post_type: postType } );
}
