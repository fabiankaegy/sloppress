<?php
/**
 * Block Bindings API: WP_Block_Bindings_Source class.
 *
 * @package WordPress
 * @subpackage Block Bindings
 * @since 6.5.0
 */

/**
 * Class representing block bindings source.
 *
 * This class is designed for internal use by the Block Bindings registry.
 *
 * @since 6.5.0
 * @access private
 *
 * @see WP_Block_Bindings_Registry
 */
final class WP_Block_Bindings_Source {

	/**
	 * The name of the source.
	 *
	 * @since 6.5.0
	 * @var string
	 */
	public $name;

	/**
	 * The label of the source.
	 *
	 * @since 6.5.0
	 * @var string
	 */
	public $label;

	/**
	 * The function used to get the value from the source.
	 *
	 * @since 6.5.0
	 * @var callable
	 */
	private $get_value_callback;

	/**
	 * The context added to the blocks needed by the source.
	 *
	 * @since 6.5.0
	 * @var string[]|null
	 */
	public $uses_context = null;

	/**
	 * The fields of the source, or a function that returns them.
	 *
	 * @since 7.3.0
	 * @var array[]|callable|null
	 */
	private $fields = null;

	/**
	 * Constructor.
	 *
	 * Do not use this constructor directly. Instead, use the
	 * `WP_Block_Bindings_Registry::register` method or the `register_block_bindings_source` function.
	 *
	 * @since 6.5.0
	 *
	 * @param string $name              The name of the source.
	 * @param array  $source_properties The properties of the source.
	 */
	public function __construct( string $name, array $source_properties ) {
		$this->name = $name;
		foreach ( $source_properties as $property_name => $property_value ) {
			$this->$property_name = $property_value;
		}
	}

	/**
	 * Calls the callback function specified in the `$get_value_callback` property
	 * with the given arguments and returns the result. It can be modified with
	 * `block_bindings_source_value` filter.
	 *
	 * @since 6.5.0
	 * @since 6.7.0 `block_bindings_source_value` filter was added.
	 *
	 * @param array    $source_args    Array containing source arguments used to look up the override value, i.e. {"key": "foo"}.
	 * @param WP_Block $block_instance The block instance.
	 * @param string   $attribute_name The name of the target attribute.
	 * @return mixed The value of the source.
	 */
	public function get_value( array $source_args, $block_instance, string $attribute_name ) {
		$value = call_user_func_array( $this->get_value_callback, array( $source_args, $block_instance, $attribute_name ) );
		/**
		 * Filters the output of a block bindings source.
		 *
		 * @since 6.7.0
		 *
		 * @param mixed    $value          The computed value for the source.
		 * @param string   $name           The name of the source.
		 * @param array    $source_args    Array containing source arguments used to look up the override value, i.e. { "key": "foo" }.
		 * @param WP_Block $block_instance The block instance.
		 * @param string   $attribute_name The name of an attribute.
		 */
		return apply_filters( 'block_bindings_source_value', $value, $this->name, $source_args, $block_instance, $attribute_name );
	}

	/**
	 * Checks if the source declares its fields. This is a lot faster than getting them.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether it does.
	 */
	public function has_fields(): bool {
		return null !== $this->fields;
	}

	/**
	 * Gets the fields of the source, the values that a writer can choose from.
	 *
	 * @since 7.3.0
	 *
	 * @see register_block_bindings_source()
	 * @see WP_Block::get_block_bindings_source_fields()
	 *
	 * @param WP_Block|null $block Optional. The block that shows a value, because the fields can depend on what is around it. Default null.
	 * @return array[]|null The fields with all their properties, or null when the source does not declare them.
	 */
	public function get_fields( ?WP_Block $block = null ): ?array {
		if ( null === $this->fields ) {
			return null;
		}

		$fields = is_callable( $this->fields ) ? call_user_func( $this->fields, $block ) : $this->fields;

		return array_map( array( $this, 'prepare_field' ), $fields );
	}

	/**
	 * Adds the properties that a field does not have.
	 *
	 * @since 7.3.0
	 *
	 * @param array $field The field.
	 * @return array The field with all properties.
	 */
	private function prepare_field( array $field ): array {
		$field = array_merge(
			array(
				'label'      => $this->label,
				'type'       => 'string',
				'args'       => array(),
				'settings'   => array(),
				'post_types' => null,
			),
			$field
		);

		// Every date can be written in another way.
		if ( 'date' === $field['type'] ) {
			$field['settings'] += array(
				'format' => array(
					'label'   => __( 'Date format' ),
					'type'    => 'string',
					'default' => '',
				),
			);
		}

		if ( isset( $field['items'] ) ) {
			$field['items'] = array_map( array( $this, 'prepare_field' ), $field['items'] );
		}

		return $field;
	}

	/**
	 * Wakeup magic method.
	 *
	 * @since 6.5.0
	 */
	public function __wakeup() {
		throw new \LogicException( __CLASS__ . ' should never be unserialized' );
	}
}
