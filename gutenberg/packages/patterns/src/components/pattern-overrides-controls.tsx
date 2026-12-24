import { useState } from '@wordpress/element';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { getBlockBindingsSource } from '@wordpress/blocks';
import { __experimentalToolsPanelItem as ToolsPanelItem } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { SwitchControl } from '@wordpress/ui';
import { PATTERN_OVERRIDES_BINDING_SOURCE } from '../constants';
import {
	AllowOverridesModal,
	DisallowOverridesModal,
} from './allow-overrides-modal';
import type { BlockMetadata } from '../types';
import type { PatternOverridesControlsProps } from './types';

/**
 * Enables or disables overrides in the metadata of a block.
 */
export function setOverrides(
	{ bindings, ...metadata }: BlockMetadata,
	isEnabled: boolean
): BlockMetadata {
	const { __default: previous, ...others } = bindings ?? {};
	const next = isEnabled
		? { ...others, __default: { source: PATTERN_OVERRIDES_BINDING_SOURCE } }
		: others;
	return Object.keys( next ).length
		? { ...metadata, bindings: next }
		: metadata;
}

/**
 * Whether instances can change the content of a block.
 */
export const hasOverrides = ( metadata?: BlockMetadata ) =>
	!! metadata?.name &&
	metadata.bindings?.__default?.source === PATTERN_OVERRIDES_BINDING_SOURCE;

function PatternOverridesControls( {
	clientId,
	attributes,
	name: blockName,
	onChange,
}: PatternOverridesControlsProps ) {
	const [ showAllowOverridesModal, setShowAllowOverridesModal ] =
		useState( false );
	const [ showDisallowOverridesModal, setShowDisallowOverridesModal ] =
		useState( false );

	const isSupported = useSelect(
		( select ) =>
			!! getBlockBindingsSource( PATTERN_OVERRIDES_BINDING_SOURCE ) &&
			!! (
				select( blockEditorStore ).getSettings()
					.__experimentalBlockBindingsSupportedAttributes as
					Record< string, unknown > | undefined
			 )?.[ blockName ],
		[ blockName ]
	);

	const metadata = attributes.metadata ?? {};
	const defaultSource = metadata.bindings?.__default?.source;
	const isConnectedToOtherSources =
		defaultSource && defaultSource !== PATTERN_OVERRIDES_BINDING_SOURCE;

	// Avoid overwriting other (e.g. meta) bindings.
	if ( ! isSupported || isConnectedToOtherSources ) {
		return null;
	}

	const isEnabled = hasOverrides( metadata );
	const hasUnsupportedImageAttributes =
		blockName === 'core/image' && !! attributes.href?.length;

	const helpText =
		! isEnabled && hasUnsupportedImageAttributes
			? __(
					`Overrides currently don't support image links. Remove the link first before enabling overrides.`
				)
			: __(
					'Allow changes to this block throughout instances of this pattern.'
				);

	return (
		<>
			<ToolsPanelItem
				label={ __( 'Overrides' ) }
				panelId={ clientId }
				isShownByDefault
				hasValue={ () => isEnabled }
				onDeselect={ () => onChange( setOverrides( metadata, false ) ) }
			>
				<SwitchControl
					label={ __( 'Overrides' ) }
					description={ helpText }
					checked={ isEnabled }
					disabled={ ! isEnabled && hasUnsupportedImageAttributes }
					onCheckedChange={ ( isChecked ) => {
						if ( isChecked ) {
							setShowAllowOverridesModal( true );
						} else {
							setShowDisallowOverridesModal( true );
						}
					} }
				/>
			</ToolsPanelItem>

			{ showAllowOverridesModal && (
				<AllowOverridesModal
					initialName={ metadata.name }
					onClose={ () => setShowAllowOverridesModal( false ) }
					onSave={ ( newName ) => {
						onChange(
							setOverrides( { ...metadata, name: newName }, true )
						);
					} }
				/>
			) }
			{ showDisallowOverridesModal && (
				<DisallowOverridesModal
					onClose={ () => setShowDisallowOverridesModal( false ) }
					onSave={ () => onChange( setOverrides( metadata, false ) ) }
				/>
			) }
		</>
	);
}

export default PatternOverridesControls;
