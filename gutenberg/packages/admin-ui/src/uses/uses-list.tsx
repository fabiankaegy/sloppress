import { _n, __, sprintf } from '@wordpress/i18n';
import { Link, Stack, Text } from '@wordpress/ui';
import type { UsesListProps } from './types';
import styles from './style.module.css';

/**
 * Shows where something is used, with the names of the first places.
 *
 * @param props         The props.
 * @param props.uses    The uses, from `getUses()`.
 * @param props.message The sentence above the names.
 * @param props.limit   How many names to show.
 */
export function UsesList( {
	uses,
	message = uses.message,
	limit = 5,
}: UsesListProps ) {
	const places = uses.state === 'maybe' ? uses.maybe : uses.items;
	const shown = places.slice( 0, limit );
	// The total also has places that the user can't see.
	const more =
		( uses.state === 'maybe' ? places.length : uses.total ) - shown.length;

	return (
		<Stack direction="column" gap="sm">
			<Text>{ message }</Text>
			{ shown.length > 0 && (
				<ul className={ styles.list }>
					{ shown.map( ( place, index ) => (
						<li key={ index }>
							{ place.title !== null && place.url ? (
								<Link href={ place.url } openInNewTab>
									{ place.title || __( '(no title)' ) }
								</Link>
							) : (
								( place.title ??
								__( 'Something that you can’t see' ) )
							) }
							{ 'reason' in place && (
								<Text
									variant="body-sm"
									className={ styles.reason }
								>
									{ String( place.reason ) }
								</Text>
							) }
						</li>
					) ) }
				</ul>
			) }
			{ more > 0 && (
				<Text>
					{ shown.length
						? sprintf(
								// translators: %d: Number of places that are not listed.
								_n( 'And %d more.', 'And %d more.', more ),
								more
							)
						: __( 'You can’t see these places.' ) }
				</Text>
			) }
		</Stack>
	);
}
