import { _x } from '@wordpress/i18n';
import type { FontsData } from './types';

/**
 * Returns the tabs of the screen: the fonts of the site, and the collections to install more from.
 *
 * @param screen The data of the screen.
 */
export function getNavigation( screen: FontsData ) {
	const getUrl = ( slug: string ) =>
		`${ screen.url }?collection=${ encodeURIComponent( slug ) }`;
	return {
		items: [
			{ label: _x( 'Library', 'Font library' ), href: screen.url },
			...screen.collections.map( ( { slug, label } ) => ( {
				label,
				href: getUrl( slug ),
			} ) ),
		],
		currentHref: screen.collection
			? getUrl( screen.collection.slug )
			: screen.url,
	};
}
