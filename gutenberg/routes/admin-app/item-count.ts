import { __, _n, sprintf } from '@wordpress/i18n';

/** What the items of a list are, with `%s` for how many: "%s category" and "%s categories". */
export type ItemWords = [ one: string, several: string ];

/**
 * Returns the number of items with the word for them, such as "3 categories".
 *
 * @param count The number of items.
 * @param words What they are. Otherwise, they are items.
 */
export const getItems = ( count: number, words?: ItemWords | null ) =>
	(
		words?.[ count === 1 ? 0 : 1 ] ??
		/* translators: %s: Number of items. */
		_n( '%s item', '%s items', count )
	).replace( '%s', count.toLocaleString() );

/**
 * Returns the text for the `count` of a list.
 *
 * @param shown The number of items on the page.
 * @param total The number of all items.
 * @param words What they are.
 */
export const getItemCount = (
	shown: number,
	total: number,
	words?: ItemWords | null
) =>
	shown < total
		? sprintf(
				/* translators: 1: Number of items on the page. 2: Number of all items and what they are, such as "50 patterns". */
				__( 'Showing %1$s of %2$s' ),
				shown.toLocaleString(),
				getItems( total, words )
			)
		: getItems( total, words );
