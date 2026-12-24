import { store as coreDataStore } from '@wordpress/core-data';
import type { Block } from '@wordpress/core-data';
import { resolveSelect } from '@wordpress/data';

type PatternRecord = Block< 'edit' >;

/**
 * Loads the synced patterns that the content uses, and the ones inside of them, so that
 * the editor has all of them when it opens. The server preloads the requests.
 *
 * @param content Block markup.
 * @param seen    The patterns that were found already.
 */
export async function preloadSyncedPatterns(
	content: string = '',
	seen = new Set< string >()
) {
	// Block comments escape `--`, so the first one always ends the attributes.
	const refs = Array.from(
		content.matchAll(
			/<!-- wp:block (?:(?!-->).)*?"ref":(?:"([^"]+)"|(\d+))/g
		),
		( [ , slug, id ] ) => slug ?? id
	).filter( ( ref ) => ! seen.has( ref ) );

	await Promise.all(
		refs.map( async ( ref ) => {
			if ( seen.has( ref ) ) {
				return;
			}
			seen.add( ref );
			try {
				// The same arguments as in the `edit.tsx` of `core/block`.
				const record = await resolveSelect(
					coreDataStore
				).getEntityRecord< PatternRecord >(
					'postType',
					'wp_block',
					ref,
					{ context: 'view' }
				);
				await preloadSyncedPatterns( record?.content?.raw, seen );
			} catch {
				// The block says so when its pattern is missing.
			}
		} )
	);
}
