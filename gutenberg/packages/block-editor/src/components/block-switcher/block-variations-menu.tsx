import {
	getBlockMenuDefaultClassName,
	store as blocksStore,
} from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { MenuGroup, MenuItem } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { check } from '@wordpress/icons';
import BlockIcon from '../block-icon';

/**
 * All variations that a block can turn into, for example the levels of a
 * heading. The current one has a check.
 *
 * @param props
 * @param props.block
 * @param props.onSelect Called with the name of another variation.
 * @param props.onClose
 */
export default function BlockVariationsMenu( {
	block,
	onSelect,
	onClose,
}: {
	block: Block;
	onSelect: ( name: string ) => void;
	onClose: () => void;
} ) {
	const { variations, activeName } = useSelect(
		( select ) => {
			const { getActiveBlockVariation, getBlockVariations } =
				select( blocksStore );
			return {
				variations: getBlockVariations( block.name, 'transform' ),
				activeName: getActiveBlockVariation(
					block.name,
					block.attributes
				)?.name,
			};
		},
		[ block ]
	);
	return (
		<MenuGroup>
			{ variations?.map( ( { name, icon, title } ) => {
				const isActive = name === activeName;
				return (
					<MenuItem
						key={ name }
						className={ getBlockMenuDefaultClassName( name ) }
						role="menuitemradio"
						isSelected={ isActive }
						icon={ isActive ? check : null }
						onClick={ () =>
							isActive ? onClose() : onSelect( name )
						}
					>
						<BlockIcon icon={ icon } showColors />
						{ title }
					</MenuItem>
				);
			} ) }
		</MenuGroup>
	);
}
