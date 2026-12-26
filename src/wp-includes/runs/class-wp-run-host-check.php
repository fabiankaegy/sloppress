<?php
/**
 * Runs: WP_Run_Host_Check class
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

/**
 * Checks what the host allows for work that takes longer than a request, for Site Health.
 *
 * It says what somebody notices, and what to ask the host for. Nothing of this is critical, because the work goes on in
 * any case, only later.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Run_Host_Check {

	/**
	 * Name of the transient with the word that allows one test request.
	 *
	 * @since 7.3.0
	 */
	const PROBE = 'wp_runs_probe';

	/**
	 * Seconds after which a scheduled task is late.
	 *
	 * @since 7.3.0
	 */
	const LATE = 15 * MINUTE_IN_SECONDS;

	/**
	 * Adds the test to Site Health, when something on the site uses runs.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, array<string, array<string, mixed>>> $tests The tests.
	 * @return array<string, array<string, array<string, mixed>>> The tests.
	 */
	public static function add_test( array $tests ): array {
		if ( ! WP_Run_Types_Registry::get_instance()->is_empty() ) {
			$tests['async']['long_work'] = array(
				'label'             => __( 'Long work in the background' ),
				'test'              => rest_url( 'wp-site-health/v1/tests/long-work' ),
				'has_rest'          => true,
				'async_direct_test' => array( self::class, 'get_result' ),
			);
		}
		return $tests;
	}

	/**
	 * Registers the route of the test.
	 *
	 * @since 7.3.0
	 */
	public static function register_route(): void {
		register_rest_route(
			'wp-site-health/v1',
			'/tests/long-work',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_result' ),
				'permission_callback' => static function (): bool {
					/** This filter is documented in wp-includes/rest-api/endpoints/class-wp-rest-site-health-controller.php */
					return current_user_can( apply_filters( 'site_health_test_rest_capability_long_work', 'view_site_health_checks', 'long_work' ) );
				},
			)
		);
	}

	/**
	 * Returns the result for Site Health.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The result.
	 */
	public static function get_result(): array {
		$probe = self::send_probe();
		$texts = array( __( 'Some work takes longer than your host allows for one request, such as a long answer of an AI, an import, or a change of hundreds of posts. WordPress does it in parts, one after another.' ) );

		if ( null === $probe['error'] ) {
			$status  = 'good';
			$label   = __( 'Long work goes on after you close the tab' );
			$texts[] = __( 'Your site can start the next part itself, so nobody has to keep a tab open.' );
		} else {
			$status = 'recommended';
			if ( self::has_working_cron() ) {
				$label   = __( 'Long work is slow after you close the tab' );
				$texts[] = __( 'Your site can not start the next part itself. While a tab is open, everything works. After that, the work only goes on with the scheduled tasks of your site, about once a minute at best. Nothing gets lost.' );
			} else {
				$label   = __( 'Long work stops after you close the tab' );
				$texts[] = __( 'Your site can not start the next part itself, and its scheduled tasks do not run on time either. While a tab is open, everything works. After that, the work waits until somebody visits the site. Nothing gets lost.' );
			}
			$texts[] = sprintf(
				/* translators: 1: URL. 2: Error message, or an HTTP status code. */
				__( '<strong>What you can do:</strong> Ask your host to allow requests from your site to itself, at %1$s. The answer to such a request was: %2$s. If they can not allow it, ask for a cron job that opens %3$s every minute.' ),
				'<code>' . esc_html( admin_url( 'admin-ajax.php' ) ) . '</code>',
				'<code>' . esc_html( $probe['error'] ) . '</code>',
				'<code>' . esc_html( site_url( 'wp-cron.php' ) ) . '</code>'
			);
		}

		if ( false === $probe['is_live'] ) {
			$texts[] = __( 'Text does not appear word by word on your site, but about once a second, because the server collects it first. That is no problem. If you want to change it, ask your host to turn off buffering for <code>text/event-stream</code>.' );
		}

		$limit = self::get_time_limit();
		if ( $limit < WP_Run_Worker::LIMITS[0] ) {
			$texts[] = sprintf(
				/* translators: %s: Number of seconds. */
				__( 'Your host stops work after about %s seconds. WordPress knows that and makes the parts shorter. Only a single step that takes longer can not finish, such as an answer of some AI providers. If that happens to you, ask your host for a longer time limit for PHP.' ),
				number_format_i18n( $limit )
			);
		}

		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Performance' ),
				'color' => 'blue',
			),
			'description' => '<p>' . implode( '</p><p>', $texts ) . '</p>',
			'actions'     => '',
			'test'        => 'long_work',
		);
	}

	/**
	 * Sends a request to this site, like the one that continues a run.
	 *
	 * When it works again, long work uses it at once, and not only after the hour that WordPress waits otherwise.
	 *
	 * @since 7.3.0
	 *
	 * @return array{ error: string|null, is_live: bool|null } What went wrong, and whether text arrives in pieces. Null when
	 *                                                         nobody knows.
	 */
	private static function send_probe(): array {
		$word = wp_generate_password( 40, false );
		set_transient( self::PROBE, $word, MINUTE_IN_SECONDS );

		$first  = null;
		$listen = static function () use ( &$first ): void {
			$first ??= microtime( true );
		};
		add_action( 'requests-request.progress', $listen );
		$response = wp_remote_post(
			admin_url( 'admin-ajax.php' ),
			array(
				'timeout'   => 10,
				'cookies'   => array(),
				'headers'   => array( 'Accept-Encoding' => 'identity' ),
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
				'body'      => array(
					'action' => 'continue_run',
					'probe'  => $word,
				),
			)
		);
		$end = microtime( true );
		remove_action( 'requests-request.progress', $listen );
		delete_transient( self::PROBE );

		if ( is_wp_error( $response ) ) {
			$error = $response->get_error_message();
		} else {
			$code = wp_remote_retrieve_response_code( $response );
			// Only WordPress answers with 409: another test took the word, but the request arrived.
			$error = in_array( $code, array( 202, 409 ), true ) ? null : (string) $code;
		}
		WP_Run_Worker::set_loopback_error( $error );

		return array(
			'error'   => $error,
			'is_live' => null === $error && 409 !== $code && null !== $first ? $end - $first > 0.5 : null,
		);
	}

	/**
	 * Answers the test request: one piece of text now, and another one a second later.
	 *
	 * @since 7.3.0
	 *
	 * @param string $word The word that allows it, once.
	 */
	public static function answer_probe( string $word ): void {
		$expected = get_transient( self::PROBE );
		if ( ! is_string( $expected ) || ! hash_equals( $expected, $word ) ) {
			wp_die( '0', 409 );
		}
		delete_transient( self::PROBE );

		while ( ob_get_level() > 0 && @ob_end_clean() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some buffers can not be removed.
			continue;
		}
		status_header( 202 );
		header( 'Content-Type: text/event-stream; charset=utf-8' );
		header( 'Cache-Control: no-store, no-transform' );
		header( 'X-Accel-Buffering: no' );
		echo "data: 1\n\n";
		flush();
		sleep( 1 );
		echo "data: 2\n\n";
		exit;
	}

	/**
	 * Whether scheduled tasks run on time, no matter who starts them.
	 *
	 * @since 7.3.0
	 */
	private static function has_working_cron(): bool {
		$times = array_filter( array_keys( _get_cron_array() ), 'is_int' );

		return $times && min( $times ) > time() - self::LATE;
	}

	/**
	 * Returns the highest number of seconds that a worker without a browser gets.
	 *
	 * @since 7.3.0
	 */
	private static function get_time_limit(): int {
		$limit = WP_Run_Worker::get_limit();
		$ini   = (int) ini_get( 'max_execution_time' );

		return $ini > 0 && ! function_exists( 'set_time_limit' ) ? min( $limit, $ini ) : $limit;
	}
}
