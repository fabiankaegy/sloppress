import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { canOutlivePage, RequestError } from '@wordpress/routes-admin-app';
import type { Draft } from './types';

/** The drafts that show, and one more to know that there are others. */
const MAX_DRAFTS = 4;

export const addDraft = ( drafts: Draft[], draft: Draft ): Draft[] =>
	[ draft, ...drafts.filter( ( { id } ) => id !== draft.id ) ].slice(
		0,
		MAX_DRAFTS
	);

const escapeText = ( text: string ) =>
	text
		.replaceAll( '&', '&amp;' )
		.replaceAll( '<', '&lt;' )
		.replaceAll( '>', '&gt;' );

/**
 * Turns text into paragraph blocks. An empty line starts another one.
 *
 * @param text The text.
 */
export const getBlocks = ( text: string ) =>
	text
		.split( /\n\s*\n/ )
		.map( ( paragraph ) => paragraph.trim() )
		.filter( Boolean )
		.map(
			( paragraph ) =>
				`<!-- wp:paragraph -->\n<p>${ escapeText( paragraph ).replaceAll( '\n', '<br>' ) }</p>\n<!-- /wp:paragraph -->`
		)
		.join( '\n\n' );

/**
 * Saves a draft.
 *
 * @param draft The draft, as it shows until then.
 * @param title The title.
 * @param text  The text.
 * @return The draft, with its ID and its link.
 */
export async function saveDraft(
	draft: Draft,
	title: string,
	text: string
): Promise< Draft > {
	const data = { status: 'draft', title, content: getBlocks( text ) };
	try {
		const { id } = await apiFetch< { id: number } >( {
			path: '/wp/v2/posts',
			method: 'POST',
			data,
			keepalive: canOutlivePage( JSON.stringify( data ) ),
		} );
		return { ...draft, id, href: `post.php?post=${ id }&action=edit` };
	} catch ( error ) {
		throw new RequestError(
			( error as Error ).message || __( 'An unknown error occurred.' )
		);
	}
}
