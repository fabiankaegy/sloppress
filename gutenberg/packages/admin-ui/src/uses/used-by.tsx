import { Fragment } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from '@wordpress/ui';
import type { UsedByProps } from './types';
import styles from './style.module.css';

/**
 * Tells in a line how much something is used, such as "3 pages, 1 template".
 *
 * @param props              The props.
 * @param props.usedBy       The uses, `undefined` while they load.
 * @param props.onShowPlaces Shows the names of the places.
 * @param props.isCompact    Whether to only show the first type of places.
 */
export function UsedBy( { usedBy, onShowPlaces, isCompact }: UsedByProps ) {
	if ( usedBy === null ) {
		return null;
	}
	if ( ! usedBy ) {
		// Keeps the space, so that nothing moves when the uses are there.
		return <span aria-busy="true">&nbsp;</span>;
	}

	const showPlaces = ( label: string ) =>
		onShowPlaces ? (
			<button
				type="button"
				className={ styles.button }
				onClick={ onShowPlaces }
			>
				{ label }
			</button>
		) : (
			label
		);

	if ( usedBy.state === 'none' ) {
		return __( 'No uses found' );
	}
	if ( usedBy.state === 'counting' ) {
		return __( 'Still counting' );
	}
	if ( usedBy.state === 'maybe' ) {
		return showPlaces( __( 'Maybe used' ) );
	}

	const { rule, total, counts } = usedBy;
	const places = isCompact ? usedBy.places.slice( 0, 1 ) : usedBy.places;
	const more =
		total - places.reduce( ( sum, { type } ) => sum + counts[ type ], 0 );
	return (
		<>
			{ rule }
			{ places.map( ( { type, label, url }, index ) => (
				<Fragment key={ type }>
					{ ( index > 0 || rule ) && `${ __( ',' ) } ` }
					{ url ? (
						<Link href={ url } tone="neutral">
							{ label }
						</Link>
					) : (
						showPlaces( label )
					) }
				</Fragment>
			) ) }
			{ more > 0 && (
				<>
					{ `${ __( ',' ) } ` }
					{ showPlaces(
						// translators: %d: Number of places that are not listed.
						sprintf( _n( '%d more', '%d more', more ), more )
					) }
				</>
			) }
		</>
	);
}
