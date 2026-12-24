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
 * Whether an ID is not the number of a post, but the name of something that is a
 * file, such as `twentytwentyfive//home` or `my-theme/hero`.
 *
 * @param postId The ID.
 */
export const isFileId = ( postId: number | string | undefined ): boolean =>
	typeof postId === 'string' && Number.isNaN( Number( postId ) );

/**
 * Returns the address of the editor for a post.
 *
 * @param postId     Post ID, or the ID of a template, a template part or a pattern from a file.
 * @param revisionId Revision being previewed, if any.
 * @param postType   Post type, which only those need.
 *
 * @return Post edit URL.
 */
export function getPostEditURL(
	postId: number | string,
	revisionId?: number | null,
	postType?: string
): string {
	const siteDraft = new URLSearchParams( window.location.search ).get(
		'site-draft'
	);
	return addQueryArgs( 'post.php', {
		...( siteDraft && { 'site-draft': siteDraft } ),
		...( isTemplatePostType( postType ) || isFileId( postId )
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
 * @param postId   The post that someone comes from.
 *
 * @return URL of the list.
 */
export function getPostListURL(
	postType: string,
	args?: Record< string, string | number >,
	postId?: number | string
): string {
	if ( postType === 'wp_navigation' ) {
		return addQueryArgs( 'themes.php', {
			page: 'navigation',
			...( postId && { menu: postId } ),
		} );
	}
	if ( isTemplatePostType( postType ) ) {
		return addQueryArgs( 'themes.php', {
			page: 'templates',
			...( postType === 'wp_template_part' && { type: postType } ),
		} );
	}
	if ( postType === 'wp_block' ) {
		return addQueryArgs( 'themes.php', { page: 'patterns' } );
	}
	return addQueryArgs( 'edit.php', { ...args, post_type: postType } );
}
