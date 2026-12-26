<?php
/**
 * Abilities API: WP_Ability_Approval class
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

/**
 * Lets the person agree in WordPress before an app does something that always needs them.
 *
 * An app asks the question itself and sends the answer, so nothing on the server can see if somebody was asked. That is
 * not enough for what gives somebody access or deletes for good, see WP_Ability::always_needs_person(). For these, the
 * call of the app only starts a request. Its question is on the page of the request, and only the person can answer it,
 * logged in with a browser. The app gets the result later.
 *
 * The yes counts once, for exactly this input, and for what it is about as it was when the app asked.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Ability_Approval {

	/**
	 * Name of the run type.
	 */
	const TYPE = 'core/app-request';

	/**
	 * How long a question waits, in seconds.
	 */
	const LIFETIME = 3 * DAY_IN_SECONDS;

	/**
	 * How many of these can wait for one person. An app should not fill the notifications.
	 */
	const MAX_WAITING = 5;

	/**
	 * How long a no counts for the same call, in seconds. The app could otherwise ask until the person gives in.
	 */
	const NO_LIFETIME = DAY_IN_SECONDS;

	/**
	 * Registers the work.
	 *
	 * @since 7.3.0
	 */
	public static function register(): void {
		// The `init` action can run more than once.
		if ( WP_Run_Types_Registry::get_instance()->get( self::TYPE ) ) {
			return;
		}
		wp_register_run_type(
			self::TYPE,
			array(
				'label'               => __( 'Request of an app' ),
				'permission_callback' => 'is_user_logged_in',
				'callback'            => array( self::class, 'work' ),
				'is_request'          => true,
			)
		);
	}

	/**
	 * Starts a request for what an app wants to do. The same call gives the same request, for as long as it waits.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Ability $ability The ability. The user has to be allowed to run it.
	 * @param mixed      $input   Its input, from WP_Ability::prepare_input().
	 * @return WP_Run|WP_Error The run, or an error.
	 */
	public static function start( WP_Ability $ability, $input ) {
		return self::in_language_of_user( static fn() => self::start_in_language( $ability, $input ) );
	}

	/**
	 * Does the work of start(), in the language of the person.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Ability $ability The ability.
	 * @param mixed      $input   Its input.
	 * @return WP_Run|WP_Error The run, or an error.
	 */
	private static function start_in_language( WP_Ability $ability, $input ) {
		$app     = self::get_app_name();
		$data    = array(
			'app'     => $app,
			'ability' => $ability->get_name(),
			'input'   => $input,
			'state'   => self::get_state( $ability, $input ),
		);
		$user_id = get_current_user_id();
		// As it was stored: JSON knows no difference between some values.
		$stored  = json_decode( (string) wp_json_encode( $data ), true );
		$is_type = static fn( WP_Run $run ): bool => self::TYPE === $run->type;
		foreach ( array_filter( WP_Run_Store::find_requests( $user_id, 'failed' ), $is_type ) as $run ) {
			$is_no = is_wp_error( $run->result ) && 'person_declined' === $run->result->get_error_code() && $run->since > time() - self::NO_LIFETIME;
			// Also when somebody has changed what it is about since then.
			if ( $is_no && array_diff_key( $run->input, array( 'state' => 1 ) ) === array_diff_key( $stored, array( 'state' => 1 ) ) ) {
				return $run->result;
			}
		}
		$waiting = array_filter( WP_Run_Store::find_requests( $user_id, 'waiting' ), $is_type );
		foreach ( $waiting as $run ) {
			if ( ! self::is_expired( $run ) && $run->input === $stored ) {
				return $run;
			}
		}
		if ( count( $waiting ) >= self::MAX_WAITING ) {
			return new WP_Error( 'ability_too_many_requests', __( 'Nothing happened. Too many things wait for the person already. They have to decide about these in WordPress first.' ), array( 'status' => 429 ) );
		}

		return wp_start_run(
			self::TYPE,
			$data,
			array(
				// It stays for good, so it only says what kind of thing this was.
				'title' => _wp_shorten_for_question( sprintf( WP_Ability_Question::get( $ability, $input )['title'], _wp_quote_for_question( $app ) ) ),
			)
		);
	}

	/**
	 * Asks the person, and does it.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return mixed|WP_Error What the ability returns, or why it did not run.
	 */
	public static function work( WP_Run $run ) {
		return self::in_language_of_user( static fn() => self::work_in_language( $run ) );
	}

	/**
	 * Does something in the language that the person has chosen for the admin.
	 *
	 * The request of an app and WP-Cron have the one of the site. The question should not depend on that, and what is compared
	 * would be different.
	 *
	 * @since 7.3.0
	 *
	 * @param callable $callback What to do.
	 * @return mixed What it returns.
	 */
	private static function in_language_of_user( callable $callback ) {
		$is_switched = switch_to_user_locale( get_current_user_id() );
		try {
			return $callback();
		} finally {
			if ( $is_switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Does the work, in the language of the person.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return mixed|WP_Error What the ability returns, or why it did not run.
	 */
	private static function work_in_language( WP_Run $run ) {
		$data    = $run->input;
		$ability = wp_get_ability( $data['ability'] );
		if ( ! $ability ) {
			return new WP_Error( 'ability_not_found', __( 'The site does not have this ability anymore.' ) );
		}

		$parts  = WP_Ability_Question::get( $ability, $data['input'] );
		$is_yes = $run->ask(
			'approve',
			array(
				/* translators: 1: Name that an app has given itself, in quotes. 2: What it wants to do, such as "Delete “Summer menu” for good?". */
				'message'        => sprintf( __( 'The app %1$s asks: %2$s' ), _wp_quote_for_question( $data['app'] ), WP_Ability_Question::get_sentence( $parts ) ),
				/* translators: %s: Name that an app has given itself, in quotes. */
				'asker'          => sprintf( __( 'The app %s asks:' ), _wp_quote_for_question( $data['app'] ) ),
				'parts'          => $parts,
				'button'         => $ability->get_button( $data['input'] ),
				'schema'         => array( 'type' => 'boolean' ),
				'is_for_person'  => true,
				'is_destructive' => ! empty( $ability->get_meta_item( 'annotations', array() )['destructive'] ),
				'url'            => wp_get_request_url( $run->id ),
			)
		);
		if ( ! $is_yes ) {
			return new WP_Error( 'person_declined', __( 'The person said no, so nothing happened. Do not try it again on your own.' ), array( 'status' => 403 ) );
		}

		return $run->step(
			'do',
			static function () use ( $run, $ability, $data ) {
				if ( self::is_expired( $run ) ) {
					return new WP_Error( 'approval_expired', __( 'The answer came too late, so nothing happened. Ask again.' ), array( 'status' => 410 ) );
				}
				if ( self::get_state( $ability, $data['input'] ) !== $data['state'] ) {
					return new WP_Error( 'content_changed', __( 'What this is about has changed since the app asked, so nothing happened. Look at it, and ask again.' ), array( 'status' => 409 ) );
				}
				return self::execute( $ability, $data['input'] );
			}
		);
	}

	/**
	 * Runs the ability with the yes of the person.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Ability $ability The ability.
	 * @param mixed      $input   The input.
	 * @return mixed|WP_Error The result.
	 */
	private static function execute( WP_Ability $ability, $input ) {
		$subject = self::get_subject( $ability, $input );
		// Never by the text of a question: the ability can have another one that nobody has seen, with the same words in it.
		$answer = static fn( $before, $question ) => $before ?? ( ( $question['subject'] ?? '' ) === $subject ? array(
			'action'  => 'accept',
			'content' => array(),
		) : null );
		add_filter( 'wp_ask_person_answer', $answer, 10, 2 );
		try {
			return $ability->execute_decided( $input );
		} finally {
			remove_filter( 'wp_ask_person_answer', $answer );
		}
	}

	/**
	 * Returns what a question is about: this ability, with exactly this input.
	 *
	 * Something else that asks if a person agrees to an ability, such as the permissions of apps, can give this to
	 * wp_ask_person() as `subject`. A yes of here counts there too, so that nobody is asked twice.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Ability $ability The ability.
	 * @param mixed      $input   Its input, from WP_Ability::prepare_input().
	 * @return string The text.
	 */
	public static function get_subject( WP_Ability $ability, $input ): string {
		return hash( 'sha256', (string) wp_json_encode( array( $ability->get_name(), $input ) ) );
	}

	/**
	 * Returns a short text that is different when the question would be, or when somebody changed what it is about.
	 *
	 * With all that the person has seen, such as what a role may do and what a setting is now.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Ability $ability The ability.
	 * @param mixed      $input   The input.
	 * @return string The text.
	 */
	private static function get_state( WP_Ability $ability, $input ): string {
		$id     = is_array( $input ) && is_numeric( $input['where']['id'] ?? null ) ? (int) $input['where']['id'] : 0;
		$name   = $ability->get_name();
		$object = null;
		if ( $id && str_starts_with( $name, 'core/user-' ) ) {
			$user   = get_userdata( $id );
			$object = $user ? array( $user->user_login, $user->user_email, $user->display_name, array_values( $user->roles ) ) : null;
		} elseif ( $id && ! str_starts_with( $name, 'core/term-' ) ) {
			$post   = get_post( $id );
			$object = $post ? array( $post->post_modified_gmt, $post->post_status, $post->post_title, $post->post_content ) : null;
		}
		return hash( 'sha256', (string) wp_json_encode( array( $ability->describe( $input ), WP_Ability_Question::get( $ability, $input ), $object ) ) );
	}

	/**
	 * Returns the name of the app that sends this request, as it calls itself.
	 *
	 * @since 7.3.0
	 *
	 * @return string The name.
	 */
	private static function get_app_name(): string {
		$name     = '';
		$user_id  = get_current_user_id();
		$token    = wp_get_current_access_token();
		$password = rest_get_authenticated_app_password();
		if ( $token ) {
			$names = array_column( WP_Connected_Apps::get_connections( array( 'user_id' => $user_id ) ), 'name', 'id' );
			$name  = is_scalar( $token['connection'] ?? null ) ? $names[ $token['connection'] ] ?? '' : '';
		} elseif ( $password ) {
			$name = WP_Application_Passwords::get_user_application_password( $user_id, $password )['name'] ?? '';
		}
		$name = _wp_shorten_for_question( $name );
		return '' === $name ? __( 'Unknown app' ) : $name;
	}

	/**
	 * Whether nobody has answered in time.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 */
	private static function is_expired( WP_Run $run ): bool {
		return strtotime( $run->created . ' UTC' ) < time() - self::LIFETIME;
	}

	/**
	 * Ends the requests that nobody has answered in time, so that the page does not ask anymore.
	 *
	 * @since 7.3.0
	 */
	public static function end_expired(): void {
		foreach ( WP_Run_Store::find( null, array( 'waiting' ), 1000 ) as $row ) {
			$run = new WP_Run( $row );
			if ( self::TYPE === $run->type && self::is_expired( $run ) ) {
				WP_Run_Worker::end_without_answer( $run, __( 'Nobody answered for three days, so it ended. Nothing happened.' ) );
			}
		}
	}
}
