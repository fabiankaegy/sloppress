<?php
/**
 * Plugin Name: Example: a form with a message for success and for an error
 * Description: The form says which state it is in. Any blocks can be the message.
 */

add_action(
	'init',
	static function () {
		wp_register_script( 'example-form', '', array( 'wp-blocks', 'wp-block-editor', 'wp-element' ), '1', true );
		wp_add_inline_script(
			'example-form',
			'( ( { blocks, blockEditor, element } ) => blocks.registerBlockType( "example/form", {
				edit: () => element.createElement( "div", blockEditor.useInnerBlocksProps( blockEditor.useBlockProps() ) ),
				save: () => element.createElement( blockEditor.InnerBlocks.Content ),
			} ) )( window.wp );'
		);
		register_block_type(
			'example/form',
			array(
				'api_version'           => 3,
				'title'                 => 'Form',
				'category'              => 'widgets',
				'editor_script_handles' => array( 'example-form' ),
				'selectors'             => array(
					'states' => array(
						'-success' => '[data-status="success"]',
						'-error'   => '[data-status="error"]',
					),
				),
				'supports'              => array(
					'color'  => true,
					'states' => array(
						'-success' => array( 'label' => 'Success' ),
						'-error'   => array( 'label' => 'Error' ),
					),
				),
				// A real form would send something here, or change the attribute in the browser.
				'render_callback'       => static function ( $attributes, $content ) {
					$email  = $_GET['email'] ?? null;
					$status = null === $email ? '' : ( is_email( $email ) ? 'success' : 'error' );
					return sprintf(
						'<form %s>%s<input name="email" aria-label="Email"><button>Send</button></form>',
						get_block_wrapper_attributes( array( 'data-status' => $status ) ),
						$content
					);
				},
			)
		);
	}
);
