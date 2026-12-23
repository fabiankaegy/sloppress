import { resolveSelect, select } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { store as editorStore } from '@wordpress/editor';
import { unlock } from '@wordpress/routes-lock-unlock';
import { getViewParams, loadListQuery, type ListSearch } from './list-view';
import { loadScreen } from './screen-data';

declare global {
	interface Window {
		/** The post type of the admin screen, which WordPress prints. */
		typenow?: string;
		/** The ID of the admin screen, which WordPress prints. */
		pagenow?: string;
	}
}

/**
 * The list of posts, pages, or another post type, at the URL of the classic
 * list: `edit.php?post_type=page&post_status=draft&s=about&paged=2`.
 */
export const route = {
	title: async ( { search }: { search: ListSearch } ) => {
		const postType = search.post_type ?? 'post';
		await loadScreen( postType );
		const object = await resolveSelect( coreStore ).getPostType( postType );
		return object?.labels?.name;
	},

	loader: async ( { search }: { search: ListSearch } ) => {
		const postType = search.post_type ?? 'post';
		// It also has the responses of the requests below.
		const screen = await loadScreen( postType );
		if ( screen.needsPageLoad ) {
			return { screen };
		}

		const [ config, postTypeObject ] = await Promise.all( [
			resolveSelect( coreStore ).getViewConfig( 'postType', postType ),
			resolveSelect( coreStore ).getPostType( postType ),
			// The screen reports it when the fields fail to load.
			unlock( resolveSelect( editorStore ) )
				.getEntityFields( 'postType', postType )
				.catch( () => {} ),
		] );
		// The request fails for a post type without taxonomies.
		const taxonomies = postTypeObject?.taxonomies?.length
			? await resolveSelect( coreStore ).getTaxonomies( {
					type: postType,
				} )
			: null;
		const query = await loadListQuery(
			getViewParams( config ?? {}, screen, taxonomies, search ),
			postType,
			taxonomies
		);

		// Coming from another screen, that screen stays until the posts are here.
		// Posts from an earlier visit show right away, and update in place.
		const args = [ 'postType', postType, query ] as const;
		const hasPosts = !! select( coreStore ).getEntityRecords( ...args );
		const posts = resolveSelect( coreStore ).getEntityRecords( ...args );
		if ( window.typenow !== postType && ! hasPosts ) {
			await posts;
		}

		return { screen };
	},
};
