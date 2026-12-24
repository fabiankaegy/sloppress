import {
	privateApis as blockEditorPrivateApis,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { PanelBody } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { isOverridableBlock } from '../api';
import { getBlockOptions, getPatternBlocks } from '../api/pattern-options';
import { expandPresets, getOptionPresets } from '../api/pattern-option-presets';
import { unlock } from '../lock-unlock';

const { BlockQuickNavigation, getSlotDefinition } = unlock(
	blockEditorPrivateApis
);

/**
 * Lists the blocks of a pattern that its instances can change, whether that is with
 * overrides, options, or a slot.
 */
export default function OverridesPanel() {
	const clientIds = useSelect( ( select ) => {
		const { getBlocks, getSettings } = select( blockEditorStore );
		const supportedBlockTypes = Object.keys(
			getSettings()?.__experimentalBlockBindingsSupportedAttributes ?? {}
		);
		const presets = getOptionPresets( getSettings() );
		return getPatternBlocks( getBlocks() )
			.filter(
				( block ) =>
					( supportedBlockTypes.includes( block.name ) &&
						isOverridableBlock( block ) ) ||
					Object.keys(
						getBlockOptions(
							expandPresets( block.attributes, presets )
						)
					).length ||
					getSlotDefinition( block.attributes.metadata )
			)
			.map( ( { clientId } ) => clientId );
	}, [] );

	if ( ! clientIds.length ) {
		return null;
	}

	return (
		<PanelBody title={ __( 'Pattern instances' ) }>
			<BlockQuickNavigation clientIds={ clientIds } />
		</PanelBody>
	);
}
