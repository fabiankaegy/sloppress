import {
	PanelBody,
	__experimentalUseSlotFills as useSlotFills,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import {
	default as InspectorControls,
	InspectorAdvancedControls,
} from '../inspector-controls';
import { PrivateInspectorControlsAllowedBlocks } from '../inspector-controls/groups';
import ExtensiblePanel from '../inspector-controls/extensible-panel';
import { ExtendPanelContext } from '../one-column-inspector/menu';
import { PanelBodySection } from '../one-column-inspector/section';
import { store as blockEditorStore } from '../../store';
import type { AdvancedControlsProps } from './types';

const keepPanel = ( panel: ReactNode ) => panel;

const AdvancedControls = ( { initialOpen = false }: AdvancedControlsProps ) => {
	const fills = useSlotFills( InspectorAdvancedControls.slotName );
	const privateFills = useSlotFills(
		PrivateInspectorControlsAllowedBlocks.name
	);
	const { clientId, blockName } = useSelect( ( select ) => {
		const { getBlockName, getSelectedBlockClientIds } =
			select( blockEditorStore );
		const [ id ] = getSelectedBlockClientIds();
		return { clientId: id, blockName: getBlockName( id ) };
	}, [] );
	const hasFills = Boolean( fills && fills.length );
	const hasPrivateFills = Boolean( privateFills && privateFills.length );

	if ( ! hasFills && ! hasPrivateFills ) {
		return null;
	}

	const panel = (
		<PanelBody
			className="block-editor-block-inspector__advanced"
			title={ __( 'Advanced' ) }
			initialOpen={ initialOpen }
		>
			<InspectorControls.Slot group="advanced" />
			<PrivateInspectorControlsAllowedBlocks.Slot />
		</PanelBody>
	);

	return (
		<PanelBodySection name="advanced" panel={ panel }>
			{ ( section ) => (
				// It is a section already.
				<ExtendPanelContext.Provider value={ keepPanel }>
					<ExtensiblePanel
						name="advanced"
						blockName={ blockName }
						clientId={ clientId }
						panel={ section }
					/>
				</ExtendPanelContext.Provider>
			) }
		</PanelBodySection>
	);
};

export default AdvancedControls;
