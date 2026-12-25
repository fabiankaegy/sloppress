import { dateI18n, getSettings } from '@wordpress/date';
import { __, _x, sprintf } from '@wordpress/i18n';

const DAY = 24 * 60 * 60 * 1000;

/**
 * Returns a date like the classic widgets do: "Today, 3:45 pm", or "Mar 4th, 3:45 pm".
 *
 * @param date The date.
 */
export function formatDate( date: string ): string {
	const getDay = ( time: number | string ) => dateI18n( 'Y-m-d', time );
	const now = Date.now();
	const day = getDay( date );
	let label;
	if ( day === getDay( now ) ) {
		label = __( 'Today' );
	} else if ( day === getDay( now + DAY ) ) {
		label = __( 'Tomorrow' );
	} else if ( day === getDay( now - DAY ) ) {
		label = __( 'Yesterday' );
	} else if ( day.slice( 0, 4 ) === getDay( now ).slice( 0, 4 ) ) {
		label = dateI18n( __( 'M jS' ), date );
	} else {
		return dateI18n( __( 'M jS Y' ), date );
	}
	return sprintf(
		/* translators: 1: Relative date, 2: Time. */
		_x( '%1$s, %2$s', 'dashboard' ),
		label,
		dateI18n( getSettings().formats.time, date )
	);
}

/**
 * Returns a number as the user writes it.
 *
 * @param number The number.
 */
export const formatNumber = ( number: number ): string =>
	new Intl.NumberFormat(
		getSettings().l10n.locale.replace( '_', '-' )
	).format( number );
