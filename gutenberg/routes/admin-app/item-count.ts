import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Returns the text for the `count` of a list.
 *
 * @param shown The number of items on the page.
 * @param total The number of all items.
 */
export function getItemCount( shown: number, total: number ) {
	return shown < total
		? sprintf(
				/* translators: 1: Number of items on the page. 2: Number of all items. */
				__( 'Showing %1$s of %2$s items' ),
				shown.toLocaleString(),
				total.toLocaleString()
			)
		: sprintf(
				/* translators: %s: Number of items. */
				_n( '%s item', '%s items', total ),
				total.toLocaleString()
			);
}
