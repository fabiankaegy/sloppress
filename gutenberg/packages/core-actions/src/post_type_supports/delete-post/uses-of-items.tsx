import { getUses, UsesList } from '@wordpress/admin-ui';
import type { Uses } from '@wordpress/admin-ui';
import { useEffect, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, _n, sprintf } from '@wordpress/i18n';
import { getItemTitle } from '../../shared/utils';
import type { Pattern, Template, TemplatePart } from '../../shared/types';

type Item = Template | TemplatePart | Pattern;

const REQUESTS_AT_ONCE = 4;

/**
 * Finds out where some items are used.
 *
 * @param items The items.
 * @return The uses of each item, with `null` for those that could not be checked.
 *         `undefined` while it still looks.
 */
export function useUsesOfItems( items: Item[] ) {
	const [ uses, setUses ] = useState< ( Uses | null )[] >();

	useEffect( () => {
		let isCurrent = true;
		const results: ( Uses | null )[] = [];
		let next = 0;
		const work = async () => {
			while ( isCurrent && next < items.length ) {
				const index = next++;
				const { type, id } = items[ index ];
				results[ index ] = await getUses( type, id ).catch(
					() => null
				);
			}
		};
		Promise.all( Array.from( { length: REQUESTS_AT_ONCE }, work ) ).then(
			() => isCurrent && setUses( results )
		);
		return () => {
			isCurrent = false;
		};
		// The question is about the items that it was opened with.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	return uses;
}

interface UsesOfItemsProps {
	items: Item[];
	uses?: ( Uses | null )[];
}

/**
 * Shows where the items are used, before the question whether to delete them.
 *
 * @param props       The props.
 * @param props.items The items.
 * @param props.uses  Their uses, from `useUsesOfItems()`.
 */
export function UsesOfItems( { items, uses }: UsesOfItemsProps ) {
	const failed = __( 'Could not check where this is used.' );

	if ( ! uses ) {
		return <div role="status">{ __( 'Looking for uses…' ) }</div>;
	}
	if ( items.length === 1 ) {
		return uses[ 0 ] ? (
			<UsesList uses={ uses[ 0 ] } />
		) : (
			<div>{ failed }</div>
		);
	}

	const others = uses.filter( ( entry ) => entry?.state === 'none' );
	return (
		<>
			{ others.length < items.length && (
				<ul style={ { margin: 0, maxHeight: 240, overflow: 'auto' } }>
					{ items.map(
						( item, index ) =>
							uses[ index ]?.state !== 'none' && (
								<li key={ item.id }>
									<strong>
										{ decodeEntities(
											getItemTitle( item )
										) }
									</strong>
									<br />
									{ uses[ index ]?.message ?? failed }
								</li>
							)
					) }
				</ul>
			) }
			{ others.length === items.length && (
				<div>{ others[ 0 ]!.message }</div>
			) }
			{ others.length > 0 && others.length < items.length && (
				<div>
					{ sprintf(
						// translators: %d: Number of items.
						_n(
							'No uses found for %d other item. The code and the options of plugins were not checked.',
							'No uses found for %d other items. The code and the options of plugins were not checked.',
							others.length
						),
						others.length
					) }
				</div>
			) }
		</>
	);
}
