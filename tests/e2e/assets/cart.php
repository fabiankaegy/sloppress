<?php
/**
 * Plugin Name: Example: a cart
 * Description: The header knows how many things are in the cart. The cart in it, and a button in the page, use that.
 */

add_action(
	'init',
	static function () {
		register_block_type(
			'example/cart',
			array(
				'title'           => 'Cart',
				'category'        => 'widgets',
				'supports'        => array(
					'autoRegister'  => true,
					'interactivity' => true,
				),
				'render_callback' => static fn() => sprintf(
					'<div %s><button type="button" data-wp-on--click="actions.empty">Cart: <span data-wp-text="state.count">1</span></button></div>',
					get_block_wrapper_attributes()
				),
			)
		);
	}
);

// A container that is only around the cart gets its clicks in the header, but not in the menu.
add_filter(
	'render_block_core/group',
	static function ( $html, $block ) {
		if ( 'Around the cart' === ( $block['attrs']['metadata']['name'] ?? '' ) ) {
			$processor = new WP_HTML_Tag_Processor( $html );
			$processor->next_tag();
			$processor->set_attribute( 'data-wp-on--click', 'actions.countAround' );
			$html = $processor->get_updated_html();
		}
		return $html;
	},
	10,
	2
);

// The header has the state, and not the cart itself.
add_filter(
	'render_block_core/group',
	static function ( $html, $block ) {
		if ( 'Bar' !== ( $block['attrs']['metadata']['name'] ?? '' ) ) {
			return $html;
		}
		add_action(
			'wp_footer',
			static fn() => wp_print_inline_script_tag(
				'import { store, getContext } from "@wordpress/interactivity";
				store( "example/cart", {
					state: { get count() { return getContext().things; } },
					actions: {
						add() { getContext().things++; },
						empty() { getContext().things = 0; },
						countAround() { document.body.dataset.around = Number( document.body.dataset.around || 0 ) + 1; },
					},
				} );',
				array( 'type' => 'module' )
			),
			100
		);
		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag();
		$processor->set_attribute( 'data-wp-interactive', 'example/cart' );
		$processor->set_attribute( 'data-wp-context', '{"things":1}' );
		$html = $processor->get_updated_html();
		return substr_replace( $html, '<button type="button" data-wp-on--click="actions.add">Add</button>', strrpos( $html, '</div>' ), 0 );
	},
	10,
	2
);
