import { store as coreStore } from '@wordpress/core-data';
import type { PostStatusObject } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import type { Option } from '@wordpress/dataviews';
import { useMemo } from '@wordpress/element';

/**
 * Returns the statuses of the field, and always the one that the post has.
 *
 * Many plugins register a status without offering it for a post type. The posts
 * that have it still need its label, which only the REST API knows.
 *
 * @param elements The statuses that the field offers.
 * @param value    The status of the post.
 * @return The statuses. The label is empty until it is loaded.
 */
export default function useStatusElements(
	elements: Option[] | undefined,
	value: string | undefined
): Option[] {
	const isKnown =
		! value || !! elements?.some( ( element ) => element.value === value );
	const label = useSelect(
		( select ) => {
			if ( isKnown ) {
				return undefined;
			}
			const { getEntityRecords, hasFinishedResolution } =
				select( coreStore );
			const status = getEntityRecords< PostStatusObject >(
				'root',
				'status'
			)?.find( ( { slug } ) => slug === value );
			const hasResolved = hasFinishedResolution( 'getEntityRecords', [
				'root',
				'status',
			] );
			return status?.name || ( hasResolved ? value : '' );
		},
		[ isKnown, value ]
	);
	return useMemo( () => {
		const all = [ ...( elements ?? [] ) ];
		if ( ! isKnown ) {
			// Next to the steps of plugins that do offer theirs.
			const pending = all.findIndex( ( e ) => e.value === 'pending' );
			all.splice( pending + 1, 0, { value, label: label ?? '' } );
		}
		return all;
	}, [ elements, isKnown, value, label ] );
}
