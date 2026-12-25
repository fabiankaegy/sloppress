import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import { getUses } from './get-uses';
import type { Uses, UsesOfItemProps } from './types';
import { UsesList } from './uses-list';

/**
 * Loads where an item is used, and shows it with the names of the places.
 *
 * @param props       The props.
 * @param props.type  The post type, such as `wp_block`.
 * @param props.id    The ID. For a pattern from a file, it is the name.
 * @param props.limit How many names to show.
 */
export function UsesOfItem( { type, id, limit }: UsesOfItemProps ) {
	const [ loaded, setLoaded ] = useState< {
		key: string;
		uses: Uses | null;
	} >();
	const key = `${ type }:${ id }`;

	useEffect( () => {
		let isCurrent = true;
		getUses( type, id )
			.catch( () => null )
			.then( ( uses ) => isCurrent && setLoaded( { key, uses } ) );
		return () => {
			isCurrent = false;
		};
	}, [ type, id, key ] );

	if ( loaded?.key !== key ) {
		return <Text role="status">{ __( 'Looking for uses…' ) }</Text>;
	}
	return loaded.uses ? (
		<UsesList uses={ loaded.uses } limit={ limit } />
	) : (
		<Text>{ __( 'Could not check where this is used.' ) }</Text>
	);
}
