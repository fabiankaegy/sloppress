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
 * the content abilities take as `content`, and `core/block-markup-validate`, which checks
 * such markup.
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
		$this->register_validate();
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
				'description'         => __( 'Turns a list of blocks into valid block markup, which can be used as the content of a post. Use this instead of writing block markup by hand. Attributes hold the text of a block too, such as `content` for core/paragraph, core/heading, and core/list-item, `text` for core/button, and `url` and `alt` for core/image. Containers such as core/group, core/columns, core/buttons, core/list, and core/quote take `innerBlocks`. `core/block-types-query` lists the blocks and their attributes, and `core/design-tokens-get` the colors and sizes to use. Returns an error that names each problem when a block, attribute, or value does not exist on this site, or when a block is not allowed where it is. Does not save anything. To put blocks into a post, use `core/content-blocks-update` instead: it takes the same blocks, and you do not need to send the markup again.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'blocks' ),
					'properties'           => array(
						'blocks'    => self::get_blocks_schema(),
						'post_type' => self::get_post_type_schema(),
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
					$errors  = is_wp_error( $content ) ? $content : new WP_Error();
					if ( ! is_wp_error( $content ) ) {
						foreach ( WP_Block_Markup::validate( $content, $input['post_type'] ?? '' ) as $problem ) {
							$errors->add( $problem['code'], "{$problem['path']}: {$problem['message']}" );
						}
					}
					if ( $errors->has_errors() ) {
						$errors->add_data( array( 'status' => 400 ) );
						return $errors;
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
	 * Registers the `core/block-markup-validate` ability.
	 *
	 * @since 7.3.0
	 */
	private function register_validate(): void {
		wp_register_ability(
			'core/block-markup-validate',
			array(
				'label'               => __( 'Validate Block Markup' ),
				'description'         => __( 'Checks block markup, such as the content of a post, like the block editor does when it opens a post. Also checks if the blocks fit together, and if what they use exists on this site. Returns a list of problems, which is empty if there are none. Each problem has the path of the block, a message, and a code: `invalid_markup` (the editor shows an error instead of the block, and `expected` has the HTML that fits the attributes), `outdated_markup` (the editor reads the block as an older version, and changes its markup without an error), `ignored_attribute` (the editor removes the attribute), `unknown_block` (the block is not registered), `html_outside_blocks` (the editor shows the HTML in a Classic block), `not_checked` (only the editor can check this block), `wrong_nesting` (the editor does not let people insert the block there), `unknown_value` (the site does not have the design token, block style, layout type, or pattern), `unsupported_style` (the block does nothing with this part of `style`), or `unsafe_html` (a link or HTML attribute runs a script). Does not change anything.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'content' ),
					'properties'           => array(
						'content'   => array(
							'type'        => 'string',
							'description' => __( 'The block markup.' ),
						),
						'post_type' => self::get_post_type_schema(),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'problems' ),
					'properties'           => array(
						'problems' => array(
							'type'  => 'array',
							'items' => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'path', 'code', 'message' ),
								'properties'           => array(
									'path'     => array(
										'type'        => 'string',
										'description' => __( 'Where the block or attribute is, such as `blocks[0] (core/group).innerBlocks[1] (core/paragraph)`.' ),
									),
									'code'     => array(
										'type' => 'string',
										'enum' => array( 'invalid_markup', 'outdated_markup', 'ignored_attribute', 'unknown_block', 'html_outside_blocks', 'not_checked', 'wrong_nesting', 'unknown_value', 'unsupported_style', 'unsafe_html' ),
									),
									'message'  => array(
										'type' => 'string',
									),
									'expected' => array(
										'type'        => 'string',
										'description' => __( 'The HTML that the block should have, without its inner blocks.' ),
									),
								),
							),
						),
					),
				),
				'execute_callback'    => static function ( $input ) {
					$input = rest_sanitize_object( $input );
					return array( 'problems' => WP_Block_Markup::validate( $input['content'], $input['post_type'] ?? '' ) );
				},
				'permission_callback' => static function (): bool {
					return current_user_can( 'edit_posts' );
				},
				'meta'                => array(
					'annotations' => array(
						// The REST API runs read-only abilities with GET, and posts do not fit in a URL.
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
	public static function get_blocks_schema(): array {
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

	/**
	 * Returns the schema of the post type that the markup is for.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> JSON Schema.
	 */
	private static function get_post_type_schema(): array {
		return array(
			'type'        => 'string',
			'description' => __( 'The post type that the markup is for, such as `page`. Some post types only allow certain blocks.' ),
		);
	}
}
