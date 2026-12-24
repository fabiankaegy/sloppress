<?php
/**
 * Plugin Name: Revision summary
 * Description: Adds a button that opens the revisions, and says how many words the shown revision has.
 */

add_action(
	'enqueue_block_editor_assets',
	static function () {
		wp_register_script( 'revision-summary', false, array( 'wp-components', 'wp-core-data', 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins' ), '1.0', true );
		wp_enqueue_script( 'revision-summary' );
		wp_add_inline_script(
			'revision-summary',
			<<<'JS'
wp.plugins.registerPlugin( 'revision-summary', {
	render() {
		const { createElement, Fragment } = wp.element;
		const { PluginPostStatusInfo, PluginRevisionInfo } = wp.editor;
		const { openRevisions } = wp.data.useDispatch( 'core/editor' );
		const revision = wp.data.useSelect( ( select ) => {
			const { getCurrentPostId, getCurrentPostType, getCurrentRevisionId } = select( 'core/editor' );
			const id = getCurrentRevisionId();
			return id && select( 'core' ).getRevision( 'postType', getCurrentPostType(), getCurrentPostId(), id, { context: 'edit' } );
		} );
		const words = revision?.content.raw.split( /\s+/ ).length;
		return createElement(
			Fragment,
			null,
			createElement(
				PluginPostStatusInfo,
				null,
				createElement( wp.components.Button, { variant: 'link', onClick: () => openRevisions() }, 'What changed?' )
			),
			createElement( PluginRevisionInfo, null, createElement( 'p', { style: { margin: 0 } }, words ? `This version has ${ words } words.` : 'Counting words…' ) )
		);
	},
} );
JS
		);
	}
);
