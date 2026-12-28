<?php
/**
 * Abilities API
 *
 * Defines WP_Ability class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 6.9.0
 */

declare( strict_types = 1 );

/**
 * Encapsulates the properties and methods related to a specific ability in the registry.
 *
 * @since 6.9.0
 *
 * @see WP_Abilities_Registry
 */
class WP_Ability {

	/**
	 * The default value for the `show_in_rest` meta.
	 *
	 * @since 6.9.0
	 * @var bool
	 */
	protected const DEFAULT_SHOW_IN_REST = false;

	/**
	 * The default value for the `public` meta.
	 *
	 * @since 7.1.0
	 * @var bool
	 */
	protected const DEFAULT_PUBLIC = false;

	/**
	 * The default ability annotations.
	 * They are not guaranteed to provide a faithful description of ability behavior.
	 *
	 * @since 6.9.0
	 * @var array<string, bool|null>
	 */
	protected static $default_annotations = array(
		// If true, the ability does not modify its environment.
		'readonly'    => null,
		/*
		 * If true, the ability may perform destructive updates to its environment.
		 * If false, the ability performs only additive updates.
		 */
		'destructive' => null,
		/*
		 * If true, calling the ability repeatedly with the same arguments will have no additional effect
		 * on its environment.
		 */
		'idempotent'  => null,
		/*
		 * If true, the ability may interact with systems outside of the site, such as remote HTTP services
		 * or email recipients.
		 * If false, the ability only interacts with the site itself.
		 */
		'open_world'  => null,
	);

	/**
	 * The name of the ability, with its namespace.
	 * Example: `my-plugin/my-ability`.
	 *
	 * @since 6.9.0
	 * @var string
	 */
	protected $name;

	/**
	 * The human-readable ability label.
	 *
	 * @since 6.9.0
	 * @var string
	 */
	protected $label;

	/**
	 * The detailed ability description.
	 *
	 * @since 6.9.0
	 * @var string
	 */
	protected $description;

	/**
	 * The ability category.
	 *
	 * @since 6.9.0
	 * @var string
	 */
	protected $category;

	/**
	 * The optional ability input schema.
	 *
	 * @since 6.9.0
	 * @var array<string, mixed>
	 */
	protected $input_schema = array();

	/**
	 * The optional ability output schema.
	 *
	 * @since 6.9.0
	 * @var array<string, mixed>
	 */
	protected $output_schema = array();

	/**
	 * Whether a person has to agree before an agent runs the ability: a boolean, `always`, or a function that gets the
	 * input and returns one of these.
	 *
	 * @since 7.3.0
	 * @var bool|string|callable|null
	 */
	protected $needs_person = null;

	/**
	 * The input that somebody has decided about, as a hash, while it runs. Empty otherwise.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private string $decided = '';

	/**
	 * Returns what the ability is about to do, as one sentence for a person, or as an array of it and a verb for the
	 * button. Gets the input.
	 *
	 * @since 7.3.0
	 * @var callable|null
	 */
	protected $describe_callback = null;

	/**
	 * Returns a name for what a yes allows beyond one call. Gets the input.
	 *
	 * @since 7.3.0
	 * @var callable|null
	 */
	protected $approval_scope_callback = null;

	/**
	 * The ability execute callback.
	 *
	 * @since 6.9.0
	 * @var callable(mixed): (mixed|WP_Error)
	 */
	protected $execute_callback;

	/**
	 * The optional ability permission callback.
	 *
	 * @since 6.9.0
	 * @var callable(mixed): (bool|WP_Error)
	 */
	protected $permission_callback;

	/**
	 * The optional capabilities the current user must have to run the ability.
	 *
	 * @since 7.2.0
	 * @var list<string>
	 */
	protected $required_capabilities = array();

	/**
	 * What the ability says about itself, for the limits of apps and AIs.
	 *
	 * @since 7.3.0
	 * @var array<string, mixed>
	 */
	protected $access = array();

	/**
	 * The optional ability metadata.
	 *
	 * @since 6.9.0
	 * @var array<string, mixed>
	 */
	protected $meta;

	/**
	 * Constructor.
	 *
	 * Do not use this constructor directly. Instead, use the `wp_register_ability()` function.
	 *
	 * @access private
	 *
	 * @since 6.9.0
	 * @since 7.1.0 Added the `public` meta argument.
	 * @since 7.2.0 Added the `required_capabilities` argument.
	 * @since 7.3.0 Added the `open_world` annotation.
	 *
	 * @see wp_register_ability()
	 *
	 * @param string               $name The name of the ability, with its namespace.
	 * @param array<string, mixed> $args {
	 *     An associative array of arguments for the ability.
	 *
	 *     @type string               $label                 The human-readable label for the ability.
	 *     @type string               $description           A detailed description of what the ability does.
	 *     @type string               $category              The ability category slug this ability belongs to.
	 *     @type callable             $execute_callback      A callback function to execute when the ability is invoked.
	 *                                                       Receives optional mixed input and returns mixed result or WP_Error.
	 *     @type callable             $permission_callback   A callback function to check permissions before execution.
	 *                                                       Receives optional mixed input and returns bool or WP_Error.
	 *                                                       Required unless `$required_capabilities` lists at least one capability.
	 *     @type list<string>         $required_capabilities Optional. Minimum capabilities required for every execution of the
	 *                                                       ability, regardless of input. They are checked before
	 *                                                       `$permission_callback`, which handles input-dependent requirements.
	 *     @type array<string, mixed> $access                {
	 *         Optional. What the ability does, for the limits of apps and AIs. See wp_get_ability_access().
	 *
	 *         @type list<string>          $capabilities    Optional. For an ability with a `$permission_callback`: a user needs at
	 *                                                      least one of these. It is only for people who read it, and the callback
	 *                                                      still decides. An ability in several groups has a list for each,
	 *                                                      by the name of the group.
	 *         @type list<string>|callable $effects         Optional. What the ability does: 'read', 'change', 'live' when visitors
	 *                                                      see it at once, and 'delete' when nobody can take it back. A callback
	 *                                                      gets the input, or null. By default, the annotations decide.
	 *         @type string|callable       $group           Optional. 'content', 'media', 'design', 'users' or 'settings'. A
	 *                                                      callback gets the input, or null for the main one. It can
	 *                                                      return a list when the input is about several. Then the
	 *                                                      strictest limit counts.
	 *         @type callable              $subject         Optional. Gets the input, and returns a `url` where the person can do
	 *                                                      the same, and a `version`, because an answer only counts for the
	 *                                                      one that the person saw. The question is `$describe_callback`.
	 *                                                      An ability that asks by itself returns its `question`, as
	 *                                                      wp_ask_person() takes it. Then the person only gets that one: the
	 *                                                      answer counts for both, because it is the same question.
	 *         @type callable              $review_callback Optional. Gets the input, and stores a proposal in place of the change.
	 *     }
	 *     @type array<string, mixed> $input_schema          Optional. JSON Schema definition for the ability's input.
	 *     @type array<string, mixed> $output_schema         Optional. JSON Schema definition for the ability's output.
	 *     @type array<string, mixed> $meta                  {
	 *         Optional. Additional metadata for the ability.
	 *
	 *         @type array<string, bool|null> $annotations  {
	 *             Optional. Semantic annotations describing the ability's behavioral characteristics.
	 *             These annotations are hints for tooling and documentation.
	 *
	 *             @type bool|null $readonly    Optional. If true, the ability does not modify its environment.
	 *             @type bool|null $destructive Optional. If true, the ability may perform destructive updates to its environment.
	 *                                          If false, the ability performs only additive updates.
	 *             @type bool|null $idempotent  Optional. If true, calling the ability repeatedly with the same arguments
	 *                                          will have no additional effect on its environment.
	 *             @type bool|null $open_world  Optional. If true, the ability may interact with systems outside of the site,
	 *                                          such as remote HTTP services or email recipients. If false, the ability
	 *                                          only interacts with the site itself.
	 *         }
	 *         @type bool                     $public       Optional. Whether the ability is meant to be available
	 *                                                      to clients such as the REST API, MCP, or AI agents.
	 *                                                      Seeds the default for per-channel flags like
	 *                                                      `$show_in_rest`. Defaults to false.
	 *         @type bool                     $show_in_rest Optional. Whether to expose this ability in the REST API.
	 *                                                      Default is the value of `$public` when set, false otherwise.
	 *     }
	 * }
	 */
	public function __construct( string $name, array $args ) {
		$this->name = $name;

		$properties = $this->prepare_properties( $args );

		foreach ( $properties as $property_name => $property_value ) {
			if ( ! property_exists( $this, $property_name ) ) {
				_doing_it_wrong(
					__METHOD__,
					sprintf(
						/* translators: %s: Property name. */
						__( 'Property "%1$s" is not a valid property for ability "%2$s". Please check the %3$s class for allowed properties.' ),
						'<code>' . esc_html( $property_name ) . '</code>',
						'<code>' . esc_html( $this->name ) . '</code>',
						'<code>' . __CLASS__ . '</code>'
					),
					'6.9.0'
				);
				continue;
			}

			$this->$property_name = $property_value;
		}
	}

	/**
	 * Prepares and validates the properties used to instantiate the ability.
	 *
	 * Errors are thrown as exceptions instead of WP_Errors to allow for simpler handling and overloading. They are then
	 * caught and converted to a WP_Error by WP_Abilities_Registry::register().
	 *
	 * @since 6.9.0
	 * @since 7.1.0 Added the `public` meta argument.
	 * @since 7.2.0 Added the `required_capabilities` argument.
	 * @since 7.3.0 Added the `open_world` annotation.
	 *
	 * @see WP_Abilities_Registry::register()
	 *
	 * @param array<string, mixed> $args {
	 *     An associative array of arguments used to instantiate the ability class.
	 *
	 *     @type string               $label                 The human-readable label for the ability.
	 *     @type string               $description           A detailed description of what the ability does.
	 *     @type string               $category              The ability category slug this ability belongs to.
	 *     @type callable             $execute_callback      A callback function to execute when the ability is invoked.
	 *                                                       Receives optional mixed input and returns mixed result or WP_Error.
	 *     @type callable             $permission_callback   A callback function to check permissions before execution.
	 *                                                       Receives optional mixed input and returns bool or WP_Error.
	 *                                                       Required unless `$required_capabilities` lists at least one capability.
	 *     @type list<string>         $required_capabilities Optional. Minimum capabilities required for every execution of the
	 *                                                       ability, regardless of input. They are checked before
	 *                                                       `$permission_callback`, which handles input-dependent requirements.
	 *     @type array<string, mixed> $input_schema          Optional. JSON Schema definition for the ability's input. Required if ability accepts an input.
	 *     @type array<string, mixed> $output_schema         Optional. JSON Schema definition for the ability's output.
	 *     @type array<string, mixed> $meta                  {
	 *         Optional. Additional metadata for the ability.
	 *
	 *         @type array<string, bool|null> $annotations  {
	 *             Optional. Semantic annotations describing the ability's behavioral characteristics.
	 *             These annotations are hints for tooling and documentation.
	 *
	 *             @type bool|null $readonly    Optional. If true, the ability does not modify its environment.
	 *             @type bool|null $destructive Optional. If true, the ability may perform destructive updates to its environment.
	 *                                          If false, the ability performs only additive updates.
	 *             @type bool|null $idempotent  Optional. If true, calling the ability repeatedly with the same arguments
	 *                                          will have no additional effect on its environment.
	 *             @type bool|null $open_world  Optional. If true, the ability may interact with systems outside of the site,
	 *                                          such as remote HTTP services or email recipients. If false, the ability
	 *                                          only interacts with the site itself.
	 *         }
	 *         @type bool                     $public       Optional. Whether the ability is meant to be available
	 *                                                      to clients such as the REST API, MCP, or AI agents.
	 *                                                      Seeds the default for per-channel flags like
	 *                                                      `$show_in_rest`. Defaults to false.
	 *         @type bool                     $show_in_rest Optional. Whether to expose this ability in the REST API.
	 *                                                      Default is the value of `$public` when set, false otherwise.
	 *     }
	 * }
	 * @return array<string, mixed> {
	 *     An associative array of arguments with validated and prepared properties for the ability class.
	 *
	 *     @type string               $label                 The human-readable label for the ability.
	 *     @type string               $description           A detailed description of what the ability does.
	 *     @type string               $category              The ability category slug this ability belongs to.
	 *     @type callable             $execute_callback      A callback function to execute when the ability is invoked.
	 *                                                       Receives optional mixed input and returns mixed result or WP_Error.
	 *     @type callable             $permission_callback   A callback function to check permissions before execution.
	 *                                                       Receives optional mixed input and returns bool or WP_Error.
	 *                                                       Required unless `$required_capabilities` lists at least one capability.
	 *     @type list<string>         $required_capabilities Optional. Minimum capabilities required for every execution of the
	 *                                                       ability, regardless of input. They are checked before
	 *                                                       `$permission_callback`, which handles input-dependent requirements.
	 *     @type array<string, mixed> $input_schema          Optional. JSON Schema definition for the ability's input.
	 *     @type array<string, mixed> $output_schema         Optional. JSON Schema definition for the ability's output.
	 *     @type array<string, mixed> $meta                  {
	 *         Additional metadata for the ability.
	 *
	 *         @type array<string, bool|null> $annotations  {
	 *             Semantic annotations describing the ability's behavioral characteristics.
	 *             These annotations are hints for tooling and documentation.
	 *
	 *             @type bool|null $readonly    If true, the ability does not modify its environment.
	 *             @type bool|null $destructive If true, the ability may perform destructive updates to its environment.
	 *                                          If false, the ability performs only additive updates.
	 *             @type bool|null $idempotent  If true, calling the ability repeatedly with the same arguments
	 *                                          will have no additional effect on its environment.
	 *             @type bool|null $open_world  If true, the ability may interact with systems outside of the site,
	 *                                          such as remote HTTP services or email recipients. If false, the ability
	 *                                          only interacts with the site itself.
	 *         }
	 *         @type bool                     $public       Whether the ability is meant to be available to clients
	 *                                                      such as the REST API, MCP, or AI agents. Defaults to
	 *                                                      false.
	 *         @type bool                     $show_in_rest Whether to expose this ability in the REST API.
	 *     }
	 * }
	 * @throws InvalidArgumentException if an argument is invalid.
	 */
	protected function prepare_properties( array $args ): array {
		// Required args must be present and of the correct type.
		if ( empty( $args['label'] ) || ! is_string( $args['label'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties must contain a `label` string.' )
			);
		}

		if ( empty( $args['description'] ) || ! is_string( $args['description'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties must contain a `description` string.' )
			);
		}

		if ( empty( $args['category'] ) || ! is_string( $args['category'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties must contain a `category` string.' )
			);
		}

		// If we are not overriding `ability_class` parameter during instantiation, then we need to validate the execute_callback.
		if ( get_class( $this ) === self::class && ( empty( $args['execute_callback'] ) || ! is_callable( $args['execute_callback'] ) ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties must contain a valid `execute_callback` function.' )
			);
		}

		if ( isset( $args['required_capabilities'] ) && ! self::is_valid_capability_list( $args['required_capabilities'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties should provide a valid `required_capabilities` list of non-empty strings.' )
			);
		}

		/*
		 * Validate the permission_callback, unless a custom `ability_class` is used.
		 * It can be left out when the ability declares required capabilities.
		 */
		if ( get_class( $this ) === self::class ) {
			if ( isset( $args['permission_callback'] ) ) {
				if ( ! is_callable( $args['permission_callback'] ) ) {
					throw new InvalidArgumentException(
						__( 'The ability properties must provide a valid `permission_callback` function.' )
					);
				}
			} elseif ( empty( $args['required_capabilities'] ) ) {
				throw new InvalidArgumentException(
					__( 'The ability properties must provide a valid `permission_callback` function or a non-empty `required_capabilities` list.' )
				);
			}
		}

		// Optional args only need to be of the correct type if they are present.
		if ( isset( $args['input_schema'] ) && ! is_array( $args['input_schema'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties should provide a valid `input_schema` definition.' )
			);
		}

		if ( isset( $args['output_schema'] ) && ! is_array( $args['output_schema'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties should provide a valid `output_schema` definition.' )
			);
		}

		if ( isset( $args['meta'] ) && ! is_array( $args['meta'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties should provide a valid `meta` array.' )
			);
		}

		if ( isset( $args['meta']['annotations'] ) && ! is_array( $args['meta']['annotations'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability meta should provide a valid `annotations` array.' )
			);
		}

		if ( isset( $args['meta']['show_in_rest'] ) && ! is_bool( $args['meta']['show_in_rest'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability meta should provide a valid `show_in_rest` boolean.' )
			);
		}

		if ( isset( $args['meta']['public'] ) && ! is_bool( $args['meta']['public'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability meta should provide a valid `public` boolean.' )
			);
		}

		if ( isset( $args['needs_person'] ) && ! is_bool( $args['needs_person'] ) && ! in_array( $args['needs_person'], array( 'always', 'connected' ), true ) && ! is_callable( $args['needs_person'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties should provide a boolean, `always`, `connected`, or a function as `needs_person`.' )
			);
		}

		if ( isset( $args['describe_callback'] ) && ! is_callable( $args['describe_callback'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties should provide a valid `describe_callback` function.' )
			);
		}

		if ( isset( $args['approval_scope_callback'] ) && ! is_callable( $args['approval_scope_callback'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties should provide a valid `approval_scope_callback` function.' )
			);
		}

		if ( isset( $args['access'] ) && ! is_array( $args['access'] ) ) {
			throw new InvalidArgumentException(
				__( 'The ability properties should provide a valid `access` array.' )
			);
		}

		$args['access']                ??= array();
		$args['input_schema']          ??= array();
		$args['output_schema']         ??= array();
		$args['required_capabilities'] ??= array();

		// Set defaults for optional meta.
		$args['meta'] = wp_parse_args(
			$args['meta'] ?? array(),
			array(
				'annotations' => static::$default_annotations,
			)
		);

		$args['meta']['annotations'] = wp_parse_args(
			$args['meta']['annotations'],
			static::$default_annotations
		);

		/*
		 * Resolve `show_in_rest` from most specific to least specific: an explicit
		 * `show_in_rest` value wins, then the high-level `public` flag seeds the
		 * default, then the built-in default applies.
		 */
		$args['meta']['show_in_rest'] ??= $args['meta']['public'] ?? self::DEFAULT_SHOW_IN_REST;
		$args['meta']['public']       ??= self::DEFAULT_PUBLIC;

		return $args;
	}

	/**
	 * Retrieves the name of the ability, with its namespace.
	 * Example: `my-plugin/my-ability`.
	 *
	 * @since 6.9.0
	 *
	 * @return string The ability name, with its namespace.
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Retrieves the human-readable label for the ability.
	 *
	 * @since 6.9.0
	 *
	 * @return string The human-readable ability label.
	 */
	public function get_label(): string {
		return $this->label;
	}

	/**
	 * Retrieves the detailed description for the ability.
	 *
	 * @since 6.9.0
	 *
	 * @return string The detailed description for the ability.
	 */
	public function get_description(): string {
		return $this->description;
	}

	/**
	 * Retrieves the ability category for the ability.
	 *
	 * @since 6.9.0
	 *
	 * @return string The ability category for the ability.
	 */
	public function get_category(): string {
		return $this->category;
	}

	/**
	 * Retrieves the input schema for the ability.
	 *
	 * @since 6.9.0
	 *
	 * @return array<string, mixed> The input schema for the ability.
	 */
	public function get_input_schema(): array {
		return $this->input_schema;
	}

	/**
	 * Retrieves the output schema for the ability.
	 *
	 * @since 6.9.0
	 *
	 * @return array<string, mixed> The output schema for the ability.
	 */
	public function get_output_schema(): array {
		return $this->output_schema;
	}

	/**
	 * Retrieves the metadata for the ability.
	 *
	 * @since 6.9.0
	 *
	 * @return array<string, mixed> The metadata for the ability.
	 */
	public function get_meta(): array {
		return $this->meta;
	}

	/**
	 * Retrieves the capabilities the current user must have to run the ability.
	 *
	 * @since 7.2.0
	 *
	 * @return list<string> The required capabilities. Empty when the ability declares none.
	 */
	public function get_required_capabilities(): array {
		return $this->required_capabilities;
	}

	/**
	 * Retrieves what the ability says about itself, for the limits of apps and AIs.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> See the `$access` argument of the constructor.
	 */
	public function get_access(): array {
		return $this->access;
	}

	/**
	 * Retrieves what the ability does.
	 *
	 * An ability that does not say it counts as the worst that is possible.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Optional. The input. Default `null`.
	 * @return list<string> 'read', 'change', 'live' and 'delete', at least one of them, 'person' when a person has to decide
	 *                      about it, see needs_person(), and 'always' when no setting changes that.
	 */
	public function get_effects( $input = null ): array {
		$effects = $this->get_declared_effects( $input );
		if ( $this->needs_person( $input ) ) {
			$effects[] = 'person';
		}
		if ( $this->always_needs_person( $input ) ) {
			$effects[] = 'always';
		}
		return $effects;
	}

	/**
	 * Retrieves what the ability does, without the question who decides about it.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input The input.
	 * @return list<string> See get_effects().
	 */
	private function get_declared_effects( $input ): array {
		$effects = $this->access['effects'] ?? null;
		if ( is_callable( $effects ) ) {
			try {
				$effects = $effects( $input );
			} catch ( Throwable $e ) {
				$effects = array( 'live', 'delete' );
			}
		}
		if ( null === $effects ) {
			$annotations = (array) $this->get_meta_item( 'annotations' );
			if ( true === ( $annotations['readonly'] ?? null ) ) {
				return array( 'read' );
			}
			// It says that nobody has to agree. It can still ask on its own, and that is the only question then.
			// When it also says that something gets lost, that counts.
			if ( false === $this->needs_person && true !== ( $annotations['destructive'] ?? null ) ) {
				return array( 'change' );
			}
			return false === ( $annotations['destructive'] ?? null ) ? array( 'live' ) : array( 'live', 'delete' );
		}
		$known = array_values( array_intersect( array( 'read', 'change', 'live', 'delete' ), (array) $effects ) );
		return $known && count( $known ) === count( (array) $effects ) ? $known : array( 'live', 'delete' );
	}

	/**
	 * Says whether the ability tells anything about what it does. Many of plugins do not, because nothing asked for it before.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether it does.
	 */
	public function declares_effects(): bool {
		$annotations = (array) $this->get_meta_item( 'annotations' );
		return isset( $this->access['effects'] )
			|| null !== $this->needs_person
			|| isset( $annotations['readonly'] )
			|| isset( $annotations['destructive'] )
			|| isset( $annotations['open_world'] );
	}

	/**
	 * Retrieves what belongs to a question to a person, next to describe().
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input The input.
	 * @return array{ url: string, version?: mixed, question?: array } The address can be empty.
	 */
	public function get_subject( $input ): array {
		$subject = is_callable( $this->access['subject'] ?? null ) ? $this->invoke_callback( $this->access['subject'], $input ) : array();
		return ( is_array( $subject ) ? $subject : array() ) + array( 'url' => '' );
	}

	/**
	 * Says whether a person has to agree before an agent or an app runs the ability with this input.
	 *
	 * That is another question than `destructive`, which only says whether something gets lost. Nothing does when somebody
	 * creates an administrator, or publishes a draft. So an ability that does not say it needs a person, except when it only
	 * reads something from this site.
	 *
	 * This only answers. Whoever runs an ability for an agent asks the person.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Optional. The input. Default `null`.
	 * @return bool Whether a person has to agree.
	 */
	public function needs_person( $input = null ): bool {
		return false !== $this->get_need( $input );
	}

	/**
	 * Says whether a person has to agree each time, no matter what the settings of the site allow.
	 *
	 * That is for what gives somebody else power over the site, or destroys something for good: users, deleting for good,
	 * who can register, and code. It is `needs_person` with the value `'always'`.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Optional. The input. Default `null`.
	 * @return bool Whether a person always has to agree.
	 */
	public function always_needs_person( $input = null ): bool {
		return 'always' === $this->get_need( $input );
	}

	/**
	 * Says whether the question about this input can be a line in a question about several things.
	 *
	 * A person looks less closely at a long list. So what always needs a person stays a question of its own, and so does what
	 * destroys something, when the ability does not say itself when it needs a person.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Optional. The input. Default `null`.
	 */
	public function can_group_question( $input = null ): bool {
		$is_destructive = ! empty( ( (array) $this->get_meta_item( 'annotations' ) )['destructive'] );
		return ! $this->always_needs_person( $input ) && ( null !== $this->needs_person || ! $is_destructive );
	}

	/**
	 * Returns what the mark says about an input.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input The input.
	 * @return bool|string A boolean, or `'always'`.
	 */
	private function get_need( $input ) {
		$annotations = (array) $this->get_meta_item( 'annotations' );
		$needs       = $this->needs_person;
		if ( 'connected' === $needs ) {
			// Connecting this service was the yes, although the words of a search leave the site. That is only for reading.
			return true !== ( $annotations['readonly'] ?? null );
		}
		if ( null === $needs ) {
			$needs = true !== ( $annotations['readonly'] ?? null );
		} elseif ( ! is_bool( $needs ) && 'always' !== $needs ) {
			try {
				$needs = is_callable( $needs ) ? $needs( $input ) : true;
			} catch ( Throwable $error ) {
				// Nobody knows what it would do.
				$needs = 'always';
			}
		}
		if ( 'always' === $needs ) {
			return $needs;
		}
		// With `open_world`, it can send what the agent has read to somebody else, for example in an address.
		return false !== $needs || true === ( $annotations['open_world'] ?? null );
	}

	/**
	 * Says in one sentence what the ability is about to do with this input, for a question to a person.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Optional. The input. Default `null`.
	 * @return string One line of text, such as `Delete “Summer menu” for good?`. Without a function for it, the label and
	 *                all of the input. It is not escaped, and tags in a title are in it, so that a person sees them.
	 */
	public function describe( $input = null ): string {
		return $this->get_question( $input )[0];
	}

	/**
	 * Returns the word for the button with which a person agrees to this input.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Optional. The input. Default `null`.
	 * @return string A verb, such as `Publish`. `Allow` when the ability has none.
	 */
	public function get_button( $input = null ): string {
		$button = $this->get_question( $input )[1];
		return '' === $button ? __( 'Allow' ) : $button;
	}

	/**
	 * Returns what the sentence says in parts, for a list of several things with one question above it.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Optional. The input. Default `null`.
	 * @return array<string, mixed>|null {
	 *     The parts, not escaped, or null when there is only the sentence.
	 *
	 *     @type string[] $question The question before and after the name of the item, such as `Publish ` and `?`.
	 *     @type string   $heading  The question with the name in it, for a question about one thing. WordPress adds it when it
	 *                              is missing. It should say what kind of thing it is.
	 *     @type string   $kind     What several of these items are called, such as `posts`.
	 *     @type string   $type     What one of them is called, such as `Post`. For a list with different ones.
	 *     @type string   $item     Name of the item.
	 *     @type array[]  $changes  What is different: `label`, `from` and `to`, each of them can be empty.
	 *     @type string   $notes    What else a person has to know, as sentences.
	 * }
	 */
	public function get_question_parts( $input = null ): ?array {
		return $this->get_question( $input )[2];
	}

	/**
	 * Returns the sentence and the button of a question about an input.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input The input.
	 * @return array{ 0: string, 1: string, 2: array<string, mixed>|null } The sentence, a verb or an empty string, and the parts.
	 */
	private function get_question( $input ): array {
		try {
			$result = is_callable( $this->describe_callback ) ? (array) ( $this->describe_callback )( $input ) : array();
		} catch ( Throwable $error ) {
			$result = array();
		}
		$text   = is_string( $result[0] ?? null ) ? _wp_clean_question( $result[0] ) : '';
		$button = is_string( $result[1] ?? null ) ? _wp_shorten_for_question( $result[1] ) : '';
		if ( '' === $text ) {
			$details = _wp_describe_ability_input( $input );
			$text    = '' === $details
				? $this->get_label()
				/* translators: 1: Name of an ability, such as "Delete Content". 2: Names and values. */
				: _wp_clean_question( sprintf( __( '%1$s (%2$s)' ), $this->get_label(), $details ) );
		}
		return array( $text, $button, _wp_clean_question_parts( $result[2] ?? null, $text ) );
	}

	/**
	 * Returns what a yes to this input also allows, in the same task.
	 *
	 * Someone who has agreed to a change of a published page would only click yes for the next ten. So whoever asks can
	 * remember the name, and does not ask again for an input with the same one. It never lasts longer than one task.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Optional. The input. Default `null`.
	 * @return string|null A name, such as `change:page:12`. Null when a yes only counts for exactly this input.
	 */
	public function get_approval_scope( $input = null ): ?string {
		try {
			$scope = is_callable( $this->approval_scope_callback ) ? ( $this->approval_scope_callback )( $input ) : null;
		} catch ( Throwable $error ) {
			$scope = null;
		}
		return is_string( $scope ) && '' !== $scope ? $scope : null;
	}

	/**
	 * Retrieves a specific metadata item for the ability.
	 *
	 * @since 6.9.0
	 *
	 * @param string $key           The metadata key to retrieve.
	 * @param mixed  $default_value Optional. The default value to return if the metadata item is not found. Default `null`.
	 * @return mixed The value of the metadata item, or the default value if not found.
	 */
	public function get_meta_item( string $key, $default_value = null ) {
		return array_key_exists( $key, $this->meta ) ? $this->meta[ $key ] : $default_value;
	}

	/**
	 * Normalizes the input for the ability, applying the default value from the input schema when needed.
	 *
	 * When no input is provided and the input schema is defined with a top-level `default` key, this method returns
	 * the value of that key. If the input schema does not define a `default`, and its type is `object` or `array`
	 * without allowing `null`, this method returns an empty array. Otherwise, including when the input schema is empty,
	 * it returns null. If input is provided, it is returned as-is.
	 *
	 * The {@see 'wp_ability_normalize_input'} filter fires after the built-in default-value handling,
	 * allowing plugins to transform the result.
	 *
	 * @since 6.9.0
	 * @since 7.1.0 Added the `wp_ability_normalize_input` filter.
	 * @since 7.3.0 Returns an empty array when no input is provided for an `object` or `array` schema without a default.
	 *
	 * @param mixed $input Optional. The raw input provided for the ability. Default `null`.
	 * @return mixed The normalized input, or a `WP_Error` if a filter returned one.
	 */
	public function normalize_input( $input = null ) {
		if ( null === $input ) {
			$input_schema = $this->get_input_schema();
			if ( array_key_exists( 'default', $input_schema ) ) {
				$input = $input_schema['default'];
			} else {
				/*
				 * Missing input is valid for an object with only optional properties, or for a list that may be empty.
				 * Use an empty array for both, unless the schema allows `null`.
				 */
				$types = (array) ( $input_schema['type'] ?? array() );
				if ( ! in_array( 'null', $types, true ) && ( in_array( 'object', $types, true ) || in_array( 'array', $types, true ) ) ) {
					$input = array();
				}
			}
		}

		/**
		 * Filters the normalized input for an ability.
		 *
		 * Fires after `normalize_input()` has applied any default value declared in the input schema,
		 * giving plugins a chance to adjust the input before it is consumed downstream. Common uses
		 * include defaulting beyond what JSON Schema can express, prompt enrichment, and injecting
		 * caller metadata.
		 *
		 * Returning a `WP_Error` causes callers that propagate it (such as `execute()`) to halt
		 * before validation, permission checks, and the registered execute callback.
		 *
		 * @since 7.1.0
		 *
		 * @param mixed      $input        The normalized input data.
		 * @param string     $ability_name The name of the ability.
		 * @param WP_Ability $ability      The ability instance.
		 */
		return apply_filters( 'wp_ability_normalize_input', $input, $this->name, $this );
	}

	/**
	 * Sanitizes validated input against the input schema.
	 *
	 * Converts values to the types declared in the input schema, and applies schema
	 * format sanitization, such as stripping tags for `text-field` and sanitizing
	 * URLs for `uri`, using `rest_sanitize_value_from_schema()`.
	 *
	 * The input must be validated first. Sanitizing unvalidated input can remove
	 * unknown properties or cast invalid values, hiding validation errors.
	 *
	 * If sanitization produces an error, including in a nested value, an invalid
	 * input error is returned to prevent execution with unsanitized values.
	 *
	 * @since 7.2.0
	 *
	 * @see WP_Ability::prepare_input()
	 *
	 * @param mixed $input Validated ability input.
	 * @return mixed|WP_Error Sanitized input, or `WP_Error` when it cannot be safely sanitized.
	 */
	protected function sanitize_input( $input ) {
		$schema = $this->get_input_schema();
		if ( null === $input || empty( $schema ) ) {
			return $input;
		}

		$sanitized = rest_sanitize_value_from_schema( $input, $schema, 'input' );

		// Values unique before sanitization can collide after casting, even in nested arrays.
		$error = self::get_input_error( $sanitized );
		if ( is_wp_error( $error ) ) {
			return new WP_Error(
				'ability_invalid_input',
				sprintf(
					/* translators: %1$s ability name, %2$s error message. */
					__( 'Ability "%1$s" has invalid input. Reason: %2$s' ),
					$this->name,
					$error->get_error_message()
				)
			);
		}

		return $sanitized;
	}

	/**
	 * Retrieves the first WP_Error in a sanitized value.
	 *
	 * @since 7.2.0
	 *
	 * @param mixed $value The value to inspect.
	 * @return WP_Error|null The first error found, or null if the value contains no errors.
	 */
	private static function get_input_error( $value ): ?WP_Error {
		if ( is_wp_error( $value ) ) {
			return $value;
		}

		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				$error = self::get_input_error( $item );
				if ( is_wp_error( $error ) ) {
					return $error;
				}
			}
		}

		return null;
	}

	/**
	 * Validates input data against the input schema.
	 *
	 * @since 6.9.0
	 * @since 7.1.0 Added the `wp_ability_validate_input` filter.
	 *
	 * @param mixed $input Optional. The input data to validate. Default `null`.
	 * @return true|WP_Error Returns true if valid or the WP_Error object if validation fails.
	 */
	public function validate_input( $input = null ) {
		$input_schema = $this->get_input_schema();
		if ( empty( $input_schema ) ) {
			if ( null === $input ) {
				return true;
			}

			return new WP_Error(
				'ability_missing_input_schema',
				sprintf(
					/* translators: %s ability name. */
					__( 'Ability "%s" does not define an input schema required to validate the provided input.' ),
					$this->name
				)
			);
		}

		$valid_input = rest_validate_value_from_schema( $input, $input_schema, 'input' );
		if ( is_wp_error( $valid_input ) ) {
			$is_valid = new WP_Error(
				'ability_invalid_input',
				sprintf(
					/* translators: %1$s ability name, %2$s error message. */
					__( 'Ability "%1$s" has invalid input. Reason: %2$s' ),
					$this->name,
					$valid_input->get_error_message()
				)
			);
		} else {
			$is_valid = true;
		}

		/**
		 * Filters the input validation result for an ability.
		 *
		 * Allows developers to add custom validation logic on top of the default
		 * JSON Schema validation. If default validation already failed, the filter
		 * receives the WP_Error object and can add additional error information or
		 * override it. If default validation passed, the filter can add additional
		 * validation checks and return a WP_Error if those checks fail.
		 *
		 * During input preparation, this filter runs again with sanitized input if
		 * sanitization changes the value and completes without an error.
		 *
		 * @since 7.1.0
		 * @since 7.2.0 Also runs with sanitized input when sanitization changes the value.
		 *
		 * @param true|WP_Error $is_valid     The validation result from default validation.
		 * @param mixed         $input        The input data being validated.
		 * @param string        $ability_name The name of the ability.
		 */
		$validity = apply_filters( 'wp_ability_validate_input', $is_valid, $input, $this->name );
		if ( false === $validity ) {
			return new WP_Error( 'ability_invalid_input', __( 'Invalid input.' ) );
		}
		if ( is_wp_error( $validity ) && $validity->has_errors() ) {
			return $validity;
		}
		return true;
	}

	/**
	 * Prepares input for the ability.
	 *
	 * Normalizes the input, validates it against the input schema, and then sanitizes
	 * it. `execute()` passes the result to the permission and execute callbacks.
	 * Validation runs before sanitization, so sanitization cannot make invalid input
	 * valid. Changed input is validated again after sanitization, including the
	 * `wp_ability_validate_input` filter, before it reaches the callbacks.
	 *
	 * @since 7.2.0
	 *
	 * @see WP_Ability::normalize_input()
	 * @see WP_Ability::validate_input()
	 * @see WP_Ability::sanitize_input()
	 *
	 * @param mixed $input Optional. The raw input provided for the ability. Default `null`.
	 * @return mixed|WP_Error The prepared input, or `WP_Error` when any step fails.
	 */
	public function prepare_input( $input = null ) {
		$input = $this->normalize_input( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}

		$is_valid = $this->validate_input( $input );
		if ( is_wp_error( $is_valid ) ) {
			return $is_valid;
		}

		$sanitized = $this->sanitize_input( $input );
		if ( is_wp_error( $sanitized ) ) {
			return $sanitized;
		}

		/*
		 * Sanitization can make valid input invalid, for example by trimming a string
		 * below its `minLength` or casting an out-of-range number to a different integer.
		 * Validate changed input again so validation filters also evaluate the value
		 * callbacks will receive.
		 */
		if ( $sanitized !== $input ) {
			$is_valid = $this->validate_input( $sanitized );
			if ( is_wp_error( $is_valid ) ) {
				return $is_valid;
			}
		}

		return $sanitized;
	}

	/**
	 * Checks whether a value is a list of non-empty capability strings.
	 *
	 * @since 7.2.0
	 *
	 * @param mixed $capabilities The value to check.
	 * @return bool Whether the value is a valid list of capabilities.
	 */
	private static function is_valid_capability_list( $capabilities ): bool {
		if ( ! is_array( $capabilities ) || ! array_is_list( $capabilities ) ) {
			return false;
		}

		return array_all(
			$capabilities,
			fn( $capability ) => is_string( $capability ) && '' !== trim( $capability )
		);
	}

	/**
	 * Invokes a callable, ensuring the input is passed through only if the input schema is defined.
	 *
	 * @since 6.9.0
	 * @since 7.1.0 Exceptions thrown by the callback are now caught and returned as a `WP_Error`.
	 * @since 7.3.0 The error does not have the text of the exception anymore.
	 *
	 * @param callable $callback The callable to invoke.
	 * @param mixed    $input    Optional. The input data for the ability. Default `null`.
	 * @return mixed The result of the callable execution, or a `WP_Error` if the callback threw.
	 */
	protected function invoke_callback( callable $callback, $input = null ) {
		$args = array();
		if ( ! empty( $this->get_input_schema() ) ) {
			$args[] = $input;
		}

		try {
			return $callback( ...$args );
		} catch ( Throwable $e ) {
			$this->report_exception( $e );
			if ( $e instanceof WP_Change_Not_Noted_Exception ) {
				return $e->get_error();
			}
			return new WP_Error(
				'ability_callback_exception',
				sprintf(
					/* translators: %s: Ability name. */
					__( 'The ability "%s" failed because of an error in its code. The error log of the site says what happened.' ),
					$this->name
				)
			);
		}
	}

	/**
	 * Tells the people who take care of the site what went wrong.
	 *
	 * The text of an exception can have a password, a path or a query in it, for example when the database fails. The
	 * error of an ability goes to apps, and from there to AI providers. So it must never have this text, also not while
	 * debugging: PHP can not know who reads the error in the end.
	 *
	 * @since 7.3.0
	 *
	 * @param Throwable $e What the callback threw.
	 */
	private function report_exception( Throwable $e ): void {
		error_log( sprintf( 'The ability %s failed: %s', $this->name, $e ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Nobody else gets to know the reason.

		// On the page, for somebody who looks at it in a browser. PHP does not print it into JSON.
		if ( WP_DEBUG && WP_DEBUG_DISPLAY && ! wp_is_json_request() && ! wp_is_serving_rest_request() ) {
			wp_trigger_error( '', esc_html( sprintf( 'The ability %1$s failed: %2$s', $this->name, $e->getMessage() ) ) );
		}
	}

	/**
	 * Checks whether the ability has the necessary permissions.
	 *
	 * This method does not prepare the input. Use `execute()` to run the full ability
	 * lifecycle, which prepares the input before calling this method.
	 *
	 * When calling this method directly, pass the input returned by `prepare_input()`,
	 * and stop if it returns a `WP_Error`. Skipping this step means the permission
	 * callback may receive different input than it does during `execute()`, such as
	 * a missing schema default or a string instead of an integer.
	 *
	 * The checks run in this order:
	 *
	 *  1. When the ability declares `required_capabilities`, each one is checked with
	 *     `current_user_can()`. The check fails right away if one is missing.
	 *  2. When all capabilities pass and the ability has a `permission_callback`, it runs
	 *     with the given input.
	 *
	 * The {@see 'wp_ability_permission_result'} filter fires on the final result, allowing
	 * plugins to override it.
	 *
	 * @since 6.9.0
	 * @since 7.1.0 Added the `wp_ability_permission_result` filter.
	 * @since 7.2.0 Added the `required_capabilities` check.
	 *
	 * @see WP_Ability::prepare_input()
	 * @see WP_Ability::execute()
	 *
	 * @param mixed $input Optional. The input prepared by `prepare_input()` for permission checking.
	 *                     Default `null`.
	 * @return bool|WP_Error Whether the ability has the necessary permission.
	 */
	public function check_permissions( $input = null ) {
		// A permission callback that is set must be callable.
		$is_invalid_callback = null !== $this->permission_callback && ! is_callable( $this->permission_callback );

		// Without a permission callback, the ability must declare required capabilities.
		$is_missing_check = null === $this->permission_callback && empty( $this->required_capabilities );

		if ( $is_invalid_callback || $is_missing_check ) {
			return new WP_Error(
				'ability_invalid_permission_callback',
				/* translators: %s ability name. */
				sprintf( __( 'Ability "%s" must provide a valid permission callback, or omit it and declare required capabilities.' ), $this->name )
			);
		}

		// Both checks must pass. A check that isn't set is skipped.
		$permission = true;
		foreach ( $this->required_capabilities as $capability ) {
			if ( ! current_user_can( $capability ) ) {
				$permission = false;
				break;
			}
		}

		if ( $permission && null !== $this->permission_callback ) {
			$permission = $this->invoke_callback( $this->permission_callback, $input );
		}

		/**
		 * Filters the result of an ability's permission check.
		 *
		 * Fires after the required capabilities check and the `permission_callback`. Plugins can use this
		 * to layer additional authorization rules on top of the ability's own permission logic — for example,
		 * multi-factor authorization gates or temporary permission elevation for trusted contexts.
		 *
		 * The filter receives `false` when a required capability is missing. Otherwise, it receives the
		 * result of `permission_callback`, or `true` when there is none. Filters can return `true` to grant,
		 * `false` to deny, or a `WP_Error` to deny with a specific error code and message. Any other return
		 * value is coerced to `false`.
		 *
		 * @since 7.1.0
		 * @since 7.2.0 Also fires with `false` when a required capability is missing.
		 *
		 * @param bool|WP_Error $permission   The result of the required capabilities check and the
		 *                                    `permission_callback`.
		 * @param string        $ability_name The name of the ability.
		 * @param mixed         $input        The input data for the permission check.
		 * @param WP_Ability    $ability      The ability instance.
		 */
		$result = apply_filters( 'wp_ability_permission_result', $permission, $this->name, $input, $this );
		if ( ! is_bool( $result ) && ! is_wp_error( $result ) ) {
			$result = false;
		}

		// After the filter, so that nothing can give an app more than its limits.
		if ( true === $result ) {
			$limit = _wp_get_ability_limit( $this, $input );
			if ( 'off' === $limit['access'] ) {
				return _wp_get_ability_not_allowed_error( $this, $limit, $input );
			}
		}
		return $result;
	}

	/**
	 * Applies the limits of apps and AIs, right before the ability runs.
	 *
	 * It is private and does not trust check_permissions(), because a class of a plugin can replace that.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input      The prepared input.
	 * @param bool  $is_decided Set to true when a person said yes, or somebody chose that this needs no question.
	 * @return callable|WP_Error|null Null when the ability can run, a callback to run in its place, or an error.
	 */
	private function apply_limits( $input, bool &$is_decided ) {
		// It runs now, so only the groups count that this input is about, also for an ability without an input.
		$limit  = _wp_get_ability_limit( $this, $input, array( 'group' => _wp_get_ability_groups_of_input( $this, $input ) ) );
		$review = $this->access['review_callback'] ?? null;
		$result = null;
		if ( 'ask' === $limit['access'] ) {
			$answer = _wp_ask_before_ability( $this, $input );
			$result = is_wp_error( $answer ) ? $answer : null;

			$is_decided = null === $result;
		} elseif ( 'review' === $limit['access'] && is_callable( $review ) ) {
			$result = $review;
		} elseif ( 'allow' !== $limit['access'] ) {
			$result = _wp_get_ability_not_allowed_error( $this, $limit, $input );
		}

		$callers = wp_get_ability_callers();
		if ( $callers ) {
			if ( 'allow' === $limit['access'] ) {
				// The default asks about this, so it was a choice. One that says nothing about itself can also run without a choice.
				$is_decided = $this->needs_person( $input ) && $this->declares_effects();
			}

			/**
			 * Fires when an app or an AI wants to use an ability, and the user has the rights for it.
			 *
			 * @since 7.3.0
			 *
			 * @param WP_Ability $ability The ability.
			 * @param mixed      $input   The prepared input.
			 * @param array      $limit   The answer. See wp_get_ability_access().
			 * @param array[]    $callers The callers. See wp_run_as_ability_caller().
			 * @param bool       $runs    Whether the ability runs now. False when a person has to agree first.
			 */
			do_action( 'wp_ability_access_decided', $this, $input, $limit, $callers, null === $result );
		}
		return $result;
	}

	/**
	 * Executes the ability callback.
	 *
	 * The {@see 'wp_ability_execute_result'} filter fires before this method returns, allowing
	 * plugins to transform the result produced by the registered `execute_callback`.
	 *
	 * @since 6.9.0
	 * @since 7.1.0 Added the `wp_ability_execute_result` filter.
	 *
	 * @param mixed $input Optional. The input data for the ability. Default `null`.
	 * @return mixed|WP_Error The result of the ability execution, or WP_Error on failure.
	 */
	protected function do_execute( $input = null ) {
		if ( ! is_callable( $this->execute_callback ) ) {
			$result = new WP_Error(
				'ability_invalid_execute_callback',
				/* translators: %s ability name. */
				sprintf( __( 'Ability "%s" does not have a valid execute callback.' ), $this->name )
			);
		} else {
			$result = $this->invoke_callback( $this->execute_callback, $input );
		}

		/**
		 * Filters the result returned by an ability's execute callback.
		 *
		 * Fires after the registered execute callback runs. Plugins can use this to transform the
		 * result — response formatting, stripping internal metadata, content safety filtering,
		 * response enrichment, or recovering from a failure by returning a successful value.
		 *
		 * The filter receives whatever the registered callback produced, including a `WP_Error`
		 * if execution failed. Filters may pass the `WP_Error` through unchanged, override it with
		 * a recovered result, or convert a successful result into a `WP_Error`.
		 *
		 * @since 7.1.0
		 *
		 * @param mixed      $result       The result returned by the registered `execute_callback`,
		 *                                 or a `WP_Error` if execution failed.
		 * @param string     $ability_name The name of the ability.
		 * @param mixed      $input        The prepared input data.
		 * @param WP_Ability $ability      The ability instance.
		 */
		return apply_filters( 'wp_ability_execute_result', $result, $this->name, $input, $this );
	}

	/**
	 * Validates output data against the output schema after execution.
	 *
	 * @since 6.9.0
	 * @since 7.1.0 Added the `wp_ability_validate_output` filter.
	 * @since 7.3.0 Clarifies that execution completed when output validation fails.
	 *
	 * @param mixed $output The output data to validate.
	 * @return true|WP_Error Returns true if valid, or a WP_Error object if validation fails.
	 */
	protected function validate_output( $output ) {
		$annotations = $this->get_meta_item( 'annotations' );
		$message     = is_array( $annotations ) && true === ( $annotations['readonly'] ?? null )
			/* translators: 1: Ability name, 2: Output validation error. */
			? __( 'Ability "%1$s" returned a result that failed validation. Reason: %2$s' )
			/* translators: 1: Ability name, 2: Output validation error. */
			: __( 'Ability "%1$s" ran, but its result failed validation. The requested action may already have taken effect. Check the outcome before retrying. Reason: %2$s' );

		$output_schema = $this->get_output_schema();
		if ( empty( $output_schema ) ) {
			$is_valid = true;
		} else {
			$valid_output = rest_validate_value_from_schema( $output, $output_schema, 'output' );
			if ( is_wp_error( $valid_output ) ) {
				$is_valid = new WP_Error(
					'ability_output_schema_mismatch',
					sprintf(
						$message,
						$this->name,
						$valid_output->get_error_message()
					)
				);
			} else {
				$is_valid = true;
			}
		}

		/**
		 * Filters the output validation result for an ability.
		 *
		 * Allows developers to add custom validation logic on top of the default
		 * JSON Schema validation. If default validation already failed, the filter
		 * receives the WP_Error object and can add additional error information or
		 * override it. If default validation passed, the filter can add additional
		 * validation checks and return a WP_Error if those checks fail.
		 *
		 * Schema errors use the `ability_output_schema_mismatch` code and include execution context.
		 * A filter returning false uses `ability_output_rejected`. For abilities that are not read-only,
		 * both errors include retry guidance. Custom errors returned by the filter are passed through unchanged.
		 *
		 * @since 7.1.0
		 *
		 * @param true|WP_Error $is_valid     The validation result from default validation.
		 * @param mixed         $output       The output data being validated.
		 * @param string        $ability_name The name of the ability.
		 */
		$validity = apply_filters( 'wp_ability_validate_output', $is_valid, $output, $this->name );
		if ( false === $validity ) {
			return new WP_Error(
				'ability_output_rejected',
				sprintf( $message, $this->name, __( 'Not specified.' ) )
			);
		}
		if ( is_wp_error( $validity ) && $validity->has_errors() ) {
			return $validity;
		}
		return true;
	}

	/**
	 * Executes the ability for an agent or an app, after whoever runs it has decided about the question.
	 *
	 * That can be a yes of a person, or a setting that no question is needed. An ability that asks on its own, because
	 * somebody could run it without asking, does not ask again then, see is_decided(). Never use this when nobody has
	 * decided, such as when needs_person() is false: the ability would then not ask either.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Optional. The input. Default `null`.
	 * @return mixed|WP_Error See execute().
	 */
	public function execute_decided( $input = null ) {
		$before        = $this->decided;
		$prepared      = $this->prepare_input( $input );
		$this->decided = is_wp_error( $prepared ) ? '' : self::hash_input( $prepared );
		try {
			return $this->execute( $input );
		} finally {
			$this->decided = $before;
		}
	}

	/**
	 * Says whether it runs with execute_decided() at the moment, with exactly this input.
	 *
	 * Something else can run the same ability meanwhile, such as a plugin on a hook. Nobody has decided about that.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input The input that the callback got.
	 * @return bool Whether it does.
	 */
	public function is_decided( $input ): bool {
		return '' !== $this->decided && self::hash_input( $input ) === $this->decided;
	}

	/**
	 * Returns a text for an input, to compare it.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input The input.
	 * @return string The hash.
	 */
	private static function hash_input( $input ): string {
		return md5( serialize( $input ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Nothing reads it again.
	}

	/**
	 * Executes the ability after preparing the input and checking permissions.
	 * Before returning the return value, it also validates the output.
	 *
	 * @since 6.9.0
	 * @since 7.1.0 Added the `wp_ability_invoked` action.
	 * @since 7.1.0 Added the `wp_pre_execute_ability` filter.
	 * @since 7.2.0 Prepares the input with `prepare_input()`, which also sanitizes it.
	 *
	 * @param mixed $input Optional. The input data for the ability. Default `null`.
	 * @return mixed|WP_Error The result of the ability execution, or WP_Error on failure.
	 */
	public function execute( $input = null ) {
		/**
		 * Fires when an ability is invoked, before any processing takes place.
		 *
		 * This action fires for every call regardless of outcome (validation failure,
		 * permission denial, short-circuit, or successful execution), and before input
		 * normalization so the raw input is captured as-is.
		 *
		 * @since 7.1.0
		 *
		 * @param string     $ability_name The name of the ability.
		 * @param mixed      $input        The raw input data for the ability, before normalization.
		 * @param WP_Ability $ability      The ability instance.
		 */
		do_action( 'wp_ability_invoked', $this->name, $input, $this );

		// An ability that is off does not give a cached result either.
		$limit = _wp_get_ability_limit( $this );
		if ( 'off' === $limit['access'] ) {
			return _wp_get_ability_not_allowed_error( $this, $limit );
		}

		$pre_execute_sentinel = new WP_Filter_Sentinel();

		/**
		 * Filters whether to short-circuit ability execution.
		 *
		 * Returning a value other than the received default bypasses the rest of `execute()` —
		 * input preparation, permission checks, the registered execute callback,
		 * output validation, and the surrounding actions — and the value is returned to the caller
		 * as-is. Useful for cached responses, rate limiting, maintenance mode, and test mocking.
		 *
		 * To continue with normal execution, return `$pre` unchanged. This preserves any value
		 * (including `null`, `false`, or arbitrary objects) as a valid short-circuit result.
		 *
		 * Because validation is bypassed, callers that short-circuit are responsible for the
		 * integrity of any value they consume from `$input`.
		 *
		 * @since 7.1.0
		 *
		 * @param mixed      $pre          The pre-computed result. Return this value unchanged to continue execution.
		 *                                 Default `WP_Filter_Sentinel` instance unique to this invocation.
		 * @param string     $ability_name The name of the ability.
		 * @param mixed      $input        The raw input passed to `execute()`.
		 * @param WP_Ability $ability      The ability instance.
		 */
		$pre = apply_filters( 'wp_pre_execute_ability', $pre_execute_sentinel, $this->name, $input, $this );
		if ( $pre !== $pre_execute_sentinel ) {
			return $pre;
		}

		$input = $this->prepare_input( $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}

		$has_permissions = $this->check_permissions( $input );
		if ( true !== $has_permissions ) {
			if ( is_wp_error( $has_permissions ) && 'ability_not_allowed' === $has_permissions->get_error_code() ) {
				// The user has the rights, and only the app does not.
				return $has_permissions;
			}
			if ( is_wp_error( $has_permissions ) ) {
				// Don't leak the permission check error to someone without the correct perms.
				_doing_it_wrong(
					__METHOD__,
					esc_html( $has_permissions->get_error_message() ),
					'6.9.0'
				);
			}

			return new WP_Error(
				'ability_invalid_permissions',
				/* translators: %s ability name. */
				sprintf( __( 'Ability "%s" does not have necessary permission.' ), $this->name )
			);
		}

		$is_decided = false;
		$instead    = $this->apply_limits( $input, $is_decided );
		if ( null !== $instead ) {
			return is_wp_error( $instead ) ? $instead : $this->invoke_callback( $instead, $input );
		}

		/**
		 * Fires before an ability gets executed, after input preparation and permissions check.
		 *
		 * @since 6.9.0
		 * @since 7.1.0 Added the `$ability` parameter.
		 *
		 * @param string     $ability_name The name of the ability.
		 * @param mixed      $input        The prepared input data for the ability.
		 * @param WP_Ability $ability      The ability instance.
		 */
		do_action( 'wp_before_execute_ability', $this->name, $input, $this );

		$before = $this->decided;
		if ( $is_decided ) {
			$this->decided = self::hash_input( $input );
		}
		try {
			$result = $this->do_execute( $input );
		} finally {
			$this->decided = $before;
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$is_valid = $this->validate_output( $result );
		if ( is_wp_error( $is_valid ) ) {
			return $is_valid;
		}

		/**
		 * Fires immediately after an ability finished executing.
		 *
		 * @since 6.9.0
		 * @since 7.1.0 Added the `$ability` parameter.
		 *
		 * @param string     $ability_name The name of the ability.
		 * @param mixed      $input        The prepared input data for the ability.
		 * @param mixed      $result       The result of the ability execution.
		 * @param WP_Ability $ability      The ability instance.
		 */
		do_action( 'wp_after_execute_ability', $this->name, $input, $result, $this );

		return $result;
	}

	/**
	 * Wakeup magic method.
	 *
	 * @since 6.9.0
	 * @throws LogicException If the ability object is unserialized.
	 *                        This is a security hardening measure to prevent unserialization of the ability.
	 */
	public function __wakeup(): void {
		throw new LogicException( __CLASS__ . ' should never be unserialized.' );
	}

	/**
	 * Sleep magic method.
	 *
	 * @since 6.9.0
	 * @throws LogicException If the ability object is serialized.
	 *                        This is a security hardening measure to prevent serialization of the ability.
	 */
	public function __sleep(): array {
		throw new LogicException( __CLASS__ . ' should never be serialized.' );
	}
}
