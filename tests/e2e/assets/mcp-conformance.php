<?php
/**
 * Plugin Name: Test Plugin, MCP Conformance
 * Description: The tools, resources and prompts that the official conformance tests of MCP ask for. Never use it on a real site: everyone is an administrator there, with `?mcp-conformance`.
 *
 * @package WordPress
 */

// Each test writes this file, and all of them stay until the end. One is enough.
if ( defined( 'MCP_CONFORMANCE' ) ) {
	return;
}
define( 'MCP_CONFORMANCE', true );

add_action(
	'init',
	static function () {
		$wait  = static function ( $run, $seconds ) {
			while ( time() <= strtotime( $run->created . ' UTC' ) + $seconds ) {
				if ( ! $run->has_time() ) {
					$run->pause();
				}
				usleep( 100000 );
			}
		};
		$form  = static fn( $message, $name, $type ) => array(
			'message' => $message,
			'schema'  => array(
				'type'       => 'object',
				'properties' => array( $name => array( 'type' => $type ) ),
				'required'   => array( $name ),
			),
		);
		$works = array(
			'slow-compute'        => static function ( $run ) use ( $wait ) {
				if ( ! empty( $run->input['seconds'] ) ) {
					$wait( $run, $run->input['seconds'] );
				}
				return 'Computed ' . ( $run->input['label'] ?? '' );
			},
			'failing-job'         => static function ( $run ) use ( $wait ) {
				$wait( $run, 2 );
				return new WP_Error( 'failed', 'The job failed.' );
			},
			'protocol-error-job'  => static function ( $run ) use ( $wait ) {
				$wait( $run, 2 );
				throw new Exception( 'The job broke.' );
			},
			'confirm-delete'      => static fn( $run ) => $run->ask( 'confirm', $form( "Delete {$run->input['filename']}?", 'confirm', 'boolean' ) )['confirm'] ? 'Deleted.' : 'Kept.',
			'multi-input'         => static function ( $run ) use ( $form ) {
				$name = $run->ask( 'name', $form( 'Which name?', 'name', 'string' ) );
				$sure = $run->ask( 'confirm', $form( 'Are you sure?', 'confirm', 'boolean' ) );
				return $name['name'] . ( $sure['confirm'] ? ' is sure.' : ' is not sure.' );
			},
			'test-tool-with-task' => static function ( $run ) use ( $wait ) {
				$wait( $run, 2 );
				return "Hello, {$run->input['name']}!";
			},
		);
		foreach ( $works as $name => $callback ) {
			wp_register_run_type(
				"mcp-test/$name",
				array(
					'label'               => $name,
					'permission_callback' => '__return_true',
					'callback'            => $callback,
				)
			);
		}
	}
);

// Everything else is only for the requests of the tests, because the other tests use the same site.
if ( ! isset( $_GET['mcp-conformance'] ) ) {
	return;
}

// The tests expect a task for work that takes a second.
add_filter( 'wp_mcp_seconds_until_task', static fn() => 0.3 );
// They start many at the same time, and leave many that nobody ends.
add_filter( 'wp_max_runs', static fn() => 1000 );
add_filter( 'wp_max_open_runs_of_user', static fn() => 1000 );

add_filter( 'wp_is_mcp_enabled', '__return_true' );

// The tests do not log in.
add_filter(
	'determine_current_user',
	static fn( $user_id ) => $user_id ? $user_id : ( str_contains( $_SERVER['REQUEST_URI'] ?? '', 'wp/v2/mcp' ) ? 1 : 0 ),
	100
);

add_filter(
	'wp_mcp_ability_name',
	static fn( $name, $ability ) => str_starts_with( $ability->get_name(), 'mcp-test/' ) ? str_replace( '-', '_', substr( $ability->get_name(), 9 ) ) : $name,
	10,
	2
);

// These abilities return results in the format of the protocol.
add_filter(
	'wp_mcp_tool_result',
	static fn( $result, $value, $ability ) => str_starts_with( $ability->get_name(), 'mcp-test/' ) && is_array( $value ) ? array( 'content' => $value ) : $result,
	10,
	3
);

add_action(
	'wp_abilities_api_init',
	static function () {
		$png      = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==';
		$wav      = 'UklGRiQAAABXQVZFZm10IBAAAAABAAEAQB8AAIA+AAACABAAZGF0YQAAAAA=';
		$text     = static fn( $value ) => array(
			'type' => 'text',
			'text' => $value,
		);
		$image    = array(
			'type'     => 'image',
			'data'     => $png,
			'mimeType' => 'image/png',
		);
		$register = static function ( $name, $callback, $mcp = array(), $schema = array(), $description = '' ) {
			wp_register_ability(
				"mcp-test/$name",
				array(
					'label'               => $name,
					'description'         => $description ? $description : "Tests $name.",
					'category'            => 'site',
					'input_schema'        => $schema,
					'execute_callback'    => $callback,
					'permission_callback' => '__return_true',
					// Those that ask do it themselves.
					'needs_person'        => false,
					'meta'                => array(
						'public'    => true,
						'mcp'       => $mcp,
						'essential' => true,
					),
				)
			);
		};
		$object   = static fn( $properties, $required = array() ) => array(
			'type'       => 'object',
			'properties' => $properties,
			'required'   => $required,
		);
		$string   = array( 'type' => 'string' );

		// Tools.
		$register( 'test-simple-text', static fn() => 'This is a simple text response for testing.' );
		$register( 'test-image-content', static fn() => array( $image ) );
		$register(
			'test-audio-content',
			static fn() => array(
				array(
					'type'     => 'audio',
					'data'     => $wav,
					'mimeType' => 'audio/wav',
				),
			)
		);
		$resource = static fn( $uri, $type, $content ) => array(
			'type'     => 'resource',
			'resource' => array(
				'uri'      => $uri,
				'mimeType' => $type,
				'text'     => $content,
			),
		);
		$register( 'test-embedded-resource', static fn() => array( $resource( 'test://embedded-resource', 'text/plain', 'This is an embedded resource content.' ) ) );
		$register( 'test-multiple-content-types', static fn() => array( $text( 'Multiple content types test:' ), $image, $resource( 'test://mixed-content-resource', 'application/json', '{"test":"data","value":123}' ) ) );
		$register( 'test-error-handling', static fn() => new WP_Error( 'test', 'This tool intentionally returns an error for testing' ) );
		$register(
			'json-schema-2020-12-tool',
			static fn() => 'ok',
			array(),
			array(
				'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
				'type'                 => 'object',
				'$defs'                => array(
					'address' => array(
						'$anchor'    => 'addressDef',
						'type'       => 'object',
						'properties' => array(
							'street' => $string,
							'city'   => $string,
						),
					),
				),
				'properties'           => array(
					'name'          => $string,
					'address'       => array( '$ref' => '#/$defs/address' ),
					'contactMethod' => $string + array( 'enum' => array( 'phone', 'email' ) ),
					'phone'         => $string,
					'email'         => $string,
				),
				'allOf'                => array( array( 'anyOf' => array( array( 'required' => array( 'phone' ) ), array( 'required' => array( 'email' ) ) ) ) ),
				'if'                   => array(
					'properties' => array( 'contactMethod' => array( 'const' => 'phone' ) ),
					'required'   => array( 'contactMethod' ),
				),
				'then'                 => array( 'required' => array( 'phone' ) ),
				'else'                 => array( 'required' => array( 'email' ) ),
				'additionalProperties' => false,
			),
			'Tool with JSON Schema 2020-12 features'
		);

		// Tools that ask the person.
		$ask = static fn( $key, $message, $field = '', $type = 'string' ) => wp_ask_person(
			array(
				'key'     => $key,
				'message' => $message,
			) + ( $field ? array(
				'fields'   => array( $field => array( 'type' => $type ) ),
				'required' => array( $field ),
			) : array() )
		);
		$register(
			'test-input-required-result-elicitation',
			static function () use ( $ask ) {
				$answer = $ask( 'user_name', 'What is your name?', 'name' );
				return is_wp_error( $answer ) ? $answer : "Hello, {$answer['name']}!";
			}
		);
		foreach ( array( 'test-input-required-result-request-state', 'test-input-required-result-tampered-state' ) as $name ) {
			$register(
				$name,
				static function () use ( $ask ) {
					$answer = $ask( 'confirm', 'Please confirm', 'ok', 'boolean' );
					return is_wp_error( $answer ) ? $answer : 'state-ok';
				}
			);
		}
		$register( 'test-logging-tool', static fn() => 'Servers do not send logs anymore.' );
		foreach ( array( 'test-input-required-result-capabilities', 'test-streaming-elicitation' ) as $name ) {
			$register(
				$name,
				static function () use ( $ask ) {
					$answer = $ask( 'confirm', 'Please confirm' );
					return is_wp_error( $answer ) ? $answer : 'ok';
				}
			);
		}
		$register(
			'test-input-required-result-multi-round',
			static function () use ( $ask ) {
				$name = $ask( 'step1', 'Step 1: What is your name?', 'name' );
				if ( is_wp_error( $name ) ) {
					return $name;
				}
				$color = $ask( 'step2', 'Step 2: What is your favorite color?', 'color' );
				return is_wp_error( $color ) ? $color : "{$name['name']} likes {$color['color']}.";
			}
		);

		// Tools that take longer than a request.
		$register(
			'test-tool-with-task',
			static function () use ( $ask ) {
				$answer = $ask( 'user_name', 'What is your name?', 'name' );
				return is_wp_error( $answer ) ? $answer : wp_start_run( 'mcp-test/test-tool-with-task', $answer );
			}
		);
		$register( 'greet', static fn( $input ) => 'Hello, ' . ( $input['name'] ?? 'you' ) . '!', array(), $object( array( 'name' => $string ) ) );
		$works = array(
			'slow-compute'       => array( 'seconds' => array( 'type' => 'number' ), 'label' => $string ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			'failing-job'        => array(),
			'protocol-error-job' => array(),
			'confirm-delete'     => array( 'filename' => $string ),
			'multi-input'        => array(),
		);
		foreach ( $works as $name => $properties ) {
			$register( $name, static fn( $input = null ) => wp_start_run( "mcp-test/$name", $input ), array(), $properties ? $object( $properties ) : array() );
		}

		// Resources.
		$is_resource = static fn( $uri, $type ) => array(
			'type'     => 'resource',
			'uri'      => $uri,
			'mimeType' => $type,
		);
		$register( 'static-text', static fn() => 'This is the content of the static text resource.', $is_resource( 'test://static-text', 'text/plain' ) );
		$register( 'static-binary', static fn() => array( array( 'blob' => $png ) ), $is_resource( 'test://static-binary', 'image/png' ) );
		$register(
			'template',
			static fn( $input ) => array(
				'id'           => $input['id'],
				'templateTest' => true,
				'data'         => "Data for ID: {$input['id']}",
			),
			$is_resource( 'test://template/{id}/data', 'application/json' ),
			$object( array( 'id' => $string ), array( 'id' ) )
		);

		// Prompts.
		$is_prompt = array( 'type' => 'prompt' );
		$messages  = static fn( ...$contents ) => array(
			'messages' => array_map(
				static fn( $content ) => array(
					'role'    => 'user',
					'content' => $content,
				),
				$contents
			),
		);
		$register( 'test-simple-prompt', static fn() => 'This is a simple prompt for testing.', $is_prompt );
		$register(
			'test-prompt-with-arguments',
			static fn( $input ) => "Prompt with arguments: arg1='{$input['arg1']}', arg2='{$input['arg2']}'",
			$is_prompt,
			$object(
				array(
					'arg1' => $string,
					'arg2' => $string,
				),
				array( 'arg1', 'arg2' )
			)
		);
		$register(
			'test-prompt-with-embedded-resource',
			static fn( $input ) => $messages( $resource( $input['resourceUri'], 'text/plain', 'Embedded resource content for testing.' ), $text( 'Please process the embedded resource above.' ) ),
			$is_prompt,
			$object( array( 'resourceUri' => $string ), array( 'resourceUri' ) )
		);
		$register( 'test-prompt-with-image', static fn() => $messages( $image, $text( 'Please analyze the image above.' ) ), $is_prompt );
		$register(
			'test-input-required-result-prompt',
			static function () use ( $ask ) {
				$answer = $ask( 'user_context', 'What context should the prompt use?', 'context' );
				return is_wp_error( $answer ) ? $answer : "Use this context: {$answer['context']}";
			},
			$is_prompt
		);
	}
);
