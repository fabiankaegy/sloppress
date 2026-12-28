import { getPlainText, getReadableLines } from '@wordpress/admin-ui';
import type { ChangeData } from './types';

/**
 * Shows the place of a change in the page, and marks it. The page is the one that visitors see now: nothing of a proposal
 * is in it, and the mark is only a color behind the text that is there.
 *
 * @param page   The page.
 * @param change The change.
 */
export function showPlace( page: Document, change: ChangeData ) {
	const when = change.status === 'published' ? 'after' : 'before';
	const normalize = ( text: string ) => text.replace( /\s+/g, ' ' ).trim();
	for ( const { diff } of change.fields ) {
		for ( const { isChanged, parts } of getReadableLines( diff ) ) {
			const text = normalize( getPlainText( parts, when ) );
			const element =
				isChanged && text
					? Array.from(
							page.querySelectorAll(
								'p, h1, h2, h3, h4, h5, h6, li, td, figcaption, a'
							)
						).find( ( { textContent } ) =>
							normalize( textContent ).includes( text )
						)
					: undefined;
			if ( element ) {
				element.scrollIntoView( { block: 'center' } );
				const color =
					'color-mix(in srgb, currentColor 9%, transparent)';
				Object.assign( ( element as HTMLElement ).style, {
					backgroundColor: color,
					boxShadow: `0 0 0 0.4em ${ color }`,
				} );
				return;
			}
		}
	}
}
