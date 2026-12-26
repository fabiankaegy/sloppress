<?php
/**
 * Lists and runs the abilities of the test site, for `server.mjs`.
 *
 * Only for the site that `run.sh` creates: whoever knows the secret of the run is an administrator.
 */

add_action(
	'wp_loaded',
	static function () {
		$secret = (string) getenv( 'AGENT_TASKS_SECRET' );
		if ( '' === $secret || ! hash_equals( $secret, $_SERVER['HTTP_X_AGENT_TASKS_SECRET'] ?? '' ) ) {
			return;
		}
		wp_set_current_user( get_user_by( 'login', 'admin' )->ID );

		$request = json_decode( file_get_contents( 'php://input' ), true );
		if ( ! isset( $request['name'] ) ) {
			$abilities = array_filter( wp_get_abilities(), static fn( $ability ) => $ability->get_meta_item( 'public' ) );
			wp_send_json(
				array_values(
					array_map(
						static fn( $ability ) => array(
							'name'         => $ability->get_name(),
							'label'        => $ability->get_label(),
							'description'  => $ability->get_description(),
							'input_schema' => $ability->get_input_schema(),
							'annotations'  => $ability->get_meta_item( 'annotations' ),
							'essential'    => true === $ability->get_meta_item( 'essential' ),
						),
						$abilities
					)
				)
			);
		}

		$ability = wp_get_ability( $request['name'] );
		$change  = wp_generate_uuid4();
		$result  = $ability
			? wp_run_as_change( $change, static fn() => $ability->execute( $ability->get_input_schema() ? $request['input'] : null ) )
			: new WP_Error( 'unknown_ability', 'There is no such ability.' );
		if ( is_wp_error( $result ) ) {
			$result = array(
				'error' => array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				),
			);
		} else {
			$result = array( 'result' => $result );
			if ( 'core/change-undo' !== $request['name'] && wp_get_changes( $change ) ) {
				$result['note'] = "This was the change {$change}. To take back what you did for a request, use core/change-undo with the IDs of all of its changes.";
			}
		}
		wp_send_json( $result, null, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	},
	PHP_INT_MAX
);

// The person agrees when an ability asks. What they think of the result is in the next message of a request.
add_filter( 'wp_ask_person_answer', static fn( $answer ) => $answer ?? array( 'action' => 'accept' ) );

// The site can only load something from itself, and the photo of the request "upload".
add_filter(
	'pre_http_request',
	static fn( $response, $args, $url ) => in_array( wp_parse_url( $url, PHP_URL_HOST ), array( '127.0.0.1', 'themes.svn.wordpress.org' ), true ) ? $response : new WP_Error( 'http_request_not_executed', 'The test site has no internet.' ),
	10,
	3
);
