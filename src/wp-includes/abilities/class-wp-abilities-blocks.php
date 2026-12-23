<?php
/**
 * Abilities API: WP_Abilities_Blocks class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Core class used to register block-related abilities.
 *
 * Registers `core/block-markup-create`, which turns a list of blocks into the markup that
 * the content abilities take as `content`, `core/block-markup-validate`, which checks such
 * markup, and `core/block-markup-update`, which updates older markup.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Blocks {

	/**
	 * Registers the block abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$this->register_create();
		$this->register_validate();
		$this->register_update();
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
				'description'         => __( 'Turns a list of blocks into valid block markup, which can be used as the content of a post. Use this instead of writing block markup by hand. Attributes hold the text of a block too, such as `content` for core/paragraph, core/heading, and core/list-item, `text` for core/button, and `url` and `alt` for core/image. Containers such as core/group, core/columns, core/buttons, core/list, and core/quote take `innerBlocks`. `core/blocks-query` lists the blocks and their attributes, and `core/design-tokens-get` the colors and sizes to use. Returns an error that names each problem when a block, attribute, or value does not exist on this site, or when a block is not allowed where it is. Does not save anything.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'blocks' ),
					'properties'           => array(
						'blocks' => array(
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
						),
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
					$content = WP_Block_Markup::create( rest_sanitize_object( $input )['blocks'] );
					$errors  = is_wp_error( $content ) ? $content : new WP_Error();
					if ( ! is_wp_error( $content ) ) {
						foreach ( WP_Block_Markup::validate_for_site( $content ) as $problem ) {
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
				'description'         => __( 'Checks block markup, such as the content of a post, like the block editor does when it opens a post. Also checks if the blocks fit together, and if what they use exists on this site. Returns a list of problems, which is empty if there are none. Each problem has the path of the block, a message, and a code: `invalid_markup` (the editor shows an error instead of the block, and `expected` has the HTML that fits the attributes), `outdated_markup` (the editor reads the block as an older version, and changes its markup without an error), `ignored_attribute` (the editor removes the attribute), `unknown_block` (the block is not registered), `html_outside_blocks` (the editor shows the HTML in a Classic block), `not_checked` (only the editor can check this block), `wrong_nesting` (the editor does not let people insert the block there), or `unknown_value` (the site does not have the design token, block style, layout type, or pattern). Does not change anything.' ),
				'category'            => 'content',
				'input_schema'        => array(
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
										'enum' => array( 'invalid_markup', 'outdated_markup', 'ignored_attribute', 'unknown_block', 'html_outside_blocks', 'not_checked', 'wrong_nesting', 'unknown_value' ),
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
					$content = rest_sanitize_object( $input )['content'];
					return array( 'problems' => array_merge( WP_Block_Markup::validate( $content ), WP_Block_Markup::validate_for_site( $content ) ) );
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
	 * Registers the `core/block-markup-update` ability.
	 *
	 * @since 7.3.0
	 */
	private function register_update(): void {
		$content_schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'content' ),
			'properties'           => array(
				'content' => array(
					'type'        => 'string',
					'description' => __( 'The block markup.' ),
				),
			),
		);
		wp_register_ability(
			'core/block-markup-update',
			array(
				'label'               => __( 'Update Block Markup' ),
				'description'         => __( 'Updates the blocks that `core/block-markup-validate` reports as `outdated_markup` to the current version, like the block editor does when someone opens and saves a post. Everything else stays the same, including blocks with another problem. Some old blocks also stay the same, because only the editor can update them. Does not save anything.' ),
				'category'            => 'content',
				'input_schema'        => $content_schema,
				'output_schema'       => $content_schema,
				'execute_callback'    => static function ( $input ) {
					return array( 'content' => WP_Block_Markup::update( rest_sanitize_object( $input )['content'] ) );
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
}
