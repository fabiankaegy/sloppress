import type { Field } from '@wordpress/dataviews';
import { _n, sprintf } from '@wordpress/i18n';
import { Link } from '@wordpress/ui';
import type { Values } from './types';

/**
 * The number of the revisions or comments of a post, which leads to their screen.
 *
 * @param props
 * @param props.item  The post.
 * @param props.field The field.
 */
export function CountLink( {
	item,
	field,
}: {
	item: Values;
	field: Pick< Field< Values >, 'id' >;
} ) {
	const { count, url } = item[ field.id ];
	const label =
		field.id === 'comments'
			? /* translators: %s: Number of comments. */
				_n( '%s comment', '%s comments', count )
			: /* translators: %s: Number of revisions. */
				_n( '%s revision', '%s revisions', count );
	return (
		<Link href={ url } aria-label={ sprintf( label, count ) }>
			{ count }
		</Link>
	);
}
