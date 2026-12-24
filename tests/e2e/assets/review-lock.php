<?php
/**
 * Plugin Name: Review lock
 * Description: Adds a button that locks the content for a review, and lets the reviewer mark blocks.
 */

add_action(
	'enqueue_block_editor_assets',
	static function () {
		wp_register_script( 'review-lock', false, array( 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins', 'wp-primitives' ), '1.0', true );
		wp_enqueue_script( 'review-lock' );
		wp_add_inline_script(
			'review-lock',
			<<<'JS'
wp.plugins.registerPlugin( 'review-lock', {
	render() {
		const { createElement, Fragment, useState } = wp.element;
		const { PluginCanvasMark, PluginDocumentBadge, PluginHeaderToggle, PluginPublishAction } = wp.editor;
		const { lockPostContent, unlockPostContent } = wp.data.useDispatch( 'core/editor' );
		const isLocked = wp.data.useSelect( ( select ) => select( 'core/editor' ).isPostContentLocked() );
		const selected = wp.data.useSelect( ( select ) => select( 'core/block-editor' ).getSelectedBlockClientId() );
		const [ marked, setMarked ] = useState( [] );
		return createElement(
			Fragment,
			null,
			createElement( PluginHeaderToggle, {
				icon: createElement( wp.primitives.SVG, { viewBox: '0 0 24 24' }, createElement( wp.primitives.Path, { d: 'M17 10h-1.2V7a3.8 3.8 0 0 0-7.6 0v3H7a1 1 0 0 0-1 1v7a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1v-7a1 1 0 0 0-1-1ZM9.7 7a2.3 2.3 0 0 1 4.6 0v3H9.7Z' } ) ),
				label: 'Review',
				isPressed: isLocked,
				onChange: ( isOn ) =>
					isOn
						? lockPostContent( 'review-lock', 'The content is in review, so you cannot edit it until you turn off Review.' )
						: unlockPostContent( 'review-lock' ),
			} ),
			isLocked && createElement( PluginDocumentBadge, { intent: 'informational' }, 'In review' ),
			isLocked && createElement( PluginPublishAction, { onClick: () => setMarked( [ ...marked, selected ] ) }, 'Mark block' ),
			marked.map( ( clientId, index ) =>
				createElement( PluginCanvasMark, {
					key: index,
					clientId: clientId ?? undefined,
					intent: 'informational',
					isActive: clientId === selected,
					label: `Comment ${ index + 1 }`,
				} )
			)
		);
	},
} );
JS
		);
	}
);
