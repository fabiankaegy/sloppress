import { InspectorControls } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Controls( { attributes, setAttributes } ) {
	return (
		<InspectorControls>
			<PanelBody title={ __( 'Settings' ) }>
				<ToggleControl label={ __( 'Open by default' ) } checked={ attributes.showContent } onChange={ ( showContent ) => setAttributes( { showContent } ) } />
			</PanelBody>
		</InspectorControls>
	);
}
