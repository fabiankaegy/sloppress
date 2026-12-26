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

		// Without this script, the form is sent, and the next page has the state.
		wp_register_script( 'example-form-view', '', array( 'wp-a11y' ), '1', true );
		wp_add_inline_script(
			'example-form-view',
			<<<'JS'
			let message = '';
			document.addEventListener( 'submit', async ( event ) => {
				const form = event.target.closest( '.wp-block-example-form' );
				if ( ! form ) {
					return;
				}
				event.preventDefault();
				const response = await fetch( '?' + new URLSearchParams( new FormData( form ) ) );
				const page = new DOMParser().parseFromString( await response.text(), 'text/html' );
				const next = page.getElementById( form.id );
				const blocks = [ ...form.querySelector( '.message' ).children ];
				const before = blocks.filter( ( block ) => block.checkVisibility() );
				form.dataset.status = next.dataset.status;
				for ( const input of form.querySelectorAll( 'input:not([type=hidden])' ) ) {
					const invalid = next.querySelector( `[name=${ input.name }]` ).ariaInvalid;
					input.ariaInvalid = invalid;
				}
				// The first problem gets the focus, and the message is its description.
				const problem = form.querySelector( '[aria-invalid=true]' );
				if ( problem ) {
					problem.focus();
				}
				// Only what appeared, and the same again when nothing changed.
				const appeared = blocks.filter( ( block ) => block.checkVisibility() && ! before.includes( block ) );
				message = appeared.map( ( block ) => block.innerText ).join( ' ' ) || message;
				wp.a11y.speak( message, problem ? 'assertive' : 'polite' );
			} );
			JS
		);

		register_block_type(
			'example/form',
			array(
				'api_version'           => 3,
				'title'                 => 'Form',
				'category'              => 'widgets',
				'editor_script_handles' => array( 'example-form' ),
				'view_script_handles'   => array( 'example-form-view' ),
				'selectors'             => array(
					'states' => array(
						'-success' => '[data-status="success"]',
						'-error'   => ':has([aria-invalid="true"])',
					),
				),
				'supports'              => array(
					'color'  => true,
					'states' => array(
						'-success' => array( 'label' => 'Success' ),
						'-error'   => array( 'label' => 'Error' ),
					),
				),
				'render_callback'       => static function ( $attributes, $content ) {
					$email    = isset( $_GET['email'] ) && is_string( $_GET['email'] ) ? wp_unslash( $_GET['email'] ) : null;
					$is_wrong = null !== $email && ! is_email( $email );
					return sprintf(
						'<form %1$s><div class="message" id="example-form-message">%2$s</div>%3$s<label>Email <input name="email" value="%4$s" aria-describedby="example-form-message"%5$s></label> <button>Send</button></form>',
						get_block_wrapper_attributes(
							array(
								'id'          => 'example-form',
								'data-status' => null !== $email && ! $is_wrong ? 'success' : '',
							)
						),
						$content,
						// Only for addresses such as `?p=12`.
						isset( $_GET['p'] ) ? sprintf( '<input type="hidden" name="p" value="%d">', (int) $_GET['p'] ) : '',
						esc_attr( $is_wrong ? $email : '' ),
						$is_wrong ? ' aria-invalid="true" autofocus' : ' aria-invalid="false"'
					);
				},
			)
		);
	}
);
