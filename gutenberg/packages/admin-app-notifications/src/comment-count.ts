import { _n, sprintf } from '@wordpress/i18n';
import type { Item } from './types';

/**
 * Changes the number of comments that wait in the admin menu and in the toolbar. The server only sends it
 * again with another screen.
 *
 * @param item       The notification. Only one about a comment changes the number.
 * @param item.kind  Its kind.
 * @param difference How many more there are.
 */
export function changePendingComments( { kind }: Item, difference: number ) {
	if ( kind !== 'core/comment' ) {
		return;
	}
	for ( const count of document.querySelectorAll(
		'#adminmenu .pending-count, #wpadminbar .pending-count'
	) ) {
		const number = Math.max(
			0,
			Number( count.textContent.replace( /\D/g, '' ) ) + difference
		);
		const text = number.toLocaleString(
			document.documentElement.lang || undefined
		);
		count.textContent = text;
		count
			.closest( '.awaiting-mod' )
			?.classList.toggle( 'count-0', ! number );
		// For screen readers.
		const label = count.parentElement?.querySelector(
			'.comments-in-moderation-text'
		);
		if ( label ) {
			label.textContent = sprintf(
				/* translators: %s: Number of comments. */
				_n(
					'%s Comment in moderation',
					'%s Comments in moderation',
					number
				),
				text
			);
		}
	}
}
