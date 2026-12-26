<?php
/**
 * MCP: WP_MCP_Tasks class
 *
 * @package WordPress
 * @subpackage MCP
 * @since 7.3.0
 */

/**
 * Shows work that takes longer than a request as a task of the protocol.
 *
 * An ability that returns a run (see wp_start_run()) is such work. Nothing is stored here: a task is a run of the same
 * user, and has its ID.
 *
 * @since 7.3.0
 * @access private
 */
class WP_MCP_Tasks {

	/**
	 * The name of the extension of the protocol.
	 */
	const EXTENSION = 'io.modelcontextprotocol/tasks';

	/**
	 * What the states of a run are called in the protocol.
	 */
	const STATES = array(
		'queued'    => 'working',
		'running'   => 'working',
		'waiting'   => 'input_required',
		'completed' => 'completed',
		'failed'    => 'completed',
		'canceled'  => 'cancelled',
	);

	/**
	 * The errors that are not a result of the work, but the reason why there is none.
	 */
	const BROKEN = array( 'run_exception', 'run_dies', 'run_unknown_type', 'run_no_user', 'run_result' );

	/**
	 * How long a request for the state works on the run, in seconds, when nothing else does.
	 */
	const WORK_TIME = 3;

	/**
	 * Works on a run, before anybody hears about it. Most work is over by then.
	 *
	 * @param WP_Run $run The run.
	 */
	public static function start( $run ) {
		/**
		 * Filters how long an app waits for the result of long work, before it only hears that the work goes on.
		 *
		 * @since 7.3.0
		 *
		 * @param float $seconds How long, in seconds. Default 8.
		 */
		wp_work_on_run( $run, (float) apply_filters( 'wp_mcp_seconds_until_task', 8 ) );
	}

	/**
	 * Finds a task.
	 *
	 * @param array $params The parameters of the request.
	 * @return WP_Run The run.
	 * @throws WP_MCP_Exception When there is none.
	 */
	public static function get_run( $params ) {
		$id  = $params['taskId'] ?? null;
		$run = is_string( $id ) ? wp_get_run( $id ) : null;
		if ( ! $run ) {
			throw new WP_MCP_Exception( 'Invalid params: there is no such task, or not anymore.', WP_MCP_Server::INVALID_PARAMS );
		}
		return $run;
	}

	/**
	 * Describes a task.
	 *
	 * @param WP_Run $run The run.
	 * @return array The task.
	 */
	public static function describe( $run ) {
		$progress = $run->get_progress();
		$status   = self::STATES[ $run->state ] ?? 'working';
		if ( 'failed' === $run->state && in_array( $run->result->get_error_code(), self::BROKEN, true ) ) {
			$status = 'failed';
		}
		$text = $progress && ! $run->is_over() ? self::get_progress_text( $progress ) : '';
		if ( 'input_required' === $status && ! WP_Abilities_Content_Many::get_questions_for_app( $run ) ) {
			$status = 'working';
			$text   = self::get_text_for_person( $run );
		}
		$changed = max( (int) $run->since, (int) ( $progress['time'] ?? 0 ) );
		return array(
			'taskId'         => $run->id,
			'status'         => $status,
			'createdAt'      => mysql_to_rfc3339( $run->created ) . 'Z',
			'lastUpdatedAt'  => gmdate( 'Y-m-d\TH:i:s\Z', $changed ),
			// It is kept from its end on, so nobody knows yet when that is.
			'ttlMs'          => $run->expires ? max( 0, $run->expires - strtotime( $run->created . ' UTC' ) ) * 1000 : null,
			'pollIntervalMs' => 3000,
		) + ( '' !== $text ? array( 'statusMessage' => $text ) : array() );
	}

	/**
	 * Says what a person has to decide on the site, because no app can do it for them.
	 *
	 * @param WP_Run $run A run that waits for this.
	 * @return string The text.
	 */
	public static function get_text_for_person( $run ) {
		$question = current( $run->get_questions() );
		return sprintf( 'This waits for the person, who has to answer in WordPress: "%1$s" %2$s', $question['message'] ?? '', $question['url'] ?? admin_url() );
	}

	/**
	 * Says in a few words how far the work is.
	 *
	 * @param array $data What the work says: `done` and `total`, or a `message`.
	 * @return string The text.
	 */
	public static function get_progress_text( $data ) {
		$text = isset( $data['done'], $data['total'] ) ? "{$data['done']} of {$data['total']}" : '';
		return trim( $text . ' ' . ( $data['message'] ?? '' ) );
	}

	/**
	 * Returns the questions of a task that waits for the person, in the format of the protocol.
	 *
	 * @param WP_Run $run The run.
	 * @return array The requests, by the name of the question.
	 */
	public static function get_requests( $run ) {
		$requests = array();
		foreach ( WP_Abilities_Content_Many::get_questions_for_app( $run ) as $name => $question ) {
			$requests[ $name ] = WP_MCP_Server::get_question_request( WP_Abilities_Content_Many::get_question( $question ) );
		}
		return $requests;
	}

	/**
	 * Gives a run the answers of a request. What nobody asked for, or has an answer already, does not count.
	 *
	 * @param WP_Run $run       The run.
	 * @param array  $responses The answers, by the name of the question.
	 * @throws WP_MCP_Exception When an answer does not fit to its question.
	 */
	public static function answer( $run, $responses ) {
		foreach ( array_intersect_key( $responses, WP_Abilities_Content_Many::get_questions_for_app( $run ) ) as $name => $response ) {
			$is_accepted = is_array( $response ) && 'accept' === ( $response['action'] ?? '' );
			$result      = WP_Abilities_Content_Many::answer( $run, (string) $name, $is_accepted ? (array) ( $response['content'] ?? array() ) : null );
			if ( is_wp_error( $result ) && 'rest' === substr( $result->get_error_code(), 0, 4 ) ) {
				throw new WP_MCP_Exception( 'Invalid params: ' . $result->get_error_message(), WP_MCP_Server::INVALID_PARAMS );
			}
		}
	}
}
