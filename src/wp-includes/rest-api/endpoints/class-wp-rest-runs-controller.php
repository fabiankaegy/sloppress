<?php
/**
 * REST API: WP_REST_Runs_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 * @since 7.3.0
 */

/**
 * Work that can take longer than a request. See `wp-includes/runs.php`.
 *
 * A browser reads the log of a run in two ways, with the same events and numbers:
 *
 * - `/stream` does the work in this request, and sends each event as soon as it happens.
 * - Without `/stream`, the answer has what is new and comes at once. That is for a run that somebody else works on,
 *   and for hosts where the text of a stream does not arrive before its end.
 *
 * @since 7.3.0
 *
 * @see WP_REST_Controller
 */
class WP_REST_Runs_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 */
	public function __construct() {
		$this->namespace = 'wp/v2';
		$this->rest_base = 'runs';
	}

	/**
	 * Registers the routes.
	 *
	 * @since 7.3.0
	 */
	public function register_routes() {
		$id    = array(
			'description' => __( 'Unique identifier for the run.' ),
			'type'        => 'string',
			'format'      => 'uuid',
		);
		$after = array(
			'description' => __( 'Number of the last event that the client knows.' ),
			'type'        => 'integer',
			'minimum'     => 0,
			'default'     => 0,
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => array(
						'state' => array(
							'description' => __( 'Limit the result to runs with these states.' ),
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'queued', 'running', 'waiting', 'completed', 'failed', 'canceled' ),
							),
							'default'     => array(),
						),
						'all'   => array(
							'description' => __( 'Whether to include the runs of other users. These only have what is needed to cancel them.' ),
							'type'        => 'boolean',
							'default'     => false,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'type'       => array(
							'description' => __( 'Name of the run type.' ),
							'type'        => 'string',
							'required'    => true,
						),
						'input'      => array( 'description' => __( 'What the work is about.' ) ),
						'title'      => array(
							'description' => __( 'What people read in a list of runs.' ),
							'type'        => 'string',
							'maxLength'   => 200,
						),
						'context'    => array(
							'description'          => __( 'Where the request started, such as the post that is open.' ),
							'type'                 => 'object',
							'properties'           => array(
								'object' => array(
									'type'       => 'object',
									'properties' => array(
										'type' => array( 'type' => 'string' ),
										'id'   => array( 'type' => array( 'integer', 'string' ) ),
									),
								),
								'block'  => array( 'type' => 'string' ),
							),
							'additionalProperties' => false,
						),
						'time_limit' => array(
							'description' => __( 'How many seconds it may work until a person decides if it goes on. The site has a highest value, and an app gets the default of the site at most.' ),
							'type'        => 'integer',
							'minimum'     => MINUTE_IN_SECONDS,
						),
						'key'        => array(
							'description' => __( 'A second request with the same key returns the first run.' ),
							'type'        => 'string',
							'maxLength'   => 200,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[0-9a-f-]{36})',
			array(
				'args'   => array( 'id' => $id ),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array( 'after' => $after ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[0-9a-f-]{36})/answer',
			array(
				'args' => array( 'id' => $id ),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'answer_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'question' => array(
							'description' => __( 'Name of the question.' ),
							'type'        => 'string',
							'required'    => true,
						),
						'answer'   => array(
							'description' => __( 'The answer.' ),
							'required'    => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[0-9a-f-]{36})/stream',
			array(
				'args' => array( 'id' => $id ),
				array(
					// It changes something, so no proxy may keep or repeat it.
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'stream_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'after'    => $after,
						'dead'     => array(
							'description' => __( 'The worker of a stream that broke. The run continues at once.' ),
							'type'        => 'string',
							'default'     => '',
						),
						'isPadded' => array(
							'description' => __( 'Whether each event fills the buffer of a server that waits for more.' ),
							'type'        => 'boolean',
							'default'     => false,
						),
					),
				),
			)
		);
	}

	/**
	 * Checks if somebody is logged in. Each run is only for its owner.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error True, or an error.
	 */
	public function get_item_permissions_check( $request ) {
		return is_user_logged_in() ? true : new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Checks if the user can see a list of runs.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error True, or an error.
	 */
	public function get_items_permissions_check( $request ) {
		if ( $request['all'] && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return $this->get_item_permissions_check( $request );
	}

	/**
	 * Returns runs, the newest first.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response The response.
	 */
	public function get_items( $request ) {
		$items = array();
		foreach ( WP_Run_Store::find( $request['all'] ? null : get_current_user_id(), $request['state'] ) as $row ) {
			$run = new WP_Run( $row );
			// An app only sees what it started itself.
			if ( WP_Run_Owner::can_work( $run ) ) {
				// The request and the result can be long, and are for the one that is open.
				$items[] = array_diff_key( $this->describe( $run ), array_flip( array( 'input', 'result' ) ) );
			}
		}
		return new WP_REST_Response( $items );
	}

	/**
	 * Starts a run. The browser that asks for it opens it next, and does the work.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error The response.
	 */
	public function create_item( $request ) {
		$type = WP_Run_Types_Registry::get_instance()->get( $request['type'] );
		if ( ! $type || ! $type['show_in_rest'] ) {
			return new WP_Error( 'rest_run_unknown_type', __( 'This run type does not exist.' ), array( 'status' => 400 ) );
		}

		$args = array( 'watched' => true );
		foreach ( array( 'key', 'title', 'context', 'time_limit' ) as $name ) {
			if ( isset( $request[ $name ] ) ) {
				$args[ $name ] = $request[ $name ];
			}
		}

		$run = wp_start_run( $request['type'], $request['input'], $args );
		if ( is_wp_error( $run ) ) {
			return $run;
		}

		$data = $this->describe( $run, 0 );
		if ( isset( $args['time_limit'] ) && $run->time_limit < $args['time_limit'] ) {
			$data['time_limit_note'] = WP_Run_Owner::is_person()
				? __( 'This is less time than you asked for, because the site does not allow more at once.' )
				: __( 'This is less time than you asked for. Only a person who is logged in to the site can give more. If the time is not enough, the site asks them while the work goes on.' );
		}
		return new WP_REST_Response( $data, 201 );
	}

	/**
	 * Returns a run with its new events. Then this request can continue the work.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error The response.
	 */
	public function get_item( $request ) {
		$run = $this->get_run( $request );
		if ( is_wp_error( $run ) ) {
			return $run;
		}

		if ( 'queued' === $run->state || 'running' === $run->state ) {
			$id = $run->id;
			add_action(
				'shutdown',
				static function () use ( $id ) {
					// Where PHP can not end the answer first, the browser would wait for the work.
					$is_finished = _wp_finish_request();
					if ( $is_finished ) {
						WP_Run_Worker::work( $id, WP_Run_Worker::get_limit() );
					}
					WP_Run_Worker::expect( $is_finished );
				},
				1000
			);
		}

		$response = new WP_REST_Response( $this->describe( $run, $request['after'] ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Cancels a run.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error The response.
	 */
	public function delete_item( $request ) {
		$run = $this->get_run( $request, true );
		if ( is_wp_error( $run ) ) {
			return $run;
		}

		$canceled = $run->cancel();
		return is_wp_error( $canceled ) ? $canceled : new WP_REST_Response( $this->describe( $run ) );
	}

	/**
	 * Answers a question of a run.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error The response.
	 */
	public function answer_item( $request ) {
		$run = $this->get_run( $request );
		if ( is_wp_error( $run ) ) {
			return $run;
		}

		$answered = $run->answer( $request['question'], $request['answer'] );
		if ( is_wp_error( $answered ) ) {
			return $answered;
		}

		WP_Run_Store::want( $run->id );
		return new WP_REST_Response( $this->describe( $run ) );
	}

	/**
	 * Works on a run and sends its events.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error The response.
	 */
	public function stream_item( $request ) {
		$run = $this->get_run( $request );
		if ( is_wp_error( $run ) ) {
			return $run;
		}

		add_filter(
			'rest_pre_serve_request',
			function ( $served ) use ( $run, $request ) {
				if ( ! $served ) {
					$this->send_stream( $run, $request['after'], $request['dead'], $request['isPadded'] );
				}
				return true;
			}
		);
		return new WP_REST_Response();
	}

	/**
	 * Sends the events of a run while they happen.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run       The run.
	 * @param int    $after     Number of the last known event.
	 * @param string $dead      Token of a worker whose connection broke.
	 * @param bool   $is_padded Whether each event fills a buffer.
	 */
	private function send_stream( WP_Run $run, int $after, string $dead, bool $is_padded ): void {
		if ( PHP_SESSION_ACTIVE === session_status() ) {
			// Otherwise, the other tabs of this person wait until the stream ends.
			session_write_close();
		}
		// PHP goes on when the browser leaves, so that nothing gets lost.
		ignore_user_abort( true );
		while ( ob_get_level() > 0 && @ob_end_clean() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some buffers can not be removed.
			continue;
		}
		if ( function_exists( 'apache_setenv' ) ) {
			apache_setenv( 'no-gzip', '1' );
		}
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/event-stream; charset=utf-8' );
			header( 'Cache-Control: no-store, no-transform' );
			header( 'X-Accel-Buffering: no' );
			if ( $is_padded ) {
				// Apache would compress the padding until it is small again.
				header( 'Content-Encoding: none' );
			}
		}

		$this->follow(
			$run,
			$after,
			$dead,
			static function ( ?array $message ) use ( $is_padded ): void {
				if ( null === $message ) {
					// Keeps the connection open while nothing happens.
					echo ":\n\n";
				} else {
					echo 'data: ' . wp_json_encode( $message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" . ( $is_padded ? ':' . str_repeat( ' ', 4096 ) . "\n" : '' ) . "\n";
				}
				flush();
			}
		);
	}

	/**
	 * Works on a run, if nobody else does, and says what happens.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run   $run   The run.
	 * @param int      $after Number of the last known event.
	 * @param string   $dead  Token of a worker whose connection broke.
	 * @param callable $send  Gets each message, and null every few seconds.
	 */
	private function follow( WP_Run $run, int $after, string $dead, callable $send ): void {
		// The browser finds out with this whether a stream arrives.
		$send( array( 'type' => 'open' ) );

		$last     = $after;
		$listener = function ( ?array $event ) use ( $send, $run, &$last ): void {
			if ( null === $event ) {
				$send( null );
				return;
			}
			if ( isset( $event['worker'] ) ) {
				// The state is another one now, and the browser should not wait until the end to know that.
				$run->refresh();
				$send( $event + array( 'run' => $this->describe( $run ) ) );
				do {
					$events = $run->get_events( $last );
					foreach ( $events as $old ) {
						$last = $old['seq'];
						$send( WP_Run::hide_private( $old ) );
					}
				} while ( $events );
				return;
			}
			if ( $event['seq'] > $last ) {
				$last = $event['seq'];
				$send( WP_Run::hide_private( $event ) );
			}
		};

		$worked = ! $run->is_waiting_for_long() && WP_Run_Worker::work( $run->id, min( WP_Run_Worker::LIMIT_WITH_BROWSER, WP_Run_Worker::get_limit() ), $listener, $dead );
		$run->refresh();
		$is_here = ! connection_aborted();
		if ( $is_here && ! $run->is_over() && ! $run->is_waiting_for_long() && WP_Run_Owner::can_work( $run ) ) {
			// Either this browser continues, or the current worker stops for it when it can.
			WP_Run_Store::want( $run->id );
		}

		$send(
			array(
				'type' => 'end',
				'run'  => $this->describe( $run, $last ),
			)
		);

		if ( $worked || $run->is_waiting_for_long() ) {
			WP_Run_Worker::expect_at_end();
		}
	}

	/**
	 * Returns the run of a request.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request      Full details about the request.
	 * @param bool            $is_to_cancel Optional. Whether the request wants to cancel it. Administrators can do that
	 *                                      with the runs of all users.
	 * @return WP_Run|WP_Error The run.
	 */
	private function get_run( WP_REST_Request $request, bool $is_to_cancel = false ) {
		$run = wp_get_run( $request['id'] );
		if ( ! $run && $is_to_cancel && current_user_can( 'manage_options' ) ) {
			$row = WP_Run_Store::get( $request['id'] );
			$run = $row ? new WP_Run( $row ) : null;
		}
		return $run ? $run : new WP_Error( 'rest_run_not_found', __( 'This run does not exist.' ), array( 'status' => 404 ) );
	}

	/**
	 * Returns what a client gets about a run.
	 *
	 * Others than the owner only see that it exists. What is in it can be private.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run   $run   The run.
	 * @param int|null $after Optional. Adds the events after this number.
	 * @return array<string, mixed> The data.
	 */
	private function describe( WP_Run $run, ?int $after = null ): array {
		$type = WP_Run_Types_Registry::get_instance()->get( $run->type );
		$data = array(
			'id'      => $run->id,
			'type'    => $run->type,
			'label'   => $type['label'] ?? $run->type,
			'state'   => $run->state,
			'author'  => $run->user_id,
			'created' => mysql_to_rfc3339( $run->created ),
		);
		if ( get_current_user_id() !== $run->user_id ) {
			return $data;
		}

		$data         += array(
			'title'      => $run->title,
			'context'    => (object) $run->context,
			'since'      => gmdate( 'Y-m-d\TH:i:s', $run->since ),
			'changes'    => $run->count_changes(),
			'time_limit' => $run->time_limit,
			'input'      => $run->input,
		) + $run->jsonSerialize();
		$data['ahead'] = 'queued' === $run->state ? WP_Run_Store::count( 'running' ) + WP_Run_Store::count( 'queued', $run->since ) : 0;
		if ( null !== $after ) {
			$data['events'] = array_map( array( WP_Run::class, 'hide_private' ), $run->get_events( $after ) );
		}
		return $data;
	}

	/**
	 * Returns the schema of a run.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The schema.
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$text         = static fn( string $description, array $more = array() ): array => array(
			'description' => $description,
			'type'        => 'string',
			'readonly'    => true,
		) + $more;
		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'run',
			'type'       => 'object',
			'properties' => array(
				'id'              => $text( __( 'Unique identifier for the run.' ), array( 'format' => 'uuid' ) ),
				'type'            => array( 'readonly' => false ) + $text( __( 'Name of the run type.' ) ),
				'label'           => $text( __( 'Title of the run type.' ) ),
				'state'           => $text( __( 'State of the run.' ), array( 'enum' => array( 'queued', 'running', 'waiting', 'completed', 'failed', 'canceled' ) ) ),
				'author'          => array(
					'description' => __( 'The ID of the user who started the run.' ),
					'type'        => 'integer',
					'readonly'    => true,
				),
				'created'         => $text( __( 'When the run was started, in GMT.' ), array( 'format' => 'date-time' ) ),
				'title'           => array( 'readonly' => false ) + $text( __( 'What people read in a list of runs. Only for the author, like everything that follows.' ) ),
				'context'         => array(
					'description' => __( 'Where the request started, such as the post that is open.' ),
					'type'        => 'object',
				),
				'since'           => $text( __( 'Since when it has this state, in GMT.' ), array( 'format' => 'date-time' ) ),
				'changes'         => array(
					'description' => __( 'Number of changes to the site.' ),
					'type'        => 'integer',
					'readonly'    => true,
				),
				'time_limit'      => array(
					'description' => __( 'How many seconds it may work until a person decides if it goes on.' ),
					'type'        => 'integer',
				),
				'time_limit_note' => array(
					'description' => __( 'Why it is less than what was asked for. Only in the answer to the request that starts it.' ),
					'type'        => 'string',
					'readonly'    => true,
				),
				'input'           => array( 'description' => __( 'What the work is about. Not in lists.' ) ),
				'progress'        => array(
					'description' => __( 'The newest progress.' ),
					'type'        => array( 'object', 'null' ),
					'readonly'    => true,
				),
				'result'          => array(
					'description' => __( 'What came out. Not in lists.' ),
					'readonly'    => true,
				),
				'error'           => array( 'type' => array( 'string', 'null' ) ) + $text( __( 'Why it failed.' ) ),
				'questions'       => array(
					'description' => __( 'Questions that wait for an answer, by name. With one that has `is_early`, the work goes on meanwhile.' ),
					'type'        => 'object',
					'readonly'    => true,
				),
				'ahead'           => array(
					'description' => __( 'How many runs come before this one.' ),
					'type'        => 'integer',
					'readonly'    => true,
				),
				'events'          => array(
					'description' => __( 'What happened after the last event that the client knows. At most 500 events: ask again for the others.' ),
					'type'        => 'array',
					'readonly'    => true,
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'seq'  => array( 'type' => 'integer' ),
							'time' => array( 'type' => 'number' ),
							'part' => array( 'type' => 'string' ),
							'type' => array( 'type' => 'string' ),
							'data' => array(),
						),
					),
				),
			),
		);
		return $this->add_additional_fields_schema( $this->schema );
	}
}
