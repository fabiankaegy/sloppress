import type { ReactNode } from 'react';
import { store as editorStore } from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import { createSlotFill } from '@wordpress/components';
import deprecated from '@wordpress/deprecated';

const { Fill, Slot } = createSlotFill( 'PluginTemplateSettingPanel' );

/**
 * `wp.editSite.PluginTemplateSettingPanel`, which plugins use to add something
 * to the sidebar of a template.
 *
 * @deprecated since 6.6. Use `wp.editor.PluginDocumentSettingPanel` instead.
 *
 * @param      props          The component props.
 * @param      props.children What to add.
 */
function PluginTemplateSettingPanel( { children }: { children?: ReactNode } ) {
	deprecated( 'wp.editSite.PluginTemplateSettingPanel', {
		since: '6.6',
		alternative: 'wp.editor.PluginDocumentSettingPanel',
	} );
	const isTemplate = useSelect(
		( select ) =>
			select( editorStore ).getCurrentPostType() === 'wp_template',
		[]
	);
	return isTemplate ? <Fill>{ children }</Fill> : null;
}

PluginTemplateSettingPanel.Slot = Slot;

export default PluginTemplateSettingPanel;
