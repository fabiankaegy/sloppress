import { getBlockBindingsSource } from '@wordpress/blocks';
import { useDispatch, useSelect } from '@wordpress/data';
import type { SelectFunction } from '@wordpress/data';
import { useEffect, useMemo } from '@wordpress/element';
import { getPlainText } from './html';
import { selectBitValue } from './select-value';
import { store as bitsStore } from './store';
import { getAvailableBits } from './utils';
import type { Bit, BlockContext } from './utils';

export type BitOption = {
	key: string;
	bit: Bit;
	label: string;
	/**
	 * The label of the source.
	 */
	group: string;
	/**
	 * The current value as plain text. Null when it is not known, such as in a
	 * template.
	 */
	preview: string | null;
};

/**
 * Returns the bits a writer can choose from, with their current values.
 *
 * @param context The context of the block that holds the text.
 */
export function useBitOptions( context: BlockContext ): BitOption[] {
	// Someone may have added a fact since the editor opened.
	const { invalidateResolution } = useDispatch( bitsStore );
	useEffect( () => {
		void invalidateResolution( 'getSiteFacts', [] );
	}, [ invalidateResolution ] );
	const siteFacts = useSelect(
		( select: SelectFunction ) => select( bitsStore ).getSiteFacts(),
		[]
	);

	const bits = useMemo(
		() => getAvailableBits( context ),
		// eslint-disable-next-line react-hooks/exhaustive-deps -- They are part of the bits.
		[ context, siteFacts ]
	);
	// An array of strings, so that it can be compared.
	const previews = useSelect(
		( select: SelectFunction ) =>
			bits.map( ( bit ) => selectBitValue( select, bit, context ) ),
		[ bits, context ]
	);
	return useMemo(
		() =>
			bits.map( ( bit, index ) => ( {
				// Part of an ID in the autocompleter.
				key: [ bit.name, ...Object.values( bit.field.args ) ]
					.join( '-' )
					.replace( /[^\w-]/g, '-' ),
				bit,
				label: bit.field.label,
				group: getBlockBindingsSource( bit.name )?.label ?? bit.name,
				preview:
					typeof previews[ index ] === 'string'
						? getPlainText( previews[ index ] )
						: null,
			} ) ),
		[ bits, previews ]
	);
}
