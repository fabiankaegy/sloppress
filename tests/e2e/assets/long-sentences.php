<?php
/**
 * Plugin Name: Long sentences
 * Description: Marks sentences with more than twelve words, and says why.
 */

add_action(
	'enqueue_block_editor_assets',
	static function () {
		wp_register_script( 'long-sentences', false, array( 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins', 'wp-rich-text' ), '1.0', true );
		wp_enqueue_script( 'long-sentences' );
		wp_add_inline_script(
			'long-sentences',
			<<<'JS'
wp.plugins.registerPlugin( 'long-sentences', {
	render() {
		const { createElement, useMemo } = wp.element;
		const blocks = wp.data.useSelect( ( select ) => {
			const { getBlocksByClientId, getClientIdsWithDescendants } = select( 'core/block-editor' );
			return getBlocksByClientId( getClientIdsWithDescendants() );
		} );
		const sentences = useMemo(
			() =>
				blocks
					.filter( ( { name } ) => name === 'core/paragraph' )
					.flatMap( ( { clientId, attributes } ) =>
						[ ...wp.richText.create( { html: `${ attributes.content }` } ).text.matchAll( /[^.!?\s][^.!?]*[.!?]?/g ) ].map( ( { 0: text, index } ) => ( {
							clientId,
							range: { start: index, end: index + text.length },
							words: text.split( /\s+/ ).length,
						} ) )
					)
					.filter( ( { words } ) => words > 12 ),
			[ blocks ]
		);
		return sentences.map( ( { clientId, range, words } ) =>
			createElement(
				wp.editor.PluginCanvasMark,
				{ key: clientId + range.start, clientId, range, intent: 'medium', label: 'Long sentence' },
				createElement( 'p', { style: { width: 220, margin: 16 } }, `This sentence has ${ words } words. Two short ones are easier to read.` )
			)
		);
	},
} );
JS
		);
	}
);
