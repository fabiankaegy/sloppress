<?php
/**
 * Abilities API: WP_Abilities_Block_Markup class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Core class used to register the abilities for block markup.
 *
 * Registers `core/block-markup-create`, which turns a list of blocks into the markup that
 * the content abilities take as `content`.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Block_Markup {

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$this->register_create();
	}

	/**
	 * Registers the `core/block-markup-create` ability.
	 *
	 * @since 7.3.0
	 */
	private function register_create(): void {
		wp_register_ability(
			'core/block-markup-create',
			array(
				'label'               => __( 'Create Block Markup' ),
				'description'         => __( 'Turns a list of blocks into valid block markup, which can be used as the content of a post. Use this instead of writing block markup by hand. Attributes hold the text of a block too, such as `content` for core/paragraph, core/heading, and core/list-item, `text` for core/button, and `url` and `alt` for core/image. Containers such as core/group, core/columns, core/buttons, core/list, and core/quote take `innerBlocks`. Returns an error that names each problem when a block or attribute does not exist. Does not save anything.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'blocks' ),
					'properties'           => array(
						'blocks' => self::get_blocks_schema(),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'content' ),
					'properties'           => array(
						'content' => array(
							'type'        => 'string',
							'description' => __( 'The block markup.' ),
						),
					),
				),
				'execute_callback'    => static function ( $input ) {
					$input = rest_sanitize_object( $input );
					// Blocks can also be objects when PHP runs the ability.
					$content = WP_Block_Markup::create( json_decode( wp_json_encode( $input['blocks'] ), true ) );
					if ( is_wp_error( $content ) ) {
						$content->add_data( array( 'status' => 400 ) );
						return $content;
					}
					return array( 'content' => $content );
				},
				'permission_callback' => static function (): bool {
					return current_user_can( 'edit_posts' );
				},
				'meta'                => array(
					'annotations' => array(
						// The REST API runs read-only abilities with GET, and blocks do not fit in a URL.
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Returns the schema of a list of blocks.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> JSON Schema.
	 */
	private static function get_blocks_schema(): array {
		return array(
			'type'        => 'array',
			'minItems'    => 1,
			'description' => __( 'The blocks, in their order.' ),
			'items'       => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'name' ),
				'properties'           => array(
					'name'        => array(
						'type'        => 'string',
						'description' => __( 'The block name, including the namespace, such as `core/paragraph`.' ),
					),
					'attributes'  => array(
						'type'        => 'object',
						'description' => __( 'The block attributes. Rich text attributes take inline HTML.' ),
					),
					'innerBlocks' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'object' ),
						'description' => __( 'The blocks inside of this block, in the same format.' ),
					),
				),
			),
		);
	}
}
