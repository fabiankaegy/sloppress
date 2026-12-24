<?php
/**
 * Blocks API: WP_Block_Markup_Validator class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Checks block markup like the block editor does when it loads a post.
 *
 * The editor reads the attributes of a block from its markup, saves the block again, and
 * compares the result. The rules for this are in `gutenberg/packages/blocks/src/api/parser/`
 * and `gutenberg/packages/blocks/src/api/validation/`.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Markup_Validator {

	/**
	 * Attributes that do not need a value.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	const BOOLEAN_ATTRIBUTES = array(
		'allowfullscreen',
		'allowpaymentrequest',
		'allowusermedia',
		'async',
		'autofocus',
		'autoplay',
		'checked',
		'controls',
		'default',
		'defer',
		'disabled',
		'download',
		'formnovalidate',
		'hidden',
		'ismap',
		'itemscope',
		'loop',
		'multiple',
		'muted',
		'nomodule',
		'novalidate',
		'open',
		'playsinline',
		'readonly',
		'required',
		'reversed',
		'selected',
		'typemustmatch',
	);

	/**
	 * Other attributes that have a meaning when they are empty.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	const ENUMERATED_ATTRIBUTES = array(
		'autocapitalize',
		'autocomplete',
		'charset',
		'contenteditable',
		'crossorigin',
		'decoding',
		'dir',
		'draggable',
		'enctype',
		'formenctype',
		'formmethod',
		'http-equiv',
		'inputmode',
		'kind',
		'method',
		'preload',
		'scope',
		'shape',
		'spellcheck',
		'translate',
		'type',
		'wrap',
	);

	/**
	 * Problems that were found.
	 *
	 * @since 7.3.0
	 * @var array[]
	 */
	private $problems = array();

	/**
	 * Current and older versions of the blocks, by block name.
	 *
	 * @since 7.3.0
	 * @var array<string, array[]>
	 */
	private $versions = array();

	/**
	 * Checks block markup.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Block_Markup::validate()
	 *
	 * @param string $content Block markup.
	 * @return array[] Problems.
	 */
	public function validate( string $content ): array {
		$this->problems = array();
		$this->validate_blocks( parse_blocks( $content ), 'blocks' );
		return $this->problems;
	}

	/**
	 * Checks a list of blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @param string  $path   Where the list is.
	 */
	private function validate_blocks( array $blocks, string $path ): void {
		$index = 0;
		foreach ( $blocks as $block ) {
			// The editor also ignores the space between blocks.
			if ( null !== $block['blockName'] || '' !== trim( $block['innerHTML'] ) ) {
				$this->validate_block( $block, "{$path}[{$index}]" );
				++$index;
			}
		}
	}

	/**
	 * Checks a block and its inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $block Parsed block.
	 * @param string $path  Where the block is.
	 */
	private function validate_block( array $block, string $path ): void {
		if ( null === $block['blockName'] ) {
			$this->problems[] = array( 'path' => $path ) + self::get_problem( 'html_outside_blocks', __( 'This HTML is not inside of a block, or the comment of its block is not valid.' ) );
			return;
		}

		$path .= " ({$block['blockName']})";
		$this->validate_blocks( $block['innerBlocks'], "{$path}.innerBlocks" );

		if ( null === $block['attrs'] ) {
			$this->problems[] = array( 'path' => "{$path}.attributes" ) + self::get_problem( 'ignored_attribute', __( 'The attributes are not valid JSON, so the editor removes them.' ) );
		}

		$inner_blocks = array_map( array( self::class, 'get_editor_block' ), $block['innerBlocks'] );
		$result       = $this->read_block( $block, $inner_blocks );
		if ( $result['problem'] ) {
			$this->problems[] = array( 'path' => $path ) + $result['problem'];
		} elseif ( isset( $this->versions[ $result['name'] ] ) ) {
			$this->validate_comment_attributes( $result['comment_attributes'], $this->versions[ $result['name'] ][0]['attributes'], $path, WP_Block_Type_Details::saves_no_html( $result['name'] ) && WP_Block_Component_Details::is_component( $result['name'] ) );
		}
	}

	/**
	 * Reads a block like the block editor does.
	 *
	 * @since 7.3.0
	 *
	 * @param array   $block        Parsed block.
	 * @param array[] $inner_blocks Its inner blocks, in the format of the editor.
	 * @return array {
	 *     What the editor knows about the block.
	 *
	 *     @type string     $name               Block name. The current one, if the block has an older name.
	 *     @type array      $comment_attributes Attributes in the block comment.
	 *     @type array      $attributes         Attributes in the comment and HTML, with default values.
	 *     @type array|null $problem            Problem with a `code`, `message`, and `expected`, or null if there is none.
	 *     @type array[]    $older_versions     Older versions that the editor migrates the block from, in their order.
	 *                                          Each has the `version`, and its `attributes`.
	 *     @type array      $older_attributes   Schemas of the attributes that any older version has.
	 *     @type bool       $is_complete        Whether PHP was able to check every version that the editor checks.
	 * }
	 */
	public function read_block( array $block, array $inner_blocks ): array {
		list( $name, $attributes ) = WP_Block_Save_Functions::convert_legacy_block( $block['blockName'], $block['attrs'] ?? array() );

		$result     = array(
			'name'               => $name,
			'comment_attributes' => $attributes,
			'attributes'         => $attributes,
			'problem'            => null,
			'older_versions'     => array(),
			'older_attributes'   => array(),
			'is_complete'        => true,
		);
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( ! $block_type ) {
			$result['problem'] = self::get_problem( 'unknown_block', __( 'There is no block with this name.' ) );
			return $result;
		}
		if ( in_array( $name, WP_Block_Save_Functions::SPECIAL_BLOCKS, true ) ) {
			return $result;
		}
		if ( ! WP_Block_Type_Details::can_create( $name ) ) {
			$result['problem'] = self::get_problem( 'not_checked', __( 'This block can only be checked in the editor.' ) );
			return $result;
		}

		$html = trim( $block['innerHTML'] );
		$root = wp_is_valid_utf8( $html ) ? WP_Block_HTML_Node::parse( $html ) : null;
		if ( ! $root ) {
			$result['problem'] = self::get_problem( 'not_checked', __( 'This HTML can only be checked in the editor.' ) );
			return $result;
		}

		if ( ! isset( $this->versions[ $name ] ) ) {
			$this->versions[ $name ] = array_merge(
				array( WP_Block_Save_Functions::get_version( $block_type ) ),
				WP_Block_Save_Functions::get_deprecated_versions( $block_type )
			);
		}

		$result['older_attributes'] = array_merge( array(), ...array_column( array_slice( $this->versions[ $name ], 1 ), 'attributes' ) );

		$is_outdated = $name !== $block['blockName'];
		$difference  = null;
		foreach ( $this->versions[ $name ] as $index => $version ) {
			try {
				// The editor only looks for an older version if it has to, or if that version asks for it.
				if ( 0 < $index && null === $difference ) {
					$context = array(
						'blockNode' => array( 'innerHTML' => $html ),
						'block'     => array( 'attributes' => $result['attributes'] ),
					);
					if ( ! isset( $version['isEligible'] ) || ! $version['isEligible']( $attributes, $inner_blocks, $context ) ) {
						continue;
					}
				}
				list( $version_attributes, $version_difference ) = $this->compare_version( $version, $attributes, $html, $root );
			} catch ( LogicException $error ) {
				$result['is_complete'] = false;
				continue;
			} catch ( Throwable $error ) {
				$version_attributes = $attributes;
				$version_difference = array( 'message' => __( 'The block cannot be saved with these attributes.' ) );
			}

			if ( 0 === $index ) {
				$result['attributes'] = $version_attributes;
				$difference           = $version_difference;
			} elseif ( null === $version_difference ) {
				$result['attributes']       = $version_attributes;
				$result['older_versions'][] = array(
					'version'    => $version,
					'attributes' => $version_attributes,
				);
				$difference                 = null;
				$is_outdated                = true;
			}
		}

		if ( ! $result['is_complete'] && ( null !== $difference || ! $is_outdated ) ) {
			$result['problem'] = self::get_problem( 'not_checked', __( 'This block can only be checked in the editor.' ) );
		} elseif ( null !== $difference ) {
			$result['problem'] = self::get_problem( 'invalid_markup', $difference['message'], $difference['expected'] ?? null );
		} elseif ( $is_outdated ) {
			$result['problem'] = self::get_problem( 'outdated_markup', __( 'This is not the current markup of the block, but the editor reads it as an older version. The markup changes when someone opens and saves the post.' ) );
		}
		return $result;
	}

	/**
	 * Converts an inner block to the format of the editor, for the functions of older versions.
	 *
	 * Leaves out the inner blocks of the block, because no function looks at them.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Parsed block.
	 * @return array Block.
	 */
	private static function get_editor_block( array $block ): array {
		return array(
			'name'            => $block['blockName'],
			'attributes'      => $block['attrs'] ?? array(),
			'originalContent' => trim( $block['innerHTML'] ),
		);
	}

	/**
	 * Returns a problem without its path.
	 *
	 * @since 7.3.0
	 *
	 * @param string      $code     Problem code.
	 * @param string      $message  Description.
	 * @param string|null $expected Optional. The HTML that the block should have. Default null.
	 * @return array{code: string, message: string, expected?: string} Problem.
	 */
	private static function get_problem( string $code, string $message, ?string $expected = null ): array {
		$problem = array(
			'code'    => $code,
			'message' => $message,
		);
		if ( null !== $expected ) {
			$problem['expected'] = $expected;
		}
		return $problem;
	}

	/**
	 * Finds attributes in the block comment that the editor removes.
	 *
	 * @since 7.3.0
	 *
	 * @param array                $attributes Attributes in the block comment.
	 * @param array<string, array> $schemas    Attribute schemas of the block.
	 * @param string               $path       Where the block is.
	 * @param bool                 $stays      Whether the editor keeps them, although the block does nothing with them.
	 */
	private function validate_comment_attributes( array $attributes, array $schemas, string $path, bool $stays ): void {
		foreach ( $attributes as $name => $value ) {
			$schema = $schemas[ $name ] ?? null;
			if ( null === $schema ) {
				$message = $stays ? __( 'This block has no such attribute. It stays saved, but does nothing.' ) : __( 'This block has no such attribute, so the editor removes it.' );
			} elseif ( isset( $schema['source'] ) ) {
				$message = __( 'The editor reads this attribute from the HTML, and removes it here.' );
			} elseif ( ! self::is_valid_value( $value, $schema ) ) {
				$message = $stays ? __( 'The type or value of this attribute is not valid. It stays saved, but the block uses the default.' ) : __( 'The type or value of this attribute is not valid, so the editor removes it.' );
			} else {
				continue;
			}
			$this->problems[] = array( 'path' => "{$path}.attributes.{$name}" ) + self::get_problem( 'ignored_attribute', $message );
		}
	}

	/**
	 * Checks if markup is what a version of a block saves.
	 *
	 * @since 7.3.0
	 *
	 * @param array              $version            Version of the block.
	 * @param array              $comment_attributes Attributes in the block comment.
	 * @param string             $html               HTML of the block.
	 * @param WP_Block_HTML_Node $root               The same HTML, parsed.
	 * @return array{0: array, 1: array{message: string, expected: string}|null} Attributes of the block in this version,
	 *                                                                          and the first difference or null.
	 */
	private function compare_version( array $version, array $comment_attributes, string $html, WP_Block_HTML_Node $root ): array {
		$attributes = array();
		foreach ( $version['attributes'] as $name => $schema ) {
			$value = self::get_attribute( $name, $schema, $comment_attributes, $html, $root );
			if ( null !== $value ) {
				$attributes[ $name ] = $value;
			}
		}

		$expected = WP_Block_Save_Functions::save( $version, $attributes );
		if ( null === self::compare_html( $html, $expected ) ) {
			return array( $attributes, null );
		}

		$attributes = self::fix_attributes( $attributes, $version, $html, $root );
		$expected   = WP_Block_Save_Functions::save( $version, $attributes );
		$message    = self::compare_html( $html, $expected );
		$difference = null === $message ? null : array(
			'message'  => $message,
			'expected' => $expected,
		);
		return array( $attributes, $difference );
	}

	/**
	 * Returns the value of an attribute.
	 *
	 * @since 7.3.0
	 *
	 * @param string             $name               Attribute name.
	 * @param array              $schema             Attribute schema.
	 * @param array              $comment_attributes Attributes in the block comment.
	 * @param string             $html               HTML of the block.
	 * @param WP_Block_HTML_Node $root               The same HTML, parsed.
	 * @return mixed Value.
	 */
	private static function get_attribute( string $name, array $schema, array $comment_attributes, string $html, WP_Block_HTML_Node $root ) {
		if ( ! isset( $schema['source'] ) ) {
			$value = $comment_attributes[ $name ] ?? null;
		} elseif ( 'raw' === $schema['source'] ) {
			$value = $html;
		} elseif ( 'meta' === $schema['source'] ) {
			$value = null;
		} else {
			$value = $root->get_value( $schema );
		}
		return self::is_valid_value( $value, $schema ) ? $value : ( $schema['default'] ?? null );
	}

	/**
	 * Checks the type of an attribute, and if it is one of the allowed values.
	 *
	 * This is less strict than a JSON schema. The editor does not look inside of objects and arrays.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value  Value.
	 * @param array $schema Attribute schema.
	 * @return bool Whether the value is valid.
	 */
	private static function is_valid_value( $value, array $schema ): bool {
		if ( null === $value || ( isset( $schema['enum'] ) && ! in_array( $value, $schema['enum'], true ) ) ) {
			return false;
		}
		// These are strings here, but objects in JavaScript.
		if ( ! isset( $schema['type'] ) || in_array( $schema['source'] ?? null, array( 'children', 'rich-text' ), true ) ) {
			return true;
		}
		foreach ( (array) $schema['type'] as $type ) {
			switch ( $type ) {
				case 'string':
					$is_valid = is_string( $value );
					break;
				case 'boolean':
					$is_valid = is_bool( $value );
					break;
				case 'integer':
				case 'number':
					$is_valid = is_int( $value ) || is_float( $value );
					break;
				case 'array':
					$is_valid = is_array( $value ) && array_is_list( $value );
					break;
				case 'object':
					$is_valid = is_array( $value ) && ( array() === $value || ! array_is_list( $value ) );
					break;
				default:
					$is_valid = ! in_array( $type, array( 'null', 'rich-text' ), true );
			}
			if ( $is_valid ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Takes the classes, label, and ID of the block from its HTML.
	 *
	 * This allows people to add these in the HTML only.
	 *
	 * @since 7.3.0
	 *
	 * @param array              $attributes Attributes.
	 * @param array              $version    Version of the block.
	 * @param string             $html       HTML of the block.
	 * @param WP_Block_HTML_Node $root       The same HTML, parsed.
	 * @return array Attributes.
	 */
	private static function fix_attributes( array $attributes, array $version, string $html, WP_Block_HTML_Node $root ): array {
		if ( $version['supports']['customClassName'] ?? true ) {
			unset( $attributes['className'] );
			$default_root = WP_Block_HTML_Node::parse( WP_Block_Save_Functions::save( $version, $attributes ) );
			$classes      = array_diff(
				self::split_on_whitespace( $root->get_root_attribute( 'class' ) ?? '' ),
				$default_root ? self::split_on_whitespace( $default_root->get_root_attribute( 'class' ) ?? '' ) : array()
			);
			if ( $classes ) {
				$attributes['className'] = implode( ' ', $classes );
			}
		}

		$html_attributes = array(
			'ariaLabel' => 'aria-label',
			'anchor'    => 'id',
		);
		foreach ( $html_attributes as $name => $html_attribute ) {
			if ( empty( $version['supports'][ $name ] ) ) {
				continue;
			}
			$value = (string) $root->get_root_attribute( $html_attribute );
			if ( '' !== $value ) {
				$attributes[ $name ] = $value;
			} elseif ( '' !== $html && ! $root->has_attribute_value( $html_attribute, (string) ( $attributes[ $name ] ?? '' ) ) ) {
				unset( $attributes[ $name ] );
			}
		}
		return $attributes;
	}

	/**
	 * Compares HTML, and ignores differences without a meaning, such as spaces and the order of attributes.
	 *
	 * @since 7.3.0
	 *
	 * @param string $actual   HTML.
	 * @param string $expected HTML that it should be.
	 * @return string|null Description of the first difference, or null if there is none.
	 */
	private static function compare_html( string $actual, string $expected ): ?string {
		if ( $actual === $expected ) {
			return null;
		}

		$actual_tokens   = self::get_tokens( $actual );
		$expected_tokens = self::get_tokens( $expected );
		$count           = max( count( $actual_tokens ), count( $expected_tokens ) );
		for ( $index = 0; $index < $count; $index++ ) {
			$actual_token   = $actual_tokens[ $index ] ?? null;
			$expected_token = $expected_tokens[ $index ] ?? null;
			$actual_label   = self::describe_token( $actual_token );
			$expected_label = self::describe_token( $expected_token );

			$is_equal = $actual_token && $expected_token && $actual_token['type'] === $expected_token['type'];
			if ( $is_equal ) {
				$is_equal = 'tag' === $actual_token['type']
					? $actual_label === $expected_label
					: self::collapse_whitespace( $actual_token['text'] ) === self::collapse_whitespace( $expected_token['text'] );
			}
			if ( ! $is_equal ) {
				/* translators: 1: Expected HTML tag or text. 2: Actual HTML tag or text. */
				return sprintf( __( 'Expected %1$s, but found %2$s.' ), $expected_label, $actual_label );
			}

			$message = self::compare_attributes( $actual_token['attributes'], $expected_token['attributes'], $actual_label );
			if ( null !== $message ) {
				return $message;
			}
		}
		return null;
	}

	/**
	 * Splits HTML into tags, text, and comments.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html HTML.
	 * @return array<int, array{type: string, name: string, attributes: array<string, string>, text: string}> Tokens.
	 */
	private static function get_tokens( string $html ): array {
		$processor = new WP_HTML_Tag_Processor( $html );
		$tokens    = array();
		while ( $processor->next_token() ) {
			$token = array(
				'type'       => '#tag' === $processor->get_token_type() ? 'tag' : (string) $processor->get_token_name(),
				'name'       => '',
				'attributes' => array(),
				'text'       => $processor->get_modifiable_text(),
			);
			if ( 'tag' !== $token['type'] ) {
				if ( '#text' !== $token['type'] || ! preg_match( '~^[\t\n\r\v\f ]*$~D', $token['text'] ) ) {
					$tokens[] = $token;
				}
				continue;
			}

			$name          = strtolower( $processor->get_tag() );
			$token['name'] = ( $processor->is_tag_closer() ? '/' : '' ) . $name;
			foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? array() as $attribute ) {
				$value = $processor->get_attribute( $attribute );
				$value = true === $value ? '' : $value;
				if (
					'' !== $value ||
					str_starts_with( $attribute, 'data-' ) ||
					in_array( $attribute, self::BOOLEAN_ATTRIBUTES, true ) ||
					in_array( $attribute, self::ENUMERATED_ATTRIBUTES, true )
				) {
					$token['attributes'][ $attribute ] = $value;
				}
			}
			$text          = $token['text'];
			$token['text'] = '';
			$tokens[]      = $token;

			// Elements such as `<textarea>` are one token.
			if ( '' !== trim( $text ) ) {
				$tokens[] = array(
					'type'       => '#text',
					'name'       => '',
					'attributes' => array(),
					'text'       => $text,
				);
			}
			// `<path />` is the same as `<path></path>`.
			if ( $processor->has_self_closing_flag() && ! WP_HTML_Processor::is_void( $processor->get_tag() ) ) {
				$tokens[] = array(
					'type'       => 'tag',
					'name'       => "/{$name}",
					'attributes' => array(),
					'text'       => '',
				);
			}
		}
		return $tokens;
	}

	/**
	 * Describes a token in a message.
	 *
	 * @since 7.3.0
	 *
	 * @param array|null $token Token, or null at the end of the HTML.
	 * @return string Description.
	 */
	private static function describe_token( ?array $token ): string {
		if ( ! $token ) {
			return __( 'the end of the block' );
		}
		return 'tag' === $token['type'] ? "`<{$token['name']}>`" : "`{$token['text']}`";
	}

	/**
	 * Compares the attributes of a tag.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, string> $actual   Attributes.
	 * @param array<string, string> $expected Attributes that it should have.
	 * @param string                $tag      Description of the tag.
	 * @return string|null Description of the first difference, or null if there is none.
	 */
	private static function compare_attributes( array $actual, array $expected, string $tag ): ?string {
		foreach ( $actual + $expected as $name => $value ) {
			if ( ! isset( $expected[ $name ] ) ) {
				/* translators: 1: Attribute name. 2: HTML tag. */
				return sprintf( __( 'Unexpected attribute `%1$s` in %2$s.' ), $name, $tag );
			}
			if ( ! isset( $actual[ $name ] ) ) {
				/* translators: 1: Attribute name. 2: Attribute value. 3: HTML tag. */
				return sprintf( __( 'Expected the attribute `%1$s` with the value `%2$s` in %3$s.' ), $name, $expected[ $name ], $tag );
			}
			if ( ! self::is_equal_attribute( $name, $actual[ $name ], $expected[ $name ] ) ) {
				/* translators: 1: Attribute name. 2: HTML tag. 3: Expected value. 4: Actual value. */
				return sprintf( __( 'Expected the attribute `%1$s` in %2$s to be `%3$s`, but found `%4$s`.' ), $name, $tag, $expected[ $name ], $actual[ $name ] );
			}
		}
		return null;
	}

	/**
	 * Compares the values of an HTML attribute.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name     Attribute name.
	 * @param string $actual   Value.
	 * @param string $expected Value that it should have.
	 * @return bool Whether the values have the same meaning.
	 */
	private static function is_equal_attribute( string $name, string $actual, string $expected ): bool {
		if ( $actual === $expected || in_array( $name, self::BOOLEAN_ATTRIBUTES, true ) ) {
			return true;
		}
		if ( 'class' === $name ) {
			$actual   = self::split_on_whitespace( $actual );
			$expected = self::split_on_whitespace( $expected );
			return ! array_diff( $actual, $expected ) && ! array_diff( $expected, $actual );
		}
		return 'style' === $name && self::get_styles( $actual ) === self::get_styles( $expected );
	}

	/**
	 * Splits a `style` attribute into its properties.
	 *
	 * @since 7.3.0
	 *
	 * @param string $style Value of a `style` attribute.
	 * @return array<string, string> Normalized values by property, sorted.
	 */
	private static function get_styles( string $style ): array {
		$styles = array();
		foreach ( explode( ';', preg_replace( '~;?\s*$~D', '', $style ) ) as $declaration ) {
			$parts  = explode( ':', $declaration, 2 );
			$values = array();
			foreach ( self::split_on_whitespace( $parts[1] ?? '' ) as $value ) {
				if ( preg_match( '~^[+-]?(?:0+\.?0*|\.0+)(?![.\d])~', $value ) ) {
					$value = '0';
				} elseif ( str_starts_with( $value, '.' ) ) {
					$value = "0{$value}";
				}
				$values[] = $value;
			}
			$styles[ trim( $parts[0] ) ] = preg_replace( '~^url\s*\([\'"\s]*(.*?)[\'"\s]*\)$~D', 'url($1)', implode( ' ', $values ) );
		}
		ksort( $styles );
		return $styles;
	}

	/**
	 * Replaces consecutive whitespace with a space.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return string Text.
	 */
	private static function collapse_whitespace( string $text ): string {
		return implode( ' ', self::split_on_whitespace( $text ) );
	}

	/**
	 * Splits text on whitespace.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return string[] Parts.
	 */
	private static function split_on_whitespace( string $text ): array {
		// Like in JavaScript, only the ends include whitespace from Unicode, such as non-breaking spaces.
		$trimmed = preg_replace( '~^[\s\x{FEFF}\pZ]+|[\s\x{FEFF}\pZ]+$~uD', '', $text ) ?? $text;
		return '' === $trimmed ? array() : preg_split( '~[\t\n\r\v\f ]+~', $trimmed );
	}
}
