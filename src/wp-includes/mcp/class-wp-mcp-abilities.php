<?php
/**
 * MCP: WP_MCP_Abilities class
 *
 * @package WordPress
 * @subpackage MCP
 * @since 7.3.0
 */

/**
 * Makes tools, resources and prompts of the abilities of the site.
 *
 * An ability is there when its `meta.public` is true. `meta.mcp` has what only counts here. It has the same format as in
 * the MCP adapter, the plugin that had this before:
 *
 * - `public`: whether the ability is here, when that is different from everywhere else.
 * - `type`: `tool`, `resource` or `prompt`. A tool by default.
 * - `uri`: the address of a resource. With `{name}` in it, it is for many, and the ability gets the names as input.
 * - `mimeType`: the type of a resource.
 *
 * An ability with the meta `essential` is always in the list, and not only when an agent searches for it. This is for the
 * few that most conversations need, because each one costs space in all of them.
 *
 * @since 7.3.0
 * @access private
 */
class WP_MCP_Abilities {

	/**
	 * How many tools a search returns with everything that is needed to use them.
	 */
	const FOUND_TOOLS = 6;

	/**
	 * How long the text of a result can be, in bytes. A longer one would fill the memory of the agent.
	 */
	const MAX_LENGTH = 100000;

	/**
	 * How the answer starts when a person has to agree in WordPress first.
	 */
	const NOT_YET = 'Nothing has happened yet.';

	/**
	 * Whether the list has all tools.
	 *
	 * @var bool
	 */
	private $lists_all_tools;

	/**
	 * Whether the client can show views.
	 *
	 * @var bool
	 */
	private $has_views = false;

	/**
	 * Whether the client can wait for tasks.
	 *
	 * @var bool
	 */
	private $has_tasks = false;

	/**
	 * The abilities by type and then by name, or null before the first use.
	 *
	 * @var array|null
	 */
	private $abilities;

	/**
	 * Constructor.
	 *
	 * @param bool $lists_all_tools Optional. Whether the list has all tools. Default false.
	 */
	public function __construct( $lists_all_tools = false ) {
		$this->lists_all_tools = $lists_all_tools;
	}

	/**
	 * Says that the client can show views, so that it gets them and the tools for them.
	 */
	public function add_views() {
		$this->has_views = true;
	}

	/**
	 * Says that the client can wait for tasks, so that it gets one for long work.
	 */
	public function add_tasks() {
		$this->has_tasks = true;
	}

	/**
	 * Returns the abilities that only a view can run, for a client that can show views.
	 *
	 * @return WP_Ability[] The abilities, by the name that they have here.
	 */
	private function get_view_abilities() {
		$abilities = array();
		foreach ( $this->has_views ? $this->get_abilities( 'tool' ) : array() as $ability ) {
			foreach ( WP_MCP_Views::get_view( $ability )['abilities'] ?? array() as $name ) {
				$other = wp_get_ability( $name );
				if ( $other && $this->can_use( $other ) ) {
					$abilities[ $this->get_name( $other ) ] = $other;
				}
			}
		}
		return array_diff_key( $abilities, $this->get_abilities( 'tool' ) );
	}

	/**
	 * Returns an ability that is a tool.
	 *
	 * @param string $name The name that it has here.
	 * @return WP_Ability|null The ability.
	 */
	private function get_tool_ability( $name ) {
		return $this->get_abilities( 'tool' )[ $name ] ?? $this->get_view_abilities()[ $name ] ?? null;
	}

	/**
	 * Returns the ability that `run-tool` runs. Agents also write its name with a slash, as it is in WordPress.
	 *
	 * @param array $arguments The arguments of `run-tool`.
	 * @return WP_Ability|null The ability.
	 */
	private function get_ability_to_run( $arguments ) {
		$name = $arguments['name'] ?? null;
		return is_string( $name ) ? $this->get_abilities( 'tool' )[ $name ] ?? $this->get_abilities( 'tool' )[ str_replace( '/', '-', $name ) ] ?? null : null;
	}

	/**
	 * Returns the abilities that the user can use.
	 *
	 * @param string $type 'tool', 'resource' or 'prompt'.
	 * @return WP_Ability[] The abilities, by the name that they have here.
	 */
	private function get_abilities( $type ) {
		if ( null === $this->abilities ) {
			$this->abilities = array(
				'tool'     => array(),
				'resource' => array(),
				'prompt'   => array(),
			);
			foreach ( wp_get_abilities() as $ability ) {
				$mcp       = $ability->get_meta_item( 'mcp', array() );
				$is_public = is_array( $mcp ) && true === ( $mcp['public'] ?? $ability->get_meta_item( 'public' ) );
				$kind      = $mcp['type'] ?? 'tool';
				if ( $is_public && isset( $this->abilities[ $kind ] ) && $this->can_use( $ability ) ) {
					$this->abilities[ $kind ][ $this->get_name( $ability ) ] = $ability;
				}
			}
			foreach ( $this->abilities as &$abilities ) {
				ksort( $abilities );
			}
			unset( $abilities );
		}
		return $this->abilities[ $type ];
	}

	/**
	 * Returns the name that an ability has here. Many clients do not accept a slash.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return string The name.
	 */
	private function get_name( $ability ) {
		/**
		 * Filters the name of a tool or a prompt for AI apps.
		 *
		 * @since 7.3.0
		 *
		 * @param string     $name    The name. Only letters, numbers, `_`, `-` and `.`, and 64 characters at most.
		 * @param WP_Ability $ability The ability.
		 */
		return apply_filters( 'wp_mcp_ability_name', str_replace( '/', '-', $ability->get_name() ), $ability );
	}

	/**
	 * Whether the user can use an ability at all, so that nobody finds tools that never work for them.
	 *
	 * This is only about what is in the lists. Each call checks again if it is allowed.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return bool Whether they can. True when that depends on the input.
	 */
	private function can_use( $ability ) {
		foreach ( $ability->get_required_capabilities() as $capability ) {
			if ( ! current_user_can( $capability ) ) {
				return false;
			}
		}
		$input = $ability->normalize_input();
		if ( false !== $ability->check_permissions( $input ) ) {
			return true;
		}
		if ( true === $ability->validate_input( $input ) ) {
			return false;
		}
		// It says no because there is no input yet. What is about content needs someone who can edit some.
		return 'content' !== $ability->get_category() || $this->can_edit_content();
	}

	/**
	 * Whether the user can edit content of any type.
	 *
	 * @return bool Whether they can.
	 */
	private function can_edit_content() {
		foreach ( get_post_types( array( 'show_in_abilities' => true ), 'objects' ) as $post_type ) {
			if ( current_user_can( $post_type->cap->edit_posts ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the text that a client gives to the agent at the start.
	 *
	 * @return string The text.
	 */
	public function get_instructions() {
		$description = wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
		return sprintf(
			'This is the WordPress site "%1$s"%2$s at %3$s. You act as %4$s, with the rights of that person. If no tool fits, call find-tools before you say that something is not possible.',
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'' === $description ? '' : " ($description)",
			home_url( '/' ),
			wp_get_current_user()->display_name
		);
	}

	/**
	 * Returns the list of tools: the ones that say that an agent always needs them. Everything else is one search away.
	 *
	 * @return array[] The tools.
	 */
	public function get_tools() {
		$tools  = array();
		$others = 0;
		foreach ( $this->get_abilities( 'tool' ) as $name => $ability ) {
			if ( $this->lists_all_tools || $ability->get_meta_item( 'essential' ) || ( $this->has_views && WP_MCP_Views::get_view( $ability ) ) ) {
				$tools[] = $this->get_tool( $name, $ability );
			} else {
				++$others;
			}
		}
		foreach ( $this->get_view_abilities() as $name => $ability ) {
			$tools[] = $this->get_tool( $name, $ability ) + array( '_meta' => array( 'ui' => array( 'visibility' => array( 'app' ) ) ) );
		}
		return $others ? array_merge( $this->get_finder_tools(), $tools ) : $tools;
	}

	/**
	 * Returns the tools that find and run the ones that are not in the list.
	 *
	 * There are two that run others, so that people can always allow reading, and still decide about each change.
	 *
	 * @return array[] The tools.
	 */
	private function get_finder_tools() {
		$run_schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'name'      => array(
					'type'        => 'string',
					'description' => 'The name of the tool, from find-tools.',
				),
				'arguments' => array(
					'type'        => 'object',
					'description' => 'What the inputSchema of that tool asks for.',
				),
			),
			'required'             => array( 'name' ),
			'additionalProperties' => false,
		);
		return array(
			array(
				'name'        => 'find-tools',
				'title'       => __( 'Find tools' ),
				'description' => 'Finds more tools of this site, with their input. There are tools for: ' . $this->get_groups() . '. Run what you find with run-read-only-tool or run-tool.',
				'inputSchema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'search' => array(
							'type'        => 'string',
							'description' => 'What you want to do, in a few English words, such as "add category". Leave it out to list the names of all tools.',
						),
						'names'  => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Names of tools that you know already, to get their input.',
						),
					),
					'additionalProperties' => false,
				),
				'annotations' => array( 'readOnlyHint' => true ),
			),
			array(
				'name'        => 'run-read-only-tool',
				'title'       => __( 'Read with another tool' ),
				'description' => 'Runs a tool from find-tools that is marked readOnly. It never changes anything.',
				'inputSchema' => $run_schema,
				'annotations' => array( 'readOnlyHint' => true ),
			),
			array(
				'name'        => 'run-tool',
				'title'       => __( 'Change something with another tool' ),
				'description' => 'Runs a tool from find-tools that changes something. The person has to agree to what deletes or replaces.',
				'inputSchema' => $run_schema,
				'annotations' => array(
					'readOnlyHint'    => false,
					'destructiveHint' => true,
				),
			),
		);
	}

	/**
	 * Returns what the tools are about, because an agent does not search for what it does not expect.
	 *
	 * @return string The labels of the groups, with the tools in short.
	 */
	private function get_groups() {
		$groups = array();
		foreach ( $this->get_abilities( 'tool' ) as $ability ) {
			$groups[ $ability->get_category() ][] = preg_replace( '~^[^/]+/~', '', $ability->get_name() );
		}
		$texts = array();
		foreach ( $groups as $slug => $names ) {
			$subjects = array();
			foreach ( $names as $name ) {
				// The names are like `term-create` and `get-site-info`. What they are about is enough here.
				$subject              = trim( preg_replace( '/\b(get|list|query|find|search|create|add|update|edit|delete|remove|validate|undo|run|set)\b/', '', $name ), '-' );
				$subject              = str_replace( '-', ' ', preg_replace( '/-+/', '-', $subject ) );
				$subjects[ $subject ] = preg_replace( '/s$/', '', $subject );
			}
			$category = wp_get_ability_category( $slug );
			$texts[]  = ( $category ? $category->get_label() : $slug ) . ' (' . implode( ', ', array_slice( array_unique( array_filter( $subjects ) ), 0, 12 ) ) . ')';
		}
		return implode( '; ', $texts );
	}

	/**
	 * Describes a tool.
	 *
	 * @param string     $name    The name.
	 * @param WP_Ability $ability The ability.
	 * @return array The tool.
	 */
	private function get_tool( $name, $ability ) {
		$tool = array(
			'name'        => $name,
			'title'       => $ability->get_label(),
			'description' => $ability->get_description(),
			'inputSchema' => $this->get_input_schema( $ability ),
		);

		$hints = array(
			'readonly'    => 'readOnlyHint',
			'destructive' => 'destructiveHint',
			'idempotent'  => 'idempotentHint',
			'open_world'  => 'openWorldHint',
		);
		foreach ( $ability->get_meta_item( 'annotations', array() ) as $key => $value ) {
			if ( isset( $hints[ $key ] ) && is_bool( $value ) ) {
				$tool['annotations'][ $hints[ $key ] ] = $value;
			}
		}
		if ( $this->has_views && WP_MCP_Views::get_view( $ability ) ) {
			$tool['_meta']['ui']['resourceUri'] = WP_MCP_Views::get_uri( $ability );
		}
		return $tool;
	}

	/**
	 * Returns the schema for the input of a tool, which is always an object.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return array The schema.
	 */
	private function get_input_schema( $ability ) {
		$schema = $ability->get_input_schema();
		if ( ! $schema ) {
			return array(
				'type'                 => 'object',
				'additionalProperties' => false,
			);
		}
		$keywords = array_fill_keys( array_merge( wp_get_json_schema_allowed_keywords( 'draft-04' ), array( '$schema', '$id', '$defs', '$anchor', 'const', 'if', 'then', 'else' ) ), true );
		$schema   = _wp_prepare_json_schema_for_client_with_allowed_keywords( $schema, $keywords );
		if ( $this->has_wrapped_input( $ability ) ) {
			return array(
				'type'                 => 'object',
				'properties'           => array( 'input' => $schema ),
				'required'             => array( 'input' ),
				'additionalProperties' => false,
			);
		}
		// It is not always the only type.
		$schema['type'] = 'object';
		if ( isset( $schema['properties'] ) && array() === $schema['properties'] ) {
			$schema['properties'] = new stdClass();
		}
		// Without input, the ability uses it anyway.
		unset( $schema['default'] );
		return $schema;
	}

	/**
	 * Whether the input of an ability is not an object. It is then in the property `input`.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return bool Whether it is not.
	 */
	private function has_wrapped_input( $ability ) {
		$schema = $ability->get_input_schema();
		return $schema && ! in_array( 'object', (array) ( $schema['type'] ?? 'object' ), true );
	}

	/**
	 * Whether there is a tool with this name, in the list or not.
	 *
	 * @param string $name The name.
	 * @return bool Whether there is.
	 */
	public function has_tool( $name ) {
		return in_array( $name, array( 'find-tools', 'run-read-only-tool', 'run-tool' ), true ) || null !== $this->get_tool_ability( $name );
	}

	/**
	 * Whether a request never changes anything. This is about the ability that runs in the end, whatever it has around it.
	 *
	 * @param string $method The method of the protocol.
	 * @param array  $params Its parameters.
	 * @return bool Whether it only reads. Also when there is nothing to run.
	 */
	public function is_read_only( $method, $params ) {
		$name    = $params['name'] ?? null;
		$ability = null;
		if ( 'resources/read' === $method && is_string( $params['uri'] ?? null ) ) {
			$ability = $this->find_resource( $params['uri'] )[0] ?? null;
		} elseif ( 'prompts/get' === $method && is_string( $name ) ) {
			$ability = $this->get_abilities( 'prompt' )[ $name ] ?? null;
		} elseif ( 'tools/call' === $method && is_string( $name ) ) {
			$ability = 'run-tool' === $name ? $this->get_ability_to_run( (array) ( $params['arguments'] ?? array() ) ) : $this->get_tool_ability( $name );
		}
		return ! $ability || $this->is_read_only_ability( $ability );
	}

	/**
	 * Whether an ability says that it never changes anything.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return bool Whether it only reads.
	 */
	private function is_read_only_ability( $ability ) {
		return true === $ability->get_meta_item( 'annotations', array() )['readonly'];
	}

	/**
	 * Runs a tool.
	 *
	 * @param string $name      The name.
	 * @param array  $arguments The arguments.
	 * @return array|WP_Error The result of the protocol, or an error.
	 */
	public function call_tool( $name, $arguments ) {
		switch ( $name ) {
			case 'find-tools':
				return $this->get_text_result( $this->find_tools( $arguments ) );
			case 'run-read-only-tool':
			case 'run-tool':
				return $this->run_tool( $name, $arguments );
		}
		return $this->run_ability( $name, $this->get_tool_ability( $name ), $arguments );
	}

	/**
	 * Runs a tool that is not in the list.
	 *
	 * @param string $runner    The name of the tool that runs it.
	 * @param array  $arguments The arguments: the `name` and the `arguments` of the other one.
	 * @return array|WP_Error The result of the protocol, or an error.
	 */
	private function run_tool( $runner, $arguments ) {
		$name    = $arguments['name'] ?? '';
		$input   = $arguments['arguments'] ?? array();
		$ability = $this->get_ability_to_run( $arguments );
		if ( ! $ability ) {
			return new WP_Error( 'mcp_not_found', sprintf( 'There is no tool "%s". Use find-tools to find the right name.', is_string( $name ) ? $name : '' ) );
		}
		if ( ! is_array( $input ) || array_diff_key( $arguments, array_flip( array( 'name', 'arguments' ) ) ) ) {
			return new WP_Error( 'ability_invalid_input', "Nothing ran. $runner takes only name, and arguments as an object with the input of that tool." );
		}
		$name         = $this->get_name( $ability );
		$is_read_only = $this->is_read_only_ability( $ability );
		if ( ! $is_read_only && 'run-read-only-tool' === $runner ) {
			return new WP_Error( 'mcp_not_read_only', "Nothing ran: $name can change something. Use run-tool for it." );
		}
		$result = $this->run_ability( $name, $ability, $input );
		if ( is_array( $result ) && isset( $result['content'] ) && 'run-tool' === $runner && ! str_starts_with( $result['content'][0]['text'] ?? '', self::NOT_YET ) ) {
			array_unshift(
				$result['content'],
				array(
					'type' => 'text',
					'text' => "Ran $name.",
				)
			);
		}
		return $result;
	}

	/**
	 * Runs an ability as a tool.
	 *
	 * @param string     $name      The name of the tool.
	 * @param WP_Ability $ability   The ability.
	 * @param array      $arguments The arguments.
	 * @return array|WP_Error The result of the protocol, or an error.
	 */
	private function run_ability( $name, $ability, $arguments ) {
		$value = $this->execute( $ability, $this->get_input( $ability, $arguments ) );
		if ( is_wp_error( $value ) ) {
			return 'ability_invalid_input' === $value->get_error_code() ? $this->add_input_hint( $value, $ability ) : $value;
		}
		if ( $value instanceof WP_Run ) {
			WP_MCP_Tasks::start( $value );
			if ( $this->has_tasks && ! $value->is_over() && 'core/run-get' !== $ability->get_name() ) {
				return array( 'resultType' => 'task' ) + WP_MCP_Tasks::describe( $value );
			}
			return $this->get_run_result( $value );
		}

		/**
		 * Filters the result of a tool before it goes to the AI app.
		 *
		 * This is for what a text can not say, such as an image: return the result in the format of the protocol, with
		 * `content`. By default, the value of the ability is a text in JSON.
		 *
		 * @since 7.3.0
		 *
		 * @param array|null $result  The result, or null for the default.
		 * @param mixed      $value   What the ability returned.
		 * @param WP_Ability $ability The ability.
		 */
		$result = apply_filters( 'wp_mcp_tool_result', null, $value, $ability );
		if ( is_array( $result ) ) {
			return $result;
		}

		if ( isset( $this->get_view_abilities()[ $name ] ) ) {
			// Only the view reads this, so it can be long.
			return $this->get_text_result( '' ) + array( 'structuredContent' => $value );
		}

		$text = is_string( $value ) ? $value : $this->encode( $value );
		if ( strlen( $text ) > self::MAX_LENGTH ) {
			if ( $this->is_read_only_ability( $ability ) ) {
				return new WP_Error( 'mcp_too_long', sprintf( 'The result has %d characters, which is too much to read. Ask for less: use a filter, fewer fields, or a lower limit.', strlen( $text ) ) );
			}
			$text = 'It worked. The result is too long, so this is only its start: ' . wp_html_excerpt( $text, 2000 );
		}
		$result = $this->get_text_result( $text );
		if ( $this->has_views && WP_MCP_Views::get_view( $ability ) && is_array( $value ) ) {
			$result['structuredContent'] = $value;
		}
		return $result;
	}

	/**
	 * Returns the result of long work, or a text that says how far it is.
	 *
	 * @param WP_Run $run The run.
	 * @return array|WP_Error The result of the protocol, or an error.
	 */
	public function get_run_result( $run ) {
		if ( 'canceled' === $run->state ) {
			return $this->get_text_result( 'This was stopped before it was over. What it had done until then stays.' );
		}
		if ( $run->is_over() ) {
			$value = $run->result;
			return $this->get_text_result( is_wp_error( $value ) || is_string( $value ) ? $value : $this->encode( $value ) );
		}
		if ( WP_Ability_Approval::TYPE === $run->type && 'waiting' === $run->state ) {
			return $this->get_text_result( sprintf( self::NOT_YET . ' %1$s Give them this link, and do not call this again. When they say that they have answered, call core-run-get with {"id":"%2$s"} for the result. If that is not in your list, use run-read-only-tool.', WP_MCP_Tasks::get_text_for_person( $run ), $run->id ) );
		}
		$progress = $run->get_progress();
		return $this->get_text_result(
			sprintf(
				'This is not over yet%1$s. It goes on by itself, so do not start it again. %2$s Call core-run-get with {"id":"%3$s"} for the result. If that is not in your list, use run-read-only-tool.',
				$progress ? ' (' . WP_MCP_Tasks::get_progress_text( $progress ) . ')' : '',
				'waiting' === $run->state ? ( WP_Abilities_Content_Many::get_questions_for_app( $run ) ? 'It has a question for the person.' : WP_MCP_Tasks::get_text_for_person( $run ) ) : 'You can do something else in the meantime.',
				$run->id
			)
		);
	}

	/**
	 * Runs an ability, after a person has agreed where that is necessary.
	 *
	 * Everything that runs one for an app goes through this, whether it is a tool, a resource or a prompt. A client that always
	 * allows a tool makes no difference.
	 *
	 * @param WP_Ability $ability The ability.
	 * @param mixed      $input   The input.
	 * @return mixed The result, or an error.
	 */
	private function execute( $ability, $input ) {
		// As the ability is going to see it.
		$seen = $ability->prepare_input( $input );
		// What does not work anyway needs no answer. The ability says why.
		if ( is_wp_error( $seen ) ) {
			return $ability->execute( $input );
		}
		// When this site only allows proposals, there is nothing to agree to yet. The ability makes one, or refuses.
		$is_allowed = in_array( _wp_get_ability_limit( $ability, $seen )['access'], array( 'allow', 'ask' ), true );
		if ( $is_allowed && $ability->always_needs_person( $seen ) && true === $ability->check_permissions( $seen ) ) {
			// The app sends the answers to all other questions itself. Here it does not get the question.
			return WP_Ability_Approval::start( $ability, $seen );
		}
		if ( 'core/content-approve' === $ability->get_name() ) {
			// The click in the view is the yes. The ability checks if it is from there.
			return WP_Ability_Approval::execute( $ability, $seen );
		}
		// The ability asks by itself for an app. Somebody who uses this server with a browser is none there.
		if ( ! wp_get_ability_callers() && $ability->needs_person( $seen ) && true === $ability->check_permissions( $seen ) ) {
			$is_content = in_array( $ability->get_name(), array( 'core/content-create', 'core/content-update' ), true );
			$post       = $is_content && ! empty( $seen['where']['id'] ) ? get_post( (int) $seen['where']['id'] ) : null;
			$answer     = wp_ask_person(
				array(
					// The answer is only for this input, and for the version of the post that there was when the question came.
					'key'     => 'run-' . $ability->get_name() . '-' . md5( wp_json_encode( array( $seen, $post ? array( $post->post_modified_gmt, $post->post_title, $post->post_content ) : null ) ) ),
					'message' => $ability->describe( $seen ),
					'url'     => $post ? get_edit_post_link( $post, 'raw' ) : '',
					'hint'    => 'core/content-create' === $ability->get_name() ? 'Create it as a draft instead. The person can then publish it in the editor.' : '',
				)
			);
			// With a yes, an ability that asks on its own does not ask again.
			return is_wp_error( $answer ) ? $answer : $ability->execute_decided( $seen );
		}
		return $ability->execute( $seen );
	}

	/**
	 * Works on a run, and says that it is not over, for a resource or a prompt. These can not give a result later.
	 *
	 * @param WP_Run $run The run.
	 * @return WP_Error The error.
	 */
	private function get_waiting_error( $run ) {
		WP_MCP_Tasks::start( $run );
		return new WP_Error( 'mcp_not_over', 'waiting' === $run->state ? WP_MCP_Tasks::get_text_for_person( $run ) : 'This takes longer than a request, and goes on by itself.' );
	}

	/**
	 * Returns the input for an ability.
	 *
	 * @param WP_Ability $ability   The ability.
	 * @param array      $arguments The arguments of the call.
	 * @return mixed The input, or null for none.
	 */
	private function get_input( $ability, $arguments ) {
		if ( $this->has_wrapped_input( $ability ) ) {
			return $arguments['input'] ?? null;
		}
		return array() === $arguments ? null : $arguments;
	}

	/**
	 * Returns a result that is only a text.
	 *
	 * @param string|WP_Error $text The text, or an error, which stays the same.
	 * @return array|WP_Error The result.
	 */
	public function get_text_result( $text ) {
		return is_wp_error( $text ) ? $text : array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => $text,
				),
			),
		);
	}

	/**
	 * Returns a value as JSON that is short and easy to read.
	 *
	 * @param mixed $value The value.
	 * @return string The text.
	 */
	private function encode( $value ) {
		return (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Adds to an error what the input can be, because the agent may not have seen that, or not anymore.
	 *
	 * @param WP_Error   $error   The error.
	 * @param WP_Ability $ability The ability.
	 * @return WP_Error The error with a hint.
	 */
	private function add_input_hint( $error, $ability ) {
		$schema = $this->get_input_schema( $ability );
		$fields = array();
		foreach ( (array) ( $schema['properties'] ?? array() ) as $key => $property ) {
			$type     = implode( ' or ', (array) ( $property['type'] ?? 'any' ) );
			$fields[] = $key . ' (' . $type . ( in_array( $key, $schema['required'] ?? array(), true ) ? ', required' : '' ) . ')';
		}
		return new WP_Error(
			$error->get_error_code(),
			implode( "\n", $error->get_error_messages() ) . ( $fields ? ' The input can have: ' . implode( ', ', $fields ) . '.' : ' It takes no input.' ) . ' Correct it and call again.',
			$error->get_error_data()
		);
	}

	/**
	 * Returns an error as a text that says what to do next. Most clients only give the text to the agent.
	 *
	 * @param WP_Error $error The error.
	 * @return string The text.
	 */
	public function get_error_text( $error ) {
		$code = $error->get_error_code();
		$data = $error->get_error_data();
		$text = implode( "\n", $error->get_error_messages() );

		if ( 'person_needed' === $code ) {
			// This is plain text. A title such as "Menu <a href=" would take away the end of the question, and the link.
			return $text;
		}
		$text = wp_strip_all_tags( $text );
		if ( 'ability_not_allowed' === $code ) {
			// It says who decided that, and where to change it.
			return "$text The same call will not work again.";
		}
		if ( 'ability_invalid_permissions' === $code || in_array( $data['status'] ?? 0, array( 401, 403 ), true ) && 'person_declined' !== $code ) {
			return sprintf( '%1$s %2$s does not have the rights for this. The same call will not work again. Tell the person, or do something else.', $text, wp_get_current_user()->display_name );
		}
		if ( is_array( $data ) ) {
			unset( $data['status'] );
			$details = $data ? $this->encode( $data ) : '';
			if ( $details && strlen( $details ) < 20000 ) {
				$text .= ' ' . $details;
			}
		}
		return $text;
	}

	/**
	 * Searches for tools.
	 *
	 * @param array $arguments `search`, or `names`, or none of them.
	 * @return string The tools that fit, as text.
	 */
	private function find_tools( $arguments ) {
		$abilities = $this->get_abilities( 'tool' );
		$names     = array_filter( (array) ( $arguments['names'] ?? array() ), 'is_string' );
		$search    = is_string( $arguments['search'] ?? null ) ? $arguments['search'] : '';

		if ( ! $names && '' === trim( $search ) ) {
			$groups = array();
			foreach ( $abilities as $name => $ability ) {
				$groups[ $ability->get_category() ][ $name ] = $ability->get_label();
			}
			return $this->encode( $groups );
		}

		$found = array();
		foreach ( $names as $name ) {
			$name = str_replace( '/', '-', $name );
			if ( isset( $abilities[ $name ] ) ) {
				$found[] = $name;
			}
		}
		if ( ! $names ) {
			$found = $this->search( $search );
		}
		if ( ! $found ) {
			if ( ! $names ) {
				/**
				 * Fires when an agent searched for a tool, and there is none.
				 *
				 * @since 7.3.0
				 *
				 * @param string $search What the agent wanted to do, in a few words.
				 */
				do_action( 'wp_mcp_no_tool_found', $search );
			}
			return 'No tool fits. Call find-tools without a search to see the names of all tools. If none of them helps, this site can not do it: say so to the person.';
		}

		$tools = array();
		foreach ( array_slice( $found, 0, $names ? 20 : self::FOUND_TOOLS ) as $name ) {
			$tool             = $this->get_tool( $name, $abilities[ $name ] );
			$tool['readOnly'] = $this->is_read_only_ability( $abilities[ $name ] );
			unset( $tool['title'], $tool['annotations'] );
			$tools[] = $tool;
		}
		$more = array_slice( $found, count( $tools ) );
		return $this->encode( array( 'tools' => $tools ) + ( $more ? array( 'alsoFound' => $more ) : array() ) );
	}

	/**
	 * Returns the tools that fit to a search, the best ones first.
	 *
	 * @param string $search The words.
	 * @return string[] The names.
	 */
	private function search( $search ) {
		$words = $this->get_words( $search );
		// Each word counts more when only a few tools have it: "category" says more than "add".
		$fields = array();
		$counts = array_fill_keys( $words, 0 );
		foreach ( $this->get_abilities( 'tool' ) as $name => $ability ) {
			$properties      = array_keys( $ability->get_input_schema()['properties'] ?? array() );
			$fields[ $name ] = array(
				array( 4, $this->get_words( $ability->get_name() . ' ' . $ability->get_label() ) ),
				array( 2, $this->get_words( implode( ' ', (array) $ability->get_meta_item( 'keywords', array() ) ) ) ),
				array( 1, $this->get_words( $ability->get_description() . ' ' . implode( ' ', $properties ) . ' ' . $ability->get_category() ) ),
			);
			foreach ( $words as $word ) {
				$counts[ $word ] += array_filter( $fields[ $name ], static fn( $field ) => in_array( $word, $field[1], true ) ) ? 1 : 0;
			}
		}
		$scores = array();
		foreach ( $fields as $name => $parts ) {
			$score = 0;
			foreach ( $words as $word ) {
				foreach ( $parts as list( $weight, $has ) ) {
					if ( in_array( $word, $has, true ) ) {
						$score += $weight * log( 1 + count( $fields ) / $counts[ $word ] );
						break;
					}
				}
			}
			if ( $score ) {
				$scores[ $name ] = $score;
			}
		}
		arsort( $scores );
		// What only has a common word in its description does not help.
		return array_keys( array_filter( $scores, static fn( $score ) => $score >= max( $scores ) / 4 ) );
	}

	/**
	 * Splits a text into words that can be compared: without endings, and with one word for things that mean the same.
	 *
	 * @param string $text The text.
	 * @return string[] The words.
	 */
	private function get_words( $text ) {
		static $same = array(
			'add'        => 'create',
			'new'        => 'create',
			'write'      => 'create',
			'make'       => 'create',
			'change'     => 'update',
			'edit'       => 'update',
			'modify'     => 'update',
			'set'        => 'update',
			'rename'     => 'update',
			'remove'     => 'delete',
			'trash'      => 'delete',
			'find'       => 'query',
			'search'     => 'query',
			'list'       => 'query',
			'get'        => 'query',
			'read'       => 'query',
			'show'       => 'query',
			'post'       => 'content',
			'page'       => 'content',
			'article'    => 'content',
			'category'   => 'term',
			'tag'        => 'term',
			'taxonomy'   => 'term',
			'image'      => 'media',
			'photo'      => 'media',
			'picture'    => 'media',
			'file'       => 'media',
			'video'      => 'media',
			'attachment' => 'media',
			'option'     => 'setting',
			'title'      => 'title',
			'author'     => 'user',
			'person'     => 'user',
			'account'    => 'user',
			'member'     => 'user',
			'color'      => 'token',
			'font'       => 'token',
			'spacing'    => 'token',
			'where'      => 'use',
			'revert'     => 'undo',
		);
		preg_match_all( '/[a-z]{2,}/', strtolower( remove_accents( $text ) ), $matches );
		$words = array();
		foreach ( $matches[0] as $word ) {
			$word = preg_replace( array( '/ies$/', '/(?<=[a-z]{3})(?<!s)s$/' ), array( 'y', '' ), $word );
			if ( ! in_array( $word, array( 'the', 'of', 'to', 'in', 'for', 'and', 'or', 'an', 'my', 'this', 'that', 'with', 'on', 'is', 'it', 'all', 'by', 'from', 'core' ), true ) ) {
				$words[] = $same[ $word ] ?? $word;
			}
		}
		return array_unique( $words );
	}

	/**
	 * Returns the list of resources.
	 *
	 * @return array[] The resources.
	 */
	public function get_resources() {
		$views = $this->has_views ? array_filter( $this->get_abilities( 'tool' ), array( 'WP_MCP_Views', 'get_view' ) ) : array();
		return array_merge( $this->get_resource_list( false ), array_map( array( 'WP_MCP_Views', 'get_resource' ), array_values( $views ) ) );
	}

	/**
	 * Returns the list of addresses with names in them, each for many resources.
	 *
	 * @return array[] The templates.
	 */
	public function get_resource_templates() {
		return $this->get_resource_list( true );
	}

	/**
	 * Returns the abilities that are resources.
	 *
	 * @param bool $is_template Whether to return the ones for many addresses.
	 * @return array[] The resources.
	 */
	private function get_resource_list( $is_template ) {
		$resources = array();
		$key       = $is_template ? 'uriTemplate' : 'uri';
		foreach ( $this->get_abilities( 'resource' ) as $name => $ability ) {
			$uri = $this->get_uri( $ability );
			if ( null !== $uri && ( false !== strpos( $uri, '{' ) ) === $is_template ) {
				$resources[] = array(
					$key          => $uri,
					'name'        => $name,
					'title'       => $ability->get_label(),
					'description' => $ability->get_description(),
					'mimeType'    => $this->get_mime_type( $ability ),
				);
			}
		}
		return $resources;
	}

	/**
	 * Returns the address of an ability that is a resource.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return string|null The address.
	 */
	private function get_uri( $ability ) {
		$uri = $ability->get_meta_item( 'mcp', array() )['uri'] ?? $ability->get_meta_item( 'uri' );
		return is_string( $uri ) ? $uri : null;
	}

	/**
	 * Returns the type of what a resource has.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return string The type.
	 */
	private function get_mime_type( $ability ) {
		$mcp = $ability->get_meta_item( 'mcp', array() );
		return $mcp['mimeType'] ?? $ability->get_meta_item( 'mimeType', 'application/json' );
	}

	/**
	 * Reads a resource.
	 *
	 * @param string $uri The address.
	 * @return array|WP_Error The result of the protocol, or an error.
	 */
	public function read_resource( $uri ) {
		foreach ( 0 === strpos( $uri, 'ui://' ) ? $this->get_abilities( 'tool' ) : array() as $ability ) {
			if ( WP_MCP_Views::get_view( $ability ) && strtok( $uri, '@' ) === 'ui://' . $ability->get_name() ) {
				return array( 'contents' => array( WP_MCP_Views::get_content( $ability, $uri ) ) );
			}
		}
		list( $ability, $values ) = $this->find_resource( $uri );
		if ( ! $ability ) {
			return new WP_Error( 'mcp_not_found', 'Resource not found.' );
		}
		$value = $this->execute( $ability, $values ? $values : null );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		if ( $value instanceof WP_Run ) {
			return $this->get_waiting_error( $value );
		}
		$contents = is_array( $value ) && is_array( $value[0] ?? null ) && ( isset( $value[0]['text'] ) || isset( $value[0]['blob'] ) ) ? $value : array( array( 'text' => is_string( $value ) ? $value : $this->encode( $value ) ) );
		foreach ( $contents as &$content ) {
			$content += array(
				'uri'      => $uri,
				'mimeType' => $this->get_mime_type( $ability ),
			);
		}
		return array( 'contents' => $contents );
	}

	/**
	 * Finds the ability that has a resource.
	 *
	 * @param string $uri The address.
	 * @return array The ability or null, and its input: what the address has in place of the names in braces.
	 */
	private function find_resource( $uri ) {
		foreach ( $this->get_abilities( 'resource' ) as $ability ) {
			$pattern = preg_replace( '/\\\\\{([a-z_]\w*)\\\\\}/i', '(?P<$1>[^/]+)', preg_quote( (string) $this->get_uri( $ability ), '~' ) );
			if ( preg_match( "~^$pattern$~D", $uri, $matches ) ) {
				return array( $ability, array_map( 'rawurldecode', array_filter( $matches, 'is_string', ARRAY_FILTER_USE_KEY ) ) );
			}
		}
		return array( null, array() );
	}

	/**
	 * Returns the list of prompts.
	 *
	 * @return array[] The prompts.
	 */
	public function get_prompts() {
		$prompts = array();
		foreach ( $this->get_abilities( 'prompt' ) as $name => $ability ) {
			$prompts[] = array(
				'name'        => $name,
				'title'       => $ability->get_label(),
				'description' => $ability->get_description(),
				'arguments'   => $this->get_prompt_arguments( $ability ),
			);
		}
		return $prompts;
	}

	/**
	 * Returns what a prompt needs. All values are texts.
	 *
	 * @param WP_Ability $ability The ability.
	 * @return array[] The arguments.
	 */
	private function get_prompt_arguments( $ability ) {
		$arguments = $ability->get_meta_item( 'arguments' );
		if ( is_array( $arguments ) ) {
			return $arguments;
		}
		$arguments = array();
		$schema    = $ability->get_input_schema();
		foreach ( $schema['properties'] ?? array() as $name => $property ) {
			$arguments[] = array_filter(
				array(
					'name'        => $name,
					'title'       => $property['title'] ?? null,
					'description' => $property['description'] ?? null,
					'required'    => in_array( $name, (array) ( $schema['required'] ?? array() ), true ),
				),
				static fn( $value ) => null !== $value
			);
		}
		return $arguments;
	}

	/**
	 * Returns a prompt with its arguments filled in.
	 *
	 * @param string $name      The name.
	 * @param array  $arguments The arguments.
	 * @return array|WP_Error The result of the protocol, or an error.
	 */
	public function get_prompt( $name, $arguments ) {
		$ability = $this->get_abilities( 'prompt' )[ $name ] ?? null;
		if ( ! $ability ) {
			return new WP_Error( 'mcp_not_found', "Unknown prompt: $name" );
		}
		$value = $this->execute( $ability, $this->get_input( $ability, $arguments ) );
		if ( is_wp_error( $value ) || is_array( $value ) && isset( $value['messages'] ) ) {
			return $value;
		}
		if ( $value instanceof WP_Run ) {
			return $this->get_waiting_error( $value );
		}
		return array(
			'description' => $ability->get_description(),
			'messages'    => array(
				array(
					'role'    => 'user',
					'content' => array(
						'type' => 'text',
						'text' => is_string( $value ) ? $value : $this->encode( $value ),
					),
				),
			),
		);
	}

	/**
	 * Returns the choices for an argument of a prompt, or for a name in the address of a resource.
	 *
	 * @param array $ref      What it belongs to: `type`, and `name` or `uri`.
	 * @param array $argument The `name`, and the `value` that somebody has typed so far.
	 * @return string[] The choices in its schema that start with that.
	 */
	public function get_completions( $ref, $argument ) {
		$ability = null;
		if ( 'ref/prompt' === ( $ref['type'] ?? '' ) ) {
			$ability = $this->get_abilities( 'prompt' )[ $ref['name'] ?? '' ] ?? null;
		} else {
			foreach ( $this->get_abilities( 'resource' ) as $resource ) {
				$ability = $this->get_uri( $resource ) === ( $ref['uri'] ?? '' ) ? $resource : $ability;
			}
		}
		$choices = $ability ? $ability->get_input_schema()['properties'][ $argument['name'] ?? '' ]['enum'] ?? array() : array();
		$start   = (string) ( $argument['value'] ?? '' );
		return array_slice( array_values( array_filter( array_map( 'strval', $choices ), static fn( $choice ) => '' === $start || 0 === stripos( $choice, $start ) ) ), 0, 100 );
	}
}
