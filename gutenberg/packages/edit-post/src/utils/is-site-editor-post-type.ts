import { isTemplatePostType } from './post-urls';

/**
 * Whether the editor was opened for a post type that the Site Editor was for.
 * Plugins that add something to both editors rely on only one of the two being
 * there, so this decides which of `wp.editPost` and `wp.editSite` renders.
 */
export const isSiteEditorPostType = isTemplatePostType(
	( window as { typenow?: string } ).typenow
);
