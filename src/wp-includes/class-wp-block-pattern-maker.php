<?php
/**
 * Blocks API: WP_Block_Pattern_Maker class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Turns blocks into a synced pattern, and other blocks like them into instances of it.
 *
 * The HTML of the blocks never changes, only the `metadata` in their comments. So the look and the content
 * stay the same everywhere. What is different between the places are the texts and images of an instance,
 * what it has in its slots, and the choices of its options.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Pattern_Maker {

	/**
	 * Attributes that an option can change in the HTML of a block. From `_wp_update_static_block_wrapper()`.
	 *
	 * @since 7.3.0
	 */
	const OPTION_ATTRIBUTES = array( 'align', 'backgroundColor', 'borderColor', 'className', 'fontFamily', 'fontSize', 'gradient', 'layout', 'style', 'textColor' );

	/**
	 * How many combinations of choices to compare another place with.
	 *
	 * @since 7.3.0
	 */
	const MAX_COMBINATIONS = 200;

	/**
	 * The blocks of the pattern, in the format of `WP_Block_Markup_Tree`.
	 *
	 * @since 7.3.0
	 * @var array[]
	 */
	private $blocks;

	/**
	 * The same blocks, in the format of `WP_Block_Markup::read()`.
	 *
	 * @since 7.3.0
	 * @var array[]
	 */
	private $description;

	/**
	 * Names of the blocks with content, by reference.
	 *
	 * @since 7.3.0
	 * @var array<string, string>
	 */
	private $content = array();

	/**
	 * Slots by the reference of their container.
	 *
	 * @since 7.3.0
	 * @var array<string, array>
	 */
	private $slots = array();

	/**
	 * Options by name, each with a `label`, and `choices` with their `changes` by reference.
	 *
	 * @since 7.3.0
	 * @var array<string, array>
	 */
	private $options = array();

	/**
	 * Problems.
	 *
	 * @since 7.3.0
	 * @var WP_Error
	 */
	private $errors;

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks      Blocks next to each other, in the format of `WP_Block_Markup_Tree`, with a `ref`.
	 * @param array[] $description The same blocks from `WP_Block_Markup::read()`.
	 * @param array   $parts       {
	 *     What instances can change.
	 *
	 *     @type array[] $content Optional. Blocks with content, each with a `ref` and a `name`. All others get a name on their own.
	 *     @type array[] $options Optional. Options, each with a `name`, a `label`, and `choices` with `value`, `label` and `changes`.
	 *     @type array[] $slots   Optional. Containers that people fill, each with a `ref`, a `name`, `accepts`, `min` and `max`.
	 * }
	 */
	public function __construct( array $blocks, array $description, array $parts ) {
		$this->blocks      = $blocks;
		$this->description = $description;
		$this->errors      = new WP_Error();

		$all = self::index( $description );
		foreach ( $all as $ref => $block ) {
			if ( preg_grep( '/^(?:invalid_markup|outdated_markup|not_checked|unknown_block):/', $block['problems'] ?? array() ) ) {
				/* translators: %s: Reference of a block. */
				$this->errors->add( 'invalid_markup', sprintf( __( 'The block "%s" has a problem. Repair it first with `core/content-blocks-update`.' ), $ref ) );
			}
		}
		$this->read_slots( $parts['slots'] ?? array(), $all );
		$this->read_options( $parts['options'] ?? array(), $all );
		$this->read_content( $parts['content'] ?? array(), $all );
	}

	/**
	 * Returns the problems with what the pattern should be.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Error Problems. Empty if there are none.
	 */
	public function get_errors(): WP_Error {
		return $this->errors;
	}

	/**
	 * Returns the content of the pattern.
	 *
	 * @since 7.3.0
	 *
	 * @return string Block markup.
	 */
	public function get_pattern(): string {
		return implode( "\n\n", array_map( array( $this, 'write' ), $this->blocks ) );
	}

	/**
	 * Returns an instance of the pattern that takes the place of blocks, and looks like them.
	 *
	 * @since 7.3.0
	 *
	 * @param int     $id          ID of the pattern.
	 * @param array[] $blocks      Blocks, in the format of `WP_Block_Markup_Tree`.
	 * @param array[] $description The same blocks from `WP_Block_Markup::read()`.
	 * @return string|WP_Error Block markup, or an error if the blocks have a difference that no instance can have.
	 */
	public function get_instance( int $id, array $blocks, array $description ) {
		$difference = '';
		foreach ( $this->get_combinations() as $values ) {
			$content = array();
			$slots   = array();
			$place   = $this->compare( $this->apply( $this->description, $values ), $description, 'blocks', $content, $slots );
			if ( null !== $place ) {
				// The one of the pattern as it is says the most.
				$difference = '' === $difference ? $place : $difference;
				continue;
			}

			$attributes = array_filter(
				array(
					'ref'     => $id,
					'content' => $content,
					'options' => array_filter( $values, fn( string $value, string $name ): bool => $value !== $this->options[ $name ]['choices'][0]['value'], ARRAY_FILTER_USE_BOTH ),
				)
			);
			$own        = self::index( $blocks );
			$markup     = '';
			foreach ( $slots as $name => $ref ) {
				$inner   = implode( "\n\n", array_map( array( 'WP_Block_Markup_Tree', 'serialize' ), $own[ $ref ]['innerBlocks'] ) );
				$markup .= get_comment_delimited_block_content( 'core/slot', compact( 'name' ), '' === $inner ? '' : "\n{$inner}\n" ) . "\n";
			}
			return get_comment_delimited_block_content( 'core/block', $attributes, '' === $markup ? '' : "\n{$markup}" );
		}
		return new WP_Error( 'different_blocks', $difference );
	}

	/**
	 * Returns the blocks whose texts and images people change in an instance, with the name that they get.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, string> Names by the name of the block type.
	 */
	private static function get_content_blocks(): array {
		return array(
			'core/heading'   => __( 'Title' ),
			'core/paragraph' => __( 'Text' ),
			'core/image'     => __( 'Image' ),
			'core/button'    => __( 'Button' ),
			'core/list-item' => __( 'Item' ),
			'core/icon'      => __( 'Icon' ),
		);
	}

	/**
	 * Returns all blocks by their reference, also the inner ones.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks Blocks.
	 * @return array<string, array> Blocks.
	 */
	private static function index( array $blocks ): array {
		$all = array();
		foreach ( $blocks as $block ) {
			$all += array( $block['ref'] => $block ) + self::index( $block['innerBlocks'] ?? array() );
		}
		return $all;
	}

	/**
	 * Reads the slots.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $slots Slots.
	 * @param array   $all   Descriptions of all blocks by their reference.
	 */
	private function read_slots( array $slots, array $all ): void {
		foreach ( $slots as $index => $slot ) {
			if ( ! isset( $all[ $slot['ref'] ] ) || empty( $all[ $slot['ref'] ]['innerBlocks'] ) ) {
				$this->errors->add( 'unknown_ref', "slots[{$index}].ref: " . __( 'This must be one of the blocks, and have blocks in it.' ) );
				continue;
			}
			$accepts    = $slot['accepts'] ?? array();
			$blocks     = array_values( array_filter( $accepts, static fn( string $name ): bool => WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) );
			$definition = array( 'type' => $accepts || isset( $slot['min'] ) || isset( $slot['max'] ) ? 'repeat' : 'free' ) + array_filter(
				array(
					'allowedBlocks'   => $blocks,
					'allowedPatterns' => array_values( array_diff( $accepts, $blocks ) ),
					'max'             => $slot['max'] ?? 0,
				)
			);
			if ( isset( $slot['min'] ) ) {
				// Without items, the site leaves out the container.
				$definition += 0 === $slot['min'] ? array( 'optional' => true ) : array( 'min' => $slot['min'] );
			}
			$this->slots[ $slot['ref'] ] = array(
				'name' => $slot['name'],
				'slot' => $definition,
			);
		}
	}

	/**
	 * Reads the options.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $options Options.
	 * @param array   $all     Descriptions of all blocks by their reference.
	 */
	private function read_options( array $options, array $all ): void {
		$sources = self::index( $this->blocks );
		foreach ( $options as $index => $option ) {
			$path    = "options[{$index}]";
			$choices = array_values( $option['choices'] );
			if ( ! empty( $choices[0]['changes'] ) ) {
				$this->errors->add( 'invalid_option', "{$path}.choices[0]: " . __( 'The first choice is how the blocks look now, so it has no changes.' ) );
			}
			foreach ( $choices as $number => $choice ) {
				$changes = array();
				foreach ( $choice['changes'] ?? array() as $place => $change ) {
					$block = $all[ $change['ref'] ] ?? null;
					$where = "{$path}.choices[{$number}].changes[{$place}]";
					if ( ! $block ) {
						$this->errors->add( 'unknown_ref', "{$where}.ref: " . __( 'This must be one of the blocks.' ) );
						continue;
					}
					$allowed   = 'core/media-text' === $block['name'] ? array_merge( self::OPTION_ATTRIBUTES, array( 'mediaPosition', 'mediaWidth', 'verticalAlignment' ) ) : self::OPTION_ATTRIBUTES;
					// PHP reads the attributes of a block without HTML when it renders it.
					$has_html  = '' !== ( $sources[ $change['ref'] ]['originalContent'] ?? '' );
					$forbidden = ! $has_html ? array() : array_diff( array_keys( $change['attributes'] ?? array() ), $allowed );
					if ( $forbidden ) {
						$this->errors->add( 'invalid_option', "{$where}.attributes: " . __( 'An option can not change this:' ) . ' ' . implode( ', ', $forbidden ) . '. ' . __( 'It can change:' ) . ' ' . implode( ', ', $allowed ) . '.' );
					}
					$changes[ $change['ref'] ] = array_intersect_key( $change, array_flip( array( 'attributes', 'hidden' ) ) );
				}
				$choices[ $number ]['changes'] = $changes;
			}
			$this->options[ $option['name'] ] = array( 'choices' => $choices ) + $option;
		}
	}

	/**
	 * Gives the blocks with content their names.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $names Names that someone chose.
	 * @param array   $all   Descriptions of all blocks by their reference.
	 */
	private function read_content( array $names, array $all ): void {
		$chosen = array_column( $names, 'name', 'ref' );
		$types  = self::get_content_blocks();
		$open   = array();
		// What is in a slot belongs to the instance.
		$walk = function ( array $blocks ) use ( &$walk, &$open, $types ): void {
			foreach ( $blocks as $block ) {
				if ( isset( $this->slots[ $block['ref'] ] ) ) {
					continue;
				}
				if ( isset( $types[ $block['name'] ?? '' ] ) && empty( $block['attributes']['metadata']['bindings'] ) ) {
					$open[ $block['ref'] ] = $block;
				}
				$walk( $block['innerBlocks'] ?? array() );
			}
		};
		$walk( $this->description );
		foreach ( $names as $index => $item ) {
			if ( ! isset( $open[ $item['ref'] ] ) ) {
				$this->errors->add( 'unknown_ref', "content[{$index}].ref: " . __( 'This must be a text, an image, or a button that is one of the blocks, and not in a slot or connected to something else.' ) );
			}
		}

		$used = array_values( $chosen );
		if ( count( $used ) !== count( array_unique( $used ) ) ) {
			$this->errors->add( 'invalid_name', 'content: ' . __( 'Two blocks can not have the same name, because they would have the same content.' ) );
		}
		foreach ( $open as $ref => $block ) {
			$name = $chosen[ $ref ] ?? $block['attributes']['metadata']['name'] ?? $types[ $block['name'] ];
			if ( ! isset( $chosen[ $ref ] ) ) {
				$base = $name;
				for ( $number = 2; in_array( $name, $used, true ); ++$number ) {
					$name = "{$base} {$number}";
				}
				$used[] = $name;
			}
			$this->content[ $ref ] = $name;
		}
	}

	/**
	 * Returns the attributes that an instance can change in a block with content.
	 *
	 * @since 7.3.0
	 *
	 * @param string $ref  Reference of the block.
	 * @param string $name Name of the block type.
	 * @return string[] Attributes.
	 */
	private function get_content_attributes( string $ref, string $name ): array {
		$attributes = get_block_bindings_supported_attributes( $name );
		if ( 'core/image' === $name && empty( self::index( $this->description )[ $ref ]['attributes']['caption'] ) ) {
			// The editor saves an empty caption for an image whose caption can change.
			$attributes = array_diff( $attributes, array( 'caption' ) );
		}
		return array_values( $attributes );
	}

	/**
	 * Returns the markup of a block, with what the pattern says about it.
	 *
	 * @since 7.3.0
	 *
	 * @param array $block Block.
	 * @return string Block markup.
	 */
	private function write( array $block ): string {
		$ref      = $block['ref'] ?? '';
		$metadata = $this->slots[ $ref ] ?? array();
		if ( isset( $this->content[ $ref ] ) ) {
			$attributes = $this->get_content_attributes( $ref, $block['name'] );
			$is_all     = get_block_bindings_supported_attributes( $block['name'] ) === $attributes;
			$metadata   = array(
				'name'     => $this->content[ $ref ],
				'bindings' => array_fill_keys( $is_all ? array( '__default' ) : $attributes, array( 'source' => 'core/pattern-overrides' ) ),
			);
		}
		foreach ( $this->options as $name => $option ) {
			if ( ! array_filter( $option['choices'], static fn( array $choice ): bool => isset( $choice['changes'][ $ref ] ) ) ) {
				continue;
			}
			$metadata['options'][ $name ] = array(
				'label'   => $option['label'] ?? $name,
				'choices' => array_map(
					static fn( array $choice ): array => array(
						'value' => $choice['value'],
						'label' => $choice['label'] ?? $choice['value'],
					) + ( $choice['changes'][ $ref ] ?? array() ),
					$option['choices']
				),
			);
		}

		if ( null !== $block['name'] ) {
			preg_match( '~^<!-- wp:(\S+)\s+(\{.*\}\s+)?(/?)-->$~s', $block['markup'][0], $parts );
			$attributes = empty( $parts[2] ) ? new stdClass() : json_decode( $parts[2] );
			$current    = (array) ( $attributes->metadata ?? array() );
			// These say which pattern the blocks came from, and they are one of their own now.
			$metadata = $metadata + array_diff_key( $current, array_flip( in_array( $ref, array_column( $this->blocks, 'ref' ), true ) ? array( 'patternName', 'categories' ) : array() ) );
			if ( $metadata !== $current ) {
				unset( $attributes->metadata );
				if ( $metadata ) {
					$attributes->metadata = $metadata;
				}
				$json               = (array) $attributes ? serialize_block_attributes( (array) $attributes ) . ' ' : '';
				$block['markup'][0] = "<!-- wp:{$parts[1]} {$json}{$parts[3]}-->";
			}
		}

		$markup = '';
		$index  = 0;
		foreach ( $block['markup'] as $part ) {
			$markup .= $part ?? $this->write( $block['innerBlocks'][ $index++ ] );
		}
		return $markup;
	}

	/**
	 * Returns all combinations of choices. The first one is how the pattern looks without a choice.
	 *
	 * @since 7.3.0
	 *
	 * @return array[] Values by the name of the option.
	 */
	private function get_combinations(): array {
		$combinations = array( array() );
		foreach ( $this->options as $name => $option ) {
			$next = array();
			foreach ( $option['choices'] as $choice ) {
				foreach ( $combinations as $combination ) {
					$next[] = $combination + array( $name => (string) $choice['value'] );
				}
			}
			$combinations = array_slice( $next, 0, self::MAX_COMBINATIONS );
		}
		return $combinations;
	}

	/**
	 * Applies choices to the descriptions of blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array[]  $blocks Descriptions.
	 * @param string[] $values Values by the name of the option.
	 * @return array[] Descriptions, without the blocks that a choice hides.
	 */
	private function apply( array $blocks, array $values ): array {
		$result = array();
		foreach ( $blocks as $block ) {
			foreach ( $values as $name => $value ) {
				foreach ( $this->options[ $name ]['choices'] as $choice ) {
					$change = (string) $choice['value'] === $value ? $choice['changes'][ $block['ref'] ] ?? array() : array();
					if ( ! empty( $change['hidden'] ) ) {
						continue 3;
					}
					$block['attributes'] = _wp_apply_pattern_changes( $block['attributes'] ?? array(), $change['attributes'] ?? array() );
				}
			}
			$block['innerBlocks'] = $this->apply( $block['innerBlocks'] ?? array(), $values );
			$result[]             = $block;
		}
		return $result;
	}

	/**
	 * Compares blocks with the ones of the pattern, and collects what is their own.
	 *
	 * @since 7.3.0
	 *
	 * @param array[]  $pattern Descriptions of the blocks in the pattern.
	 * @param array[]  $blocks  Descriptions of the other blocks.
	 * @param string   $path    Where they are.
	 * @param array[]  $content Gets the content by name.
	 * @param string[] $slots   Gets the references of the containers by the name of the slot.
	 * @return string|null What is different, or null if an instance can look the same.
	 */
	private function compare( array $pattern, array $blocks, string $path, array &$content, array &$slots ): ?string {
		if ( count( $pattern ) !== count( $blocks ) ) {
			/* translators: 1: Place. 2: Number of blocks. 3: Number of blocks in the pattern. */
			return sprintf( __( '%1$s: there are %2$d blocks, and %3$d in the pattern.' ), $path, count( $blocks ), count( $pattern ) );
		}
		foreach ( $pattern as $index => $block ) {
			$other = $blocks[ $index ];
			$place = "{$path}[{$index}] (" . ( $other['name'] ?? 'HTML' ) . ')';
			if ( ( $block['name'] ?? null ) !== ( $other['name'] ?? null ) ) {
				/* translators: 1: Place. 2: Name of a block. */
				return sprintf( __( '%1$s: this is %2$s in the pattern.' ), $place, $block['name'] ?? 'HTML' );
			}
			$own    = $other['attributes'] ?? array();
			$values = $block['attributes'] ?? array();
			unset( $own['metadata'], $values['metadata'] );
			$name = $this->content[ $block['ref'] ] ?? null;
			if ( null !== $name ) {
				$names            = array_flip( $this->get_content_attributes( $block['ref'], $block['name'] ) );
				$current          = array_intersect_key( $own, $names );
				$content[ $name ] = $current + array_fill_keys( array_keys( array_diff_key( array_intersect_key( $values, $names ), $current ) ), '' );
				$own              = array_diff_key( $own, $names );
				$values           = array_diff_key( $values, $names );
			}
			$different = array();
			foreach ( $own + $values as $key => $value ) {
				if ( self::sort( $own[ $key ] ?? '' ) !== self::sort( $values[ $key ] ?? '' ) ) {
					$different[] = $key;
				}
			}
			if ( $different ) {
				/* translators: 1: Place. 2: Names of attributes. */
				return sprintf( __( '%1$s: %2$s is different. Make it an option, or leave this place out.' ), $place, implode( ', ', $different ) );
			}
			if ( isset( $this->slots[ $block['ref'] ] ) ) {
				$slots[ $this->slots[ $block['ref'] ]['name'] ] = $other['ref'];
				continue;
			}
			$inner = $this->compare( $block['innerBlocks'] ?? array(), $other['innerBlocks'] ?? array(), "{$place}.innerBlocks", $content, $slots );
			if ( null !== $inner ) {
				return $inner;
			}
		}
		return null;
	}

	/**
	 * Sorts the keys of a value, because their order means nothing.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value Value.
	 * @return mixed Value.
	 */
	private static function sort( $value ) {
		if ( is_array( $value ) ) {
			$value = array_map( array( self::class, 'sort' ), $value );
			if ( ! array_is_list( $value ) ) {
				ksort( $value );
			}
		}
		return $value;
	}
}
