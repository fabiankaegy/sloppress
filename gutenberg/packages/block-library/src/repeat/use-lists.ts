import {
	getBlockBindingsSources,
	type BlockBindingsSourceField,
} from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import type { ListOption } from './types';

type Field = {
	label: string;
	args?: Record< string, unknown >;
	items?: BlockBindingsSourceField[];
};

/**
 * Returns the lists that the block can show in its place.
 *
 * @param context The context of the block.
 */
export function useLists( context: Record< string, unknown > ): ListOption[] {
	// As text, so that it can be compared.
	const lists = useSelect(
		( select ) =>
			JSON.stringify(
				Object.entries( getBlockBindingsSources() ).flatMap(
					( [ source, { getFieldsList } ] ) =>
						(
							( getFieldsList?.( { select, context } ) ??
								[] ) as Field[]
						 )
							.filter( ( { items } ) => items )
							.map( ( { label, args, items } ) => ( {
								label,
								binding: { source, args },
								fields: items,
							} ) )
				)
			),
		[ context ]
	);
	return useMemo( () => JSON.parse( lists ), [ lists ] );
}
