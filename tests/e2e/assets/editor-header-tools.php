<?php
/**
 * Plugin Name: Editor header tools
 * Description: Adds a button to the header that shows how long the post is, as a badge next to its title.
 */

add_action(
	'enqueue_block_editor_assets',
	static function () {
		wp_register_script( 'editor-header-tools', false, array( 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins', 'wp-primitives' ), '1.0', true );
		wp_enqueue_script( 'editor-header-tools' );
		wp_add_inline_script(
			'editor-header-tools',
			<<<'JS'
wp.plugins.registerPlugin( 'editor-header-tools', {
	render() {
		const { createElement, Fragment, useState } = wp.element;
		const { PluginDocumentBadge, PluginHeaderToggle } = wp.editor;
		const { Path, SVG } = wp.primitives;
		const [ isOn, setIsOn ] = useState( false );
		const isLong = wp.data.useSelect( ( select ) => select( 'core/editor' ).getEditedPostContent().length > 500 );
		return createElement(
			Fragment,
			null,
			isOn && createElement( PluginDocumentBadge, { intent: isLong ? 'medium' : 'stable' }, isLong ? 'Long read' : 'Short read' ),
			createElement( PluginHeaderToggle, {
				icon: createElement( SVG, { viewBox: '0 0 24 24' }, createElement( Path, { d: 'M4 6h16v1.5H4zM4 11.25h10v1.5H4zM4 16.5h13V18H4z' } ) ),
				label: 'Reading length',
				isPressed: isOn,
				onChange: setIsOn,
			} )
		);
	},
} );
JS
		);
	}
);
