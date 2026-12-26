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
				'description'         => __( 'Turns a list of blocks into valid markup, without saving anything. To save blocks, send them to `core/content-create` or `core/content-blocks-update` directly. Get the attributes of the blocks from `core/block-types-query`, and colors and sizes from `core/design-tokens-get`. Texts are attributes too, such as `content` of core/paragraph and `text` of core/button.' ),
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
					$input   = rest_sanitize_object( $input );
					$content = self::create_content( $input['blocks'], $input['post_type'] ?? '' );
					return is_wp_error( $content ) ? $content : array( 'content' => $content );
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
				'description'         => __( 'Checks block markup like the editor does when it opens a post, and if everything in it fits together and exists on this site. Returns the problems. The abilities that take `blocks` check them already.' ),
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
										'enum' => array( 'invalid_markup', 'outdated_markup', 'ignored_attribute', 'unknown_block', 'html_outside_blocks', 'not_checked', 'wrong_nesting', 'unknown_value', 'unsupported_style', 'unsafe_html', 'raw_html', 'hidden_with_css' ),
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
	 * Turns the blocks that an ability received into content.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $blocks    List of blocks. They can also be objects when PHP runs the ability.
	 * @param string $post_type Post type of the content, or an empty string.
	 * @return string|WP_Error Block markup, or an error with a message for each problem.
	 */
	public static function create_content( array $blocks, string $post_type ) {
		$content = WP_Block_Markup::create_content( json_decode( wp_json_encode( $blocks ), true ), $post_type );
		if ( is_wp_error( $content ) ) {
			$content->add_data( array( 'status' => 400 ) );
		}
		return $content;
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
			'type'     => 'array',
			'minItems' => 1,
			'items'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'name' ),
				'properties'           => array(
					'name'        => array(
						'type'        => 'string',
						'description' => __( 'Such as `core/paragraph`.' ),
					),
					'attributes'  => array(
						'type'        => 'object',
						'description' => __( 'Texts can have inline HTML, and footnotes as `<sup class="fn">Note</sup>`.' ),
					),
					'innerBlocks' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'object' ),
						'description' => __( 'Blocks in the same format.' ),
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
			'description' => __( 'Such as `page`. Some post types only allow certain blocks.' ),
		);
	}
}
