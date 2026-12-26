import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { InputControl, Stack } from '@wordpress/ui';
import { cleanEmptyObject } from '../../hooks/utils';
import { store as blockEditorStore } from '../../store';
import type { BlockAttributes } from '../../store/types';
import { getValueFromObjectPath, setImmutably } from '../../utils/object';

/**
 * How many columns and rows of the grid a card has in a state, such as two columns for the first
 * post. Only for a card in a list with a grid.
 *
 * @param props          Component props.
 * @param props.clientId The selected block.
 * @param props.name     Name of the state.
 */
export default function StateSpans( {
	clientId,
	name,
}: {
	clientId: string;
	name: string;
} ) {
	const { isInGrid, columnCount, style } = useSelect(
		( select ) => {
			const { getBlockAttributes, getBlockName, getBlockRootClientId } =
				select( blockEditorStore );
			const rootClientId = getBlockRootClientId( clientId );
			const layout = (
				rootClientId &&
				getBlockName( rootClientId ) === 'core/post-template'
					? getBlockAttributes( rootClientId )?.layout
					: undefined
			) as { type?: string; columnCount?: number } | undefined;
			return {
				isInGrid: layout?.type === 'grid',
				columnCount: layout?.columnCount,
				style: getBlockAttributes( clientId )?.style as
					Record< string, unknown > | undefined,
			};
		},
		[ clientId ]
	);
	const { updateBlockAttributes } = useDispatch( blockEditorStore );
	if ( ! isInGrid ) {
		return null;
	}

	const getControl = ( label: string, key: string, max?: number ) => {
		const path = [ name, 'layout', key ];
		const span = getValueFromObjectPath( style, path ) as
			number | undefined;
		return (
			<div style={ { width: '50%', minWidth: 0 } }>
				<InputControl
					label={ label }
					type="number"
					min={ 1 }
					max={ max }
					value={ String( span ?? 1 ) }
					onValueChange={ ( value ) => {
						const next = Math.min(
							parseInt( value, 10 ) || 1,
							max ?? Infinity
						);
						updateBlockAttributes( clientId, {
							style: cleanEmptyObject(
								setImmutably(
									style ?? {},
									path,
									next > 1 ? next : undefined
								)
							),
						} as BlockAttributes );
					} }
				/>
			</div>
		);
	};

	return (
		<Stack direction="row" gap="sm">
			{ getControl( __( 'Column span' ), 'columnSpan', columnCount ) }
			{ getControl( __( 'Row span' ), 'rowSpan' ) }
		</Stack>
	);
}
