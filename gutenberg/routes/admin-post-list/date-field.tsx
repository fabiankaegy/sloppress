import type { Post } from '@wordpress/core-data';
import type { DataViewRenderFieldProps } from '@wordpress/dataviews';
import { dateI18n, getDate, getSettings } from '@wordpress/date';
import { __, sprintf } from '@wordpress/i18n';

function getTooltip( status: string, date: string ) {
	switch ( status ) {
		case 'publish':
			/* translators: %s: Date and time. */
			return sprintf( __( 'Published: %s' ), date );
		case 'future':
			/* translators: %s: Date and time. */
			return sprintf( __( 'Scheduled: %s' ), date );
		default:
			/* translators: %s: Date and time. */
			return sprintf( __( 'Modified: %s' ), date );
	}
}

/**
 * The date of a post. The registered field starts with what happened then, which the
 * column with the status next to it already says, so that is in the tooltip here.
 *
 * WordPress moves the date of a draft along when somebody saves it.
 *
 * @param props
 * @param props.item The post.
 */
export function PostDate( { item }: DataViewRenderFieldProps< Post > ) {
	const { formats } = getSettings();
	const date = getDate( item.date ?? null );
	return (
		<time
			dateTime={ dateI18n( 'c', date ) }
			title={ getTooltip(
				item.status ?? '',
				dateI18n( formats.datetime, date )
			) }
		>
			{ dateI18n( formats.datetimeAbbreviated, date ) }
		</time>
	);
}
