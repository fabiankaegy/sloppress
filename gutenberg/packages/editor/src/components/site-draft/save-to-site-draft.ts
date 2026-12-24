import { store as coreStore } from '@wordpress/core-data';
import { useRegistry } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import apiFetch from '@wordpress/api-fetch';
import { store as editorStore } from '../../store';

/** What PHP says about site drafts, for the editor of something that they can change. */
export interface SiteDraftSettings {
	/** The site draft that the editor works with, as its ID and its key, or an empty string. */
	open: string;
	/** The name of that site draft, and the address of its review. */
	title: string;
	url: string;
	/** The posts that it changes. */
	posts: number[];
	/** The name of the parameter in addresses. */
	parameter: string;
	/** Those that the user can add to. */
	drafts: { title: string; value: string }[];
}

interface DirtyRecord {
	kind: string;
	name: string;
	key: string | number;
	title: string;
}

declare global {
	interface Window {
		_wpSiteDraft?: SiteDraftSettings;
		_wpMetaBoxUrl?: string;
	}
}

/**
 * Whether a site draft can have something. Settings, such as the title of the
 * site, are always live.
 *
 * @param record      What changed.
 * @param record.kind The kind of the entity.
 * @param record.name The name of the entity.
 */
export const isSupported = ( { kind, name }: DirtyRecord ) =>
	kind === 'postType' || name === 'globalStyles';

/**
 * Returns a function that saves everything that changed in the editor to a site
 * draft, and then opens the site draft. The live site stays as it is.
 */
export function useSaveToSiteDraft() {
	const registry = useRegistry();
	return async ( target: { value: string } | { newTitle: string } ) => {
		const { createErrorNotice } = registry.dispatch( noticesStore );
		const records = registry
			.select( coreStore )
			.__experimentalGetDirtyEntityRecords() as DirtyRecord[];
		const unsupported = records.find(
			( record ) => ! isSupported( record )
		);
		if ( unsupported ) {
			createErrorNotice(
				sprintf(
					/* translators: %s: Name of what changed, such as "Site title". */
					__(
						'“%s” can not be in a site draft. Save or undo this change first. Nothing was saved.'
					),
					unsupported.title
				),
				{ id: 'site-draft' }
			);
			return;
		}
		const post = registry.select( editorStore );
		const settings = window._wpSiteDraft!;
		const metaBoxUrl = window._wpMetaBoxUrl;
		try {
			let value = 'value' in target ? target.value : '';
			if ( 'newTitle' in target ) {
				const { link } = await apiFetch< { link: string } >( {
					path: '/wp/v2/site-drafts',
					method: 'POST',
					data: { title: target.newTitle },
				} );
				value = new URL( link ).searchParams.get( settings.parameter )!;
			}
			const [ id ] = value.split( '-' );

			// From here on, everything that the editor saves goes to the site draft.
			settings.open = value;
			if ( metaBoxUrl ) {
				window._wpMetaBoxUrl = `${ metaBoxUrl }&${ settings.parameter }=${ value }`;
			}
			const type = post.getCurrentPostType();
			const postId = post.getCurrentPostId();
			for ( const { kind, name, key } of records ) {
				if ( name !== type || String( key ) !== String( postId ) ) {
					await registry
						.dispatch( coreStore )
						.saveEditedEntityRecord( kind, name, key, {
							throwOnError: true,
						} );
				}
			}
			await registry.dispatch( editorStore ).savePost();
			if ( post.didPostSaveRequestFail() ) {
				// The editor shows why.
				throw null;
			}
			const url = new URL( window.location.href );
			url.searchParams.set( settings.parameter, id );
			window.location.assign( url );
		} catch ( error ) {
			settings.open = '';
			window._wpMetaBoxUrl = metaBoxUrl;
			if ( error ) {
				createErrorNotice(
					( error as Error ).message ||
						__( 'That did not work. Nothing was saved.' ),
					{ id: 'site-draft' }
				);
			}
		}
	};
}
