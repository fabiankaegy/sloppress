<?php
/**
 * Who may use which ability.
 *
 * What a person may do in WordPress is the most that anybody gets. This file only takes away from that, for calls that
 * come from an app or an AI. A person who clicks something notices none of it. The levels are:
 *
 * - `person`: what the user may do in WordPress. The ability checks it itself.
 * - `site`: an exception for everyone, such as an ability that is off.
 * - `role`: the choice for the role of the user, or for everyone, or the default.
 * - `app`: the choice for the app.
 *
 * WP_Ability::execute() asks for the answer, so every way to an ability gets it.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

/**
 * The answers, from open to closed.
 *
 * @since 7.3.0
 * @access private
 */
const WP_ABILITY_ACCESS_ANSWERS = array( 'allow', 'ask', 'review', 'off' );

/**
 * The ID in the settings for all apps that have no choice of their own.
 *
 * @since 7.3.0
 * @access private
 */
const WP_ABILITY_OTHER_APPS = '*';

/**
 * The choice when nobody has made one. An app works on its own on what visitors do not see. Any text that it reads can tell
 * it to do something, so a person agrees before anything else.
 *
 * @since 7.3.0
 * @access private
 */
const WP_ABILITY_DEFAULT_CHOICE = 'draft';

/**
 * The ID in the settings for the AI features of the site, which are no connected app.
 *
 * @since 7.3.0
 * @access private
 */
const WP_ABILITY_SITE_AI = 'site-ai';

/**
 * Runs something for an app or an AI, so that the limits for these count for every ability that it uses.
 *
 * Whoever lets a model decide what to do has to use this:
 *
 *     $result = wp_run_as_ability_caller( array( 'type' => 'ai' ), fn() => $ability->execute( $input ) );
 *
 * Callers add up. Inside of an app, nothing can become a person again.
 *
 * Work that goes on in another request stores wp_get_ability_callers(), and runs with this list. Then each app in it still
 * has to be connected. An empty list does not mean a person: a record that is damaged or gone often reads like that, and it
 * must not become all rights of the user. So nothing is allowed then. Whoever stores work that a person started has to store
 * that on its own, and does not call this function.
 *
 * @since 7.3.0
 *
 * @param array    $caller {
 *     Who asks for it, or a list of these.
 *
 *     @type string $type 'app' for something that is connected from outside, or 'ai' for a model that this site runs.
 *     @type string $id   Optional. What identifies the app, so that it can have settings of its own.
 *     @type string $name Optional. The name of the app, for people.
 * }
 * @param callable $callback What to run.
 * @return mixed What the callback returns.
 */
function wp_run_as_ability_caller( array $caller, callable $callback ) {
	global $wp_ability_callers;

	$before  = $wp_ability_callers;
	$callers = array_map( static fn( $caller ) => (array) $caller + array( 'type' => 'app' ), array_is_list( $caller ) ? $caller : array( $caller ) );
	if ( array_is_list( $caller ) ) {
		if ( ! $callers || array_any( $callers, '_wp_is_ability_caller_unknown' ) ) {
			// Nobody can find out if this app is still connected.
			$callers[] = array(
				'type'     => 'app',
				'is_ended' => true,
			);
		}
	}
	// Also who sent the request, because something inside can go on with the access token of another app.
	$request            = $before ? null : _wp_get_ability_caller_of_request();
	$wp_ability_callers = array_merge( $request ? array( $request ) : (array) $before, $callers );
	try {
		return $callback();
	} finally {
		$wp_ability_callers = $before;
	}
}

/**
 * Whether nobody can find out later if an app is still connected, because WordPress does not know how it logs in.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $caller Who asks.
 * @return bool Whether that is so.
 */
function _wp_is_ability_caller_unknown( array $caller ): bool {
	return 'ai' !== $caller['type'] && empty( $caller['claims'] ) && empty( $caller['password'] );
}

/**
 * Returns what somebody has chosen by now for work that goes on in another request.
 *
 * It is only about the choice: runs know themselves if an app is still connected.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $name    Name of the ability.
 * @param string[] $groups  Groups of what it changes.
 * @param string[] $effects What it does. See WP_Ability::get_effects().
 * @return string 'allow', 'ask', 'review' or 'off'.
 */
function _wp_get_ability_access_of_work( string $name, array $groups, array $effects ): string {
	$callers = wp_get_ability_callers();
	$known   = array_values( array_filter( $callers, static fn( $caller ) => empty( $caller['is_ended'] ) ) );
	return _wp_get_ability_limit(
		wp_get_ability( $name ),
		null,
		array(
			'callers' => $known ? $known : $callers,
			'group'   => $groups,
			'effects' => $effects,
		)
	)['access'];
}

/**
 * Returns for whom abilities run now.
 *
 * A request to the REST API counts as an app, unless its user comes from the login cookie. A cookie only counts there
 * together with its nonce. So a kind of login that WordPress does not know has the limits, too.
 *
 * @since 7.3.0
 *
 * @return array[] The callers, from the outside to the inside. See wp_run_as_ability_caller(). Empty for a person.
 */
function wp_get_ability_callers(): array {
	global $wp_ability_callers;

	$callers = (array) $wp_ability_callers;
	$request = _wp_get_ability_caller_of_request();
	if ( $request && ! in_array( $request, $callers, true ) ) {
		array_unshift( $callers, $request );
	}
	if ( isset( $_SERVER['HTTP_X_WP_ABILITY_CALLER'] ) ) {
		// JavaScript that acts for a model says so. It can only take away from what the person can do.
		$callers[] = array( 'type' => 'ai' );
	}
	return $callers;
}

/**
 * Returns the app of an access token.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $claims What is known about the token.
 * @return array The app. Tokens of another authorization server may not say which one it is.
 */
function _wp_get_ability_caller_of_token( array $claims ): array {
	return array(
		'type'   => 'app',
		'id'     => $claims['client'] ?? '',
		'name'   => $claims['client_name'] ?? '',
		'claims' => $claims,
	);
}

/**
 * Returns the app that sent the current request.
 *
 * @since 7.3.0
 * @access private
 *
 * @global mixed $wp_rest_auth_cookie Whether the user of the request comes from the login cookie.
 *
 * @return array|null The app, or null when it is a person or code of the site.
 */
function _wp_get_ability_caller_of_request(): ?array {
	global $wp_rest_auth_cookie;

	$caller = null;
	$claims = wp_get_current_access_token();
	$uuid   = rest_get_authenticated_app_password();
	if ( $claims ) {
		$caller = _wp_get_ability_caller_of_token( $claims );
	} elseif ( $uuid ) {
		$password = WP_Application_Passwords::get_user_application_password( get_current_user_id(), $uuid );
		$caller   = array(
			'type'     => 'app',
			// Not its `app_id`: each app can say that it has the one of another app.
			'id'       => $uuid,
			'name'     => $password['name'] ?? '',
			'password' => $uuid,
		);
	} elseif ( wp_is_serving_rest_request() && true !== $wp_rest_auth_cookie ) {
		$caller = array( 'type' => 'app' );
	}

	/**
	 * Filters the app that sent the current request.
	 *
	 * Something that logs in an app in its own way uses this to say which one it is.
	 *
	 * @since 7.3.0
	 *
	 * @param array|null $caller The app, or null for a person. See wp_run_as_ability_caller().
	 */
	$filtered = apply_filters( 'wp_ability_request_caller', $caller );
	return is_array( $filtered ) && isset( $filtered['type'] ) ? $filtered : $caller;
}

/**
 * Says whether the current user, through the current app, may use an ability.
 *
 * @since 7.3.0
 *
 * @param WP_Ability $ability The ability.
 * @param mixed      $input   Optional. The input, prepared by WP_Ability::prepare_input(). Without it, the answer is for
 *                            the least that the ability does.
 * @return array {
 *     The answer.
 *
 *     @type string $access 'allow', 'ask' when the person has to agree first, 'review' when a person has to publish
 *                          the change, or 'off'.
 *     @type string $level  The level that decided: 'person', 'site', 'role', 'app', or 'code' for a filter.
 *     @type string $reason Why, as a sentence. An empty string when it is allowed.
 * }
 */
function wp_get_ability_access( WP_Ability $ability, $input = null ): array {
	$permission = $ability->check_permissions( $input );
	if ( is_wp_error( $permission ) && 'ability_not_allowed' === $permission->get_error_code() ) {
		return array_intersect_key( $permission->get_error_data(), array_flip( array( 'access', 'level' ) ) ) + array( 'reason' => $permission->get_error_message() );
	}
	if ( true !== $permission ) {
		return array(
			'access' => 'off',
			'level'  => is_wp_error( $permission ) && 'insufficient_scope' === $permission->get_error_code() ? 'app' : 'person',
			'reason' => is_wp_error( $permission )
				? $permission->get_error_message()
				/* translators: %s: Name of an ability, such as "Delete Content". */
				: sprintf( __( 'Your account does not have the rights for “%s”.' ), $ability->get_label() ),
		);
	}
	return _wp_get_ability_limit( $ability, $input );
}

/**
 * Returns the limits of an ability for the current user and app. It does not check what the user can do in WordPress.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Ability $ability The ability.
 * @param mixed      $input   Optional. The input.
 * @param array|null $args    Optional. For somebody else: `roles`, `callers`, `effects` and `group`, one or several, and `level` for the
 *                            limits of an app alone. By default, who and what it is now.
 * @return array The answer. See wp_get_ability_access().
 */
function _wp_get_ability_limit( WP_Ability $ability, $input = null, ?array $args = null ): array {
	$callers = $args['callers'] ?? wp_get_ability_callers();
	$result  = array(
		'access' => 'allow',
		'level'  => '',
		'reason' => '',
	);
	if ( ! $callers ) {
		return $result;
	}

	$groups = (array) ( $args['group'] ?? _wp_get_possible_ability_groups( $ability, $input ) );
	if ( count( $groups ) > 1 ) {
		// When nobody runs it yet, one group that allows more is enough to offer it. An input that is about several needs all.
		$ranks = array();
		foreach ( $groups as $group ) {
			$limits[] = _wp_get_ability_limit( $ability, $input, array( 'group' => $group ) + (array) $args );
			$ranks[]  = array_search( end( $limits )['access'], WP_ABILITY_ACCESS_ANSWERS, true );
		}
		return $limits[ array_search( null === $input && ! isset( $args['group'] ) ? min( $ranks ) : max( $ranks ), $ranks, true ) ];
	}

	$settings = wp_get_ability_access_settings();
	$name     = $ability->get_name();
	$group    = $groups[0];
	$effects  = $args['effects'] ?? $ability->get_effects( $input );
	$add      = static function ( string $access, string $level, string $reason ) use ( &$result ): void {
		if ( array_search( $access, WP_ABILITY_ACCESS_ANSWERS, true ) > array_search( $result['access'], WP_ABILITY_ACCESS_ANSWERS, true ) ) {
			$result = compact( 'access', 'level', 'reason' );
		}
	};

	$exception = $settings['everyone']['abilities'][ $name ] ?? 'allow';
	/* translators: %s: Name of an ability, such as "Delete Content". */
	$add( $exception, 'site', sprintf( 'off' === $exception ? __( '“%s” is off for apps and AI on this site.' ) : __( '“%s” has a limit for apps and AI on this site.' ), $ability->get_label() ) );

	$is_app = 'app' === ( $args['level'] ?? '' );
	// Not from wp_get_current_user(): the limits of an access token take the roles out of that object.
	$user   = get_userdata( get_current_user_id() );
	$roles  = $args['roles'] ?? ( $user ? _wp_get_roles_for_ability_limits( $user ) : array() );
	$scopes = array_filter( array_intersect_key( $settings['roles'], array_flip( $roles ) ), static fn( $scope ) => null !== _wp_get_ability_answer( $scope, $name, $group, $effects ) );
	if ( $is_app ) {
		// The role depends on the person who uses the app.
		$scopes = array();
	} elseif ( $scopes ) {
		foreach ( $scopes as $role => $scope ) {
			$role_name = wp_roles()->role_names[ $role ] ?? $role;
			/* translators: %s: Name of a role, such as "Editor". */
			$add( _wp_get_ability_answer( $scope, $name, $group, $effects ), 'role', sprintf( __( 'This is the limit for apps and AI of the role “%s”.' ), translate_user_role( $role_name ) ) );
		}
	} else {
		$answer    = _wp_get_ability_answer( $settings['everyone'], $name, $group, $effects );
		$is_chosen = null !== $answer;
		/*
		 * Code of a plugin from before there were questions: it runs an ability that says nothing about itself, for a model,
		 * and nobody there could ask. It goes on as before, until somebody makes a choice. An agent of WordPress can ask.
		 */
		$is_from_before = ! $ability->declares_effects() && array_all( $callers, static fn( $caller ) => 'ai' === $caller['type'] && false === ( $caller['can_ask'] ?? null ) );
		if ( ! $is_chosen && ( $is_from_before || ( ! isset( $args['effects'] ) && _wp_is_update_without_change( $ability, $input ) ) ) ) {
			$answer = 'allow';
		} elseif ( ! $is_chosen ) {
			$answer = _wp_get_ability_answer( array( 'groups' => array( $group => WP_ABILITY_DEFAULT_CHOICE ) ), $name, $group, $effects );
		}
		$add( $answer, 'role', $is_chosen ? __( 'This is the limit for apps and AI of everyone on this site.' ) : __( 'This is the default for apps and AI on this site.' ) );
	}

	foreach ( $callers as $caller ) {
		if ( ! _wp_is_ability_caller_connected( $caller ) ) {
			$add( 'off', 'app', __( 'The connection of this app has ended.' ) );
		}
		if ( 'ai' === $caller['type'] ) {
			$answer = _wp_get_ability_answer( $settings['apps'][ WP_ABILITY_SITE_AI ] ?? array(), $name, $group, $effects );
		} else {
			// An app can come back with a new ID, so a limit for one app alone is easy to get around.
			// These two mean something else.
			$id     = in_array( $caller['id'] ?? '', array( WP_ABILITY_SITE_AI, WP_ABILITY_OTHER_APPS ), true ) ? '' : ( $caller['id'] ?? '' );
			$answer = _wp_get_ability_answer( $settings['apps'][ $id ] ?? array(), $name, $group, $effects )
				?? _wp_get_ability_answer( $settings['apps'][ WP_ABILITY_OTHER_APPS ] ?? array(), $name, $group, $effects );
		}
		if ( null !== $answer ) {
			/* translators: %s: Name of an app. */
			$add( $answer, 'app', 'ai' === $caller['type'] ? __( 'This is the limit for the AI features of this site.' ) : sprintf( __( 'This is the limit for the app “%s”.' ), _wp_get_ability_caller_name( $caller ) ) );
		}
	}

	if ( in_array( 'always', $effects, true ) ) {
		$add( 'ask', 'code', __( 'A person always decides about this. No setting changes that.' ) );
	}

	/**
	 * Filters whether an app or an AI may use an ability. This can only take away.
	 *
	 * @since 7.3.0
	 *
	 * @param array      $result  The answer. See wp_get_ability_access().
	 * @param WP_Ability $ability The ability.
	 * @param mixed      $input   The input. Null when nobody runs the ability yet.
	 * @param array[]    $callers The callers. See wp_run_as_ability_caller().
	 */
	$filtered = apply_filters( 'wp_ability_access', $result, $ability, $input, $callers );
	if ( is_array( $filtered ) && in_array( $filtered['access'] ?? null, WP_ABILITY_ACCESS_ANSWERS, true ) ) {
		$add( $filtered['access'], 'code', (string) ( $filtered['reason'] ?? '' ) );
	} else {
		$add( 'off', 'code', '' );
	}
	return $result;
}

/**
 * Checks if a model sends what is there already, in a post that visitors see. Then there is nothing to agree to.
 *
 * It still saves the post, so this only counts where nobody has chosen a limit.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Ability $ability The ability.
 * @param mixed      $input   The input.
 * @return bool Whether nothing changes.
 */
function _wp_is_update_without_change( WP_Ability $ability, $input ): bool {
	$id = is_array( $input ) ? ( $input['where']['id'] ?? 0 ) : 0;
	// For these, needs_person() is only false when nothing changes.
	return 'core/content-update' === $ability->get_name() && is_numeric( $id ) && $id > 0
		&& is_post_publicly_viewable( (int) $id ) && ! $ability->needs_person( $input );
}

/**
 * Returns the answer of one part of the settings.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array    $scope   The settings of a role, an app or everyone.
 * @param string   $name    The name of the ability.
 * @param string   $group   The group of the ability.
 * @param string[] $effects What the ability does.
 * @return string|null The answer, or null when these settings say nothing about the ability.
 */
function _wp_get_ability_answer( array $scope, string $name, string $group, array $effects ): ?string {
	if ( isset( $scope['abilities'][ $name ] ) ) {
		return $scope['abilities'][ $name ];
	}
	$answers = wp_get_ability_access_choices()[ $scope['groups'][ $group ] ?? '' ]['answers'] ?? null;
	if ( null === $answers ) {
		return null;
	}
	$ranks = array_map( static fn( $effect ) => array_search( $answers[ $effect ], WP_ABILITY_ACCESS_ANSWERS, true ), $effects );
	return WP_ABILITY_ACCESS_ANSWERS[ max( $ranks ) ];
}

/**
 * Checks if an app is still connected. Work that goes on in another request can outlive its connection.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $caller The app.
 * @return bool Whether it is.
 */
function _wp_is_ability_caller_connected( array $caller ): bool {
	if ( ! empty( $caller['is_ended'] ) ) {
		return false;
	}
	$claims = $caller['claims'] ?? null;
	if ( null !== $claims && wp_get_current_access_token() !== $claims ) {
		// It checks everything: the user, the server, the resource, and the switch for all apps.
		$user_id = is_array( $claims ) ? (int) ( $claims['user_id'] ?? 0 ) : 0;
		if ( get_current_user_id() !== $user_id || true !== wp_run_with_access_token( $claims, '__return_true' ) ) {
			return false;
		}
	}
	$is_connected = empty( $caller['password'] )
		|| rest_get_authenticated_app_password() === $caller['password']
		|| null !== WP_Application_Passwords::get_user_application_password( get_current_user_id(), $caller['password'] );

	/**
	 * Filters whether an app is still connected. This can only end a connection.
	 *
	 * @since 7.3.0
	 *
	 * @param bool  $is_connected Whether it is.
	 * @param array $caller       The app. See wp_run_as_ability_caller().
	 */
	return $is_connected && apply_filters( 'wp_is_ability_caller_connected', true, $caller );
}

/**
 * Returns the name of an app or an AI, for people. The name comes from outside.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $caller The app.
 * @return string The name.
 */
function _wp_get_ability_caller_name( array $caller ): string {
	$name = wp_html_excerpt( sanitize_text_field( $caller['name'] ?? '' ), 60, '…' );
	if ( '' !== $name ) {
		return $name;
	}
	return 'ai' === $caller['type'] ? __( 'AI' ) : __( 'Unknown app' );
}

/**
 * Returns the choices that a group of abilities can have, from closed to open.
 *
 * Each has an answer for what an ability does. An ability can do several of these, and the strictest answer counts:
 *
 * - `read`: it changes nothing.
 * - `change`: it changes something that visitors do not see, such as a draft.
 * - `live`: visitors see the change right away.
 * - `delete`: nobody can take it back.
 * - `person`: a person has to decide about it, see WP_Ability::needs_person(). Only the most open choice goes over that.
 * - `always`: no choice goes over that, see WP_Ability::always_needs_person().
 *
 * @since 7.3.0
 *
 * @return array[] The choices by name, each with a `label`, a `hint` and `answers`.
 */
function wp_get_ability_access_choices(): array {
	$get = static fn( string $label, string $read, string $change, string $live, string $delete, string $person = 'ask', string $hint = '' ): array => array(
		'label'   => $label,
		'hint'    => $hint,
		'answers' => compact( 'read', 'change', 'live', 'delete', 'person' ) + array( 'always' => 'off' === $person ? 'off' : 'ask' ),
	);
	return array(
		'off'    => $get( __( 'Nothing' ), 'off', 'off', 'off', 'off', 'off' ),
		'read'   => $get( __( 'Only read' ), 'allow', 'off', 'off', 'off' ),
		'ask'    => $get( __( 'Ask before each change' ), 'allow', 'ask', 'ask', 'ask' ),
		'review' => $get( __( 'Change drafts, nothing that visitors see' ), 'allow', 'allow', 'review', 'review' ),
		'draft'  => $get( __( 'Make changes, ask before visitors see them' ), 'allow', 'allow', 'ask', 'ask', 'ask', __( 'Also before deleting, and for users, settings and other sites.' ) ),
		'all'    => $get( __( 'Everything without asking, except for users and deleting for good' ), 'allow', 'allow', 'allow', 'allow', 'allow' ),
	);
}

/**
 * Returns the groups of abilities that have one choice each.
 *
 * @since 7.3.0
 *
 * @return string[] The labels, by name.
 */
function wp_get_ability_groups(): array {
	return array(
		'content'  => __( 'Content' ),
		'media'    => __( 'Media' ),
		'design'   => __( 'Design' ),
		'users'    => __( 'Users' ),
		'settings' => __( 'Settings' ),
		'plugins'  => __( 'Added by plugins' ),
	);
}

/**
 * Returns the group of an ability.
 *
 * @since 7.3.0
 *
 * @param WP_Ability $ability The ability.
 * @param mixed      $input   Optional. The input. The same ability can change a page, or a template.
 * @return string The name of the group. Without the input, the one that it is listed in.
 */
function wp_get_ability_group( WP_Ability $ability, $input = null ): string {
	return _wp_get_ability_groups_of_input( $ability, $input )[0];
}

/**
 * Returns the groups that an ability belongs to with an input. There are several when one call changes different things,
 * such as a page and a template. Then the strictest limit counts.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Ability $ability The ability.
 * @param mixed      $input   The input.
 * @return string[] The names of the groups, at least one.
 */
function _wp_get_ability_groups_of_input( WP_Ability $ability, $input ): array {
	$group = $ability->get_access()['group'] ?? '';
	if ( is_callable( $group ) ) {
		$group = $group( $input );
	}
	$known = array_values( array_intersect( array_keys( wp_get_ability_groups() ), (array) $group ) );
	if ( $known ) {
		return $known;
	}
	$groups = array(
		'content' => 'content',
		'user'    => 'users',
		'site'    => 'settings',
	);
	return array( $groups[ $ability->get_category() ] ?? 'plugins' );
}

/**
 * Returns the groups that an ability can belong to.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Ability $ability The ability.
 * @param mixed      $input   Optional. The input. With it, these are the ones that it is about.
 * @return string[] The names of the groups.
 */
function _wp_get_possible_ability_groups( WP_Ability $ability, $input = null ): array {
	$capabilities = $ability->get_access()['capabilities'] ?? array();
	return null === $input && $capabilities && ! array_is_list( $capabilities )
		? array_keys( $capabilities )
		: _wp_get_ability_groups_of_input( $ability, $input );
}

/**
 * Returns the cases in which an ability does something different.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Ability $ability The ability.
 * @return array[] The cases, each with a `label`, which is empty for the only one, the `effects` and the `group`.
 */
function _wp_get_ability_cases( WP_Ability $ability ): array {
	$effects = $ability->get_effects();
	$live    = array_values( array_merge( array_diff( $effects, array( 'read', 'change', 'live' ) ), array( 'live' ) ) );
	$group   = wp_get_ability_group( $ability );
	$others  = array_diff( _wp_get_possible_ability_groups( $ability ), array( $group ) );
	$cases   = array(
		array(
			'label'   => $others ? wp_get_ability_groups()[ $group ] : '',
			'effects' => $effects,
			'group'   => $group,
		),
	);
	if ( is_callable( $ability->get_access()['effects'] ?? null ) ) {
		$cases[0]['label'] = __( 'A draft' );
		$cases[]           = array(
			'label'   => __( 'Something that visitors see' ),
			'effects' => $live,
			'group'   => $group,
		);
	}
	foreach ( $others as $other ) {
		$cases[] = array(
			'label'   => wp_get_ability_groups()[ $other ] ?? $other,
			'effects' => array( 'read' ) === $effects ? $effects : $live,
			'group'   => $other,
		);
	}
	return $cases;
}

/**
 * Checks if somebody can use an ability at all. For a single item, only the ability knows.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_User    $user    The user.
 * @param WP_Ability $ability The ability.
 * @param string     $group   The group that it is used for.
 * @return bool Whether the user can. True for an ability that does not say which rights it needs.
 */
function _wp_can_use_ability( WP_User $user, WP_Ability $ability, string $group ): bool {
	foreach ( $ability->get_required_capabilities() as $capability ) {
		if ( ! $user->has_cap( $capability ) ) {
			return false;
		}
	}
	$capabilities = _wp_get_ability_capabilities( $ability, $group );
	return ! $capabilities || (bool) array_filter( $capabilities, array( $user, 'has_cap' ) );
}

/**
 * Returns the roles whose limits count for the apps of somebody. The administrator of a network has none on some sites.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_User $user The user.
 * @return string[] The roles.
 */
function _wp_get_roles_for_ability_limits( WP_User $user ): array {
	return ! $user->roles && is_multisite() && is_super_admin( $user->ID ) ? array( 'administrator' ) : array_values( $user->roles );
}

/**
 * Returns somebody who has the rights of a user, with only what the scopes of an access token leave.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_User  $user   The user.
 * @param string[] $scopes The scopes.
 * @return WP_User Somebody for _wp_can_use_ability().
 */
function _wp_get_user_with_scopes( WP_User $user, array $scopes ): WP_User {
	if ( is_multisite() && is_super_admin( $user->ID ) ) {
		// They can do everything that WordPress does not forbid, and some of that only because of who they are.
		return new class( $user->ID, $scopes ) extends WP_User {
			/**
			 * @param int      $id     The ID of the user.
			 * @param string[] $scopes The scopes.
			 */
			public function __construct( private int $id, private array $scopes ) {}

			/**
			 * @param string $cap     The capability.
			 * @param mixed  ...$args Optional. What it is about.
			 */
			public function has_cap( $cap, ...$args ) {
				$caps = array_fill_keys( map_meta_cap( $cap, $this->id, ...$args ), true );
				return ! isset( $caps['do_not_allow'] ) && ! array_diff_key( $caps, WP_Access_Token_Guard::get_capabilities_with_scopes( $caps, $this->scopes ) );
			}
		};
	}

	$person          = new WP_User();
	$person->ID      = $user->ID;
	$person->roles   = $user->roles;
	$person->allcaps = WP_Access_Token_Guard::get_capabilities_with_scopes( $user->allcaps, $scopes );
	return $person;
}

/**
 * Returns the capabilities of which somebody needs at least one.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Ability $ability The ability.
 * @param string     $group   The group that it is used for.
 * @return string[] The capabilities.
 */
function _wp_get_ability_capabilities( WP_Ability $ability, string $group ): array {
	$capabilities = $ability->get_access()['capabilities'] ?? array();
	return array_is_list( $capabilities ) ? $capabilities : ( $capabilities[ $group ] ?? array() );
}

/**
 * Returns the name of the plugin that an ability is from.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Ability $ability The ability.
 * @return string The name. When there is no plugin with the prefix of the ability, this is the prefix.
 */
function _wp_get_plugin_name_of_ability( WP_Ability $ability ): string {
	static $names = null;

	if ( null === $names ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$names = array();
		foreach ( get_plugins() as $file => $plugin ) {
			$names[ str_contains( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' ) ] = $plugin['Name'];
		}
	}
	$prefix = strstr( $ability->get_name(), '/', true );
	return wp_strip_all_tags( $names[ $prefix ] ?? ucfirst( str_replace( '-', ' ', $prefix ) ) );
}

/**
 * Says in a few words what an app can do for somebody: the rights of the person, the scopes and the limits together.
 *
 * It comes from the same rules that decide when the app does something. A single post can still have other rights.
 *
 * @since 7.3.0
 *
 * @param WP_User  $user   The person.
 * @param array    $caller The app: `type`, and its `id` and `name`. See wp_run_as_ability_caller().
 * @param string[] $scopes Optional. What its access token allows. By default, everything that the person can do.
 * @return array {
 *     What it can do.
 *
 *     @type string[] $can     What it does on its own, such as "Read content".
 *     @type string[] $asks    What a person has to agree to first.
 *     @type string[] $reasons Which limits of the site take something away, as sentences.
 *     @type string   $level   The most that it does with content, also with a single ability: `live` when it changes or deletes
 *                             what visitors see without a question, `draft` when it asks before that, `review` when it only
 *                             changes drafts, `ask` when each change needs a yes, `read`, or `none`.
 * }
 */
function wp_get_app_access_summary( WP_User $user, array $caller, array $scopes = array( 'read', 'write', 'manage' ) ): array {
	$words = array(
		'content'  => array(
			'read'   => __( 'Read content' ),
			'change' => __( 'Edit drafts' ),
			'live'   => __( 'Change what visitors see' ),
			'delete' => __( 'Delete content' ),
		),
		'media'    => array( 'change' => __( 'Change media' ) ),
		'design'   => array( 'change' => __( 'Change the design' ) ),
		'users'    => array(
			'read'   => __( 'See users' ),
			'change' => __( 'Change users' ),
		),
		'settings' => array( 'change' => __( 'Change settings' ) ),
		'plugins'  => array( 'change' => 'plugins' ),
	);

	$person  = _wp_get_user_with_scopes( $user, $scopes );
	$answers = array();
	$content = array();
	$plugins = array();
	$reasons = array();
	foreach ( wp_get_abilities() as $ability ) {
		foreach ( _wp_get_ability_cases( $ability ) as $case ) {
			$effects = $case['effects'];
			$group   = $case['group'];
			$is_read = array( 'read' ) === $effects;
			// What everybody can change is only about their own account.
			$is_own_account = ! $is_read && array( 'exist' ) === _wp_get_ability_capabilities( $ability, $group );
			if ( $is_own_account || ( ! $is_read && ! in_array( 'write', $scopes, true ) ) || ! _wp_can_use_ability( $person, $ability, $group ) ) {
				continue;
			}
			$limit = _wp_get_ability_limit(
				$ability,
				null,
				array(
					'roles'   => _wp_get_roles_for_ability_limits( $user ),
					'callers' => array( array_intersect_key( $caller, array_flip( array( 'type', 'id', 'name' ) ) ) ),
					'effects' => $effects,
					'group'   => $group,
				)
			);
			if ( in_array( $limit['access'], array( 'review', 'off' ), true ) ) {
				$reasons[] = $limit['reason'];
				continue;
			}
			$kind = $is_read ? 'read' : ( in_array( 'delete', $effects, true ) ? 'delete' : ( in_array( 'live', $effects, true ) ? 'live' : 'change' ) );
			$word = $words[ $group ][ $kind ] ?? ( $is_read ? null : $words[ $group ]['change'] );
			if ( 'plugins' === $word ) {
				$plugins[ $limit['access'] ][] = _wp_get_plugin_name_of_ability( $ability );
				continue;
			}
			if ( $word ) {
				$answers[ $word ][] = $limit['access'];
			}
			if ( 'content' === $group ) {
				$content[ $kind ][] = $limit['access'];
			}
		}
	}

	// Also when only an exception for one ability goes without a question.
	$is_free = static fn( string $kind ): bool => in_array( 'allow', $content[ $kind ] ?? array(), true );
	$level   = 'none';
	if ( $is_free( 'live' ) || $is_free( 'delete' ) ) {
		$level = 'live';
	} elseif ( $is_free( 'change' ) ) {
		$level = isset( $content['live'] ) ? 'draft' : 'review';
	} elseif ( array_diff_key( $content, array( 'read' => 1 ) ) ) {
		$level = 'ask';
	} elseif ( $content ) {
		$level = 'read';
	}

	$summary = array(
		'level'   => $level,
		'can'     => array(),
		'asks'    => array(),
		'reasons' => array_values( array_unique( array_filter( $reasons ) ) ),
	);
	// In the order of the words.
	foreach ( array_merge( ...array_map( 'array_values', array_values( $words ) ) ) as $word ) {
		if ( isset( $answers[ $word ] ) ) {
			$summary[ in_array( 'ask', $answers[ $word ], true ) ? 'asks' : 'can' ][] = $word;
		}
	}
	foreach ( $plugins as $answer => $names ) {
		$names = array_values( array_unique( $names ) );
		$summary[ 'ask' === $answer ? 'asks' : 'can' ][] = count( $names ) > 2
			/* translators: %s: Number of plugins. */
			? sprintf( __( 'Use %s plugins' ), number_format_i18n( count( $names ) ) )
			/* translators: %s: Names of plugins. */
			: sprintf( __( 'Use %s' ), wp_sprintf( '%l', $names ) );
	}
	return $summary;
}

/**
 * Returns what administrators have chosen, without what is the default.
 *
 * The option is not in the REST API and in no ability, so an agent can not change its own limits.
 *
 * @since 7.3.0
 *
 * @return array {
 *     The settings. Each part has `groups`, with a choice by group, and `abilities`, with an answer by ability.
 *
 *     @type array   $everyone For everyone. An exception for an ability here is a limit for all roles.
 *     @type array[] $roles    By role.
 *     @type array[] $apps     By the ID of the app, 'site-ai' for the AI features of the site, and '*' for all other apps. The ID is not a proof: an app can come back with
 *                             a new one. So allow more to a known app, and do not only close single ones.
 * }
 */
function wp_get_ability_access_settings(): array {
	return _wp_sanitize_ability_access_settings( get_option( 'ability_access' ) );
}

/**
 * Saves the choices for a role, an app or everyone.
 *
 * What is stored about abilities, roles and apps that do not exist now stays, because a plugin can come back.
 *
 * @since 7.3.0
 *
 * @param string $scope    'everyone', 'roles' or 'apps'.
 * @param string $id       The role or the ID of the app. An empty string for everyone.
 * @param array  $settings The `groups` and `abilities`. A null takes away one that is there, and what is missing stays.
 * @return array All settings. See wp_get_ability_access_settings().
 */
function wp_update_ability_access_settings( string $scope, string $id, array $settings ): array {
	$all  = wp_get_ability_access_settings();
	$part = 'everyone' === $scope ? $all['everyone'] : ( $all[ $scope ][ $id ] ?? array() );
	foreach ( array( 'groups', 'abilities' ) as $key ) {
		$part[ $key ] = array_merge( $part[ $key ] ?? array(), $settings[ $key ] ?? array() );
	}
	if ( 'everyone' === $scope ) {
		$all['everyone'] = $part;
	} else {
		$all[ $scope ][ $id ] = $part;
	}
	$all = _wp_sanitize_ability_access_settings( $all );
	update_option( 'ability_access', $all, false );
	return $all;
}

/**
 * Removes everything from the settings that is not a choice.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $settings The settings.
 * @return array The settings.
 */
function _wp_sanitize_ability_access_settings( $settings ): array {
	$settings = is_array( $settings ) ? $settings : array();
	$choices  = array_keys( wp_get_ability_access_choices() );
	$clean    = static function ( $part ) use ( $choices ): array {
		$part = is_array( $part ) ? $part : array();
		return array(
			'groups'    => array_filter( (array) ( $part['groups'] ?? array() ), static fn( $choice ) => in_array( $choice, $choices, true ) ),
			'abilities' => array_filter( (array) ( $part['abilities'] ?? array() ), static fn( $answer ) => in_array( $answer, WP_ABILITY_ACCESS_ANSWERS, true ) ),
		);
	};
	$lists    = array( 'everyone' => $clean( $settings['everyone'] ?? array() ) );
	foreach ( array( 'roles', 'apps' ) as $scope ) {
		$lists[ $scope ] = array_filter( array_map( $clean, (array) ( $settings[ $scope ] ?? array() ) ), 'array_filter' );
	}
	return $lists;
}

/**
 * Returns the error for something that an agent may not do.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Ability $ability The ability.
 * @param array      $limit   The answer. See wp_get_ability_access().
 * @param mixed      $input   Optional. The input.
 * @return WP_Error The error. Its message says who can change it, because the agent can not.
 */
function _wp_get_ability_not_allowed_error( WP_Ability $ability, array $limit, $input = null ): WP_Error {
	$groups = null === $input ? array() : _wp_get_ability_groups_of_input( $ability, $input );
	$others = count( $groups ) > 1
		? array_filter( $groups, static fn( $group ) => _wp_get_ability_limit( $ability, $input, array( 'group' => $group ) )['access'] !== $limit['access'] )
		: array();
	/* translators: %s: Name of an ability, such as "Delete Content". */
	$message = 'review' === $limit['access'] ? __( 'Only a person can do this, because visitors would see it right away: “%s”.' ) : __( 'Apps and AI may not do this here: “%s”.' );
	$parts   = array(
		sprintf( $message, $ability->get_label() ),
		$limit['reason'],
		$others
			/* translators: %s: Names of parts of the site, such as "Content". */
			? sprintf( __( 'Nothing changed. This is about several parts of the site, and only this one has no such limit: %s. Send a `type` of it.' ), implode( ', ', array_intersect_key( wp_get_ability_groups(), array_flip( $others ) ) ) )
			: __( 'Nothing changed. Do not try again.' ),
		current_user_can( 'manage_options' )
			/* translators: %s: URL. */
			? sprintf( __( 'You can change the limit at %s.' ), wp_get_connections_url( array( 'open' => 'everyone' ) ) )
			: __( 'An administrator of the site can change the limit.' ),
	);
	return new WP_Error(
		'ability_not_allowed',
		implode( ' ', array_filter( $parts ) ),
		array(
			'status' => 403,
			'access' => $limit['access'],
			'level'  => $limit['level'],
		)
	);
}

/**
 * Asks the person before an agent does something.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Ability $ability The ability.
 * @param mixed      $input   The prepared input.
 * @return array|WP_Error What wp_ask_person() returns.
 */
function _wp_ask_before_ability( WP_Ability $ability, $input ) {
	$callers = wp_get_ability_callers();
	$subject = $ability->get_subject( $input );
	if ( is_wp_error( $subject['question'] ?? null ) ) {
		// The ability knows already that this can not happen.
		return $subject['question'];
	}
	if ( is_array( $subject['question'] ?? null ) && ! empty( $subject['question']['key'] ) && ! empty( $subject['question']['message'] ) ) {
		return wp_ask_person( $subject['question'] );
	}
	// Nobody should agree to something that can not happen.
	$is_checked = in_array( $ability->get_name(), WP_Ability_Content_Check::ABILITIES, true );
	$error      = $is_checked ? WP_Ability_Content_Check::get( $ability->get_name(), $input )->get_error() : null;
	if ( $error ) {
		return $error;
	}

	/*
	 * Someone who agreed to a change of a page does not want to agree to the next ten. An agent of this site remembers that for
	 * its task. An app from outside brings the answer itself, so there it only counts for what the person has seen.
	 */
	$is_own = array_all( $callers, static fn( $caller ) => 'ai' === $caller['type'] );
	$scope  = $is_own ? $ability->get_approval_scope( $input ) : null;
	// What gives power over the site or can not come back needs a question that everybody understands.
	$details  = $ability->always_needs_person( $input ) ? WP_Ability_Question::get( $ability, $input ) : null;
	$sentence = $details ? WP_Ability_Question::get_sentence( $details ) : $ability->describe( $input );
	$who      = array_map( static fn( $caller ) => array( $caller['type'], $caller['id'] ?? '' ), $callers );
	if ( empty( $callers[0]['name'] ) ) {
		$asker = 'ai' === $callers[0]['type'] ? __( 'The assistant asks:' ) : __( 'An app asks:' );
	} else {
		// The app chose its name, so it is in quotes.
		$name = _wp_quote_for_question( _wp_get_ability_caller_name( $callers[0] ) );
		/* translators: %s: Name, in quotes. */
		$asker = sprintf( 'ai' === $callers[0]['type'] ? __( '%s asks:' ) : __( 'The app %s asks:' ), $name );
	}
	return wp_ask_person(
		array(
			// The answer only counts for the app that asked, the same input, and what the item was when the person saw the question.
			'key'       => $scope ? "ability-scope-$scope" : 'ability-' . md5( (string) wp_json_encode( array( $ability->get_name(), get_current_user_id(), $who, $input, $subject, $sentence ) ) ),
			'message'   => "$asker $sentence",
			'asker'     => $asker,
			'sentence'  => $sentence,
			'parts'     => $details ?? $ability->get_question_parts( $input ),
			'note'      => $scope ? __( 'It can then change this again without asking, until this request ends.' ) : '',
			'can_group' => $ability->can_group_question( $input ),
			'button'    => $ability->get_button( $input ),
			'subject'   => WP_Ability_Approval::get_subject( $ability, $input ),
			'url'       => $subject['url'],
			'hint'      => $subject['url']
				/* translators: %s: URL. */
				? sprintf( __( 'A person can do it at %s instead. Give them this link.' ), $subject['url'] )
				: __( 'A person can do it in the admin of the site instead. Tell them what to do.' ),
		)
	);
}

/**
 * Adds what the abilities of WordPress do, and which rights they are about.
 *
 * It is one list, and not in the files of the abilities, so that it can be read and compared.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array  $args The arguments of the ability.
 * @param string $name The name of the ability.
 * @return array The arguments.
 */
function _wp_add_core_ability_access( array $args, string $name ): array {
	if ( ! str_starts_with( $name, 'core/' ) || isset( $args['access'] ) ) {
		return $args;
	}
	$get_caps   = static function ( array $objects, array $names ): array {
		$caps = array();
		foreach ( $objects as $object ) {
			foreach ( $names as $cap ) {
				$caps[] = $object->cap->$cap ?? null;
			}
		}
		return array_values( array_unique( array_filter( $caps, 'is_string' ) ) );
	};
	$post_types = get_post_types( array( 'show_in_abilities' => true ), 'objects' );
	$taxonomies = get_taxonomies( array( 'show_in_abilities' => true ), 'objects' );
	$is_live    = static fn( $status ): bool => is_string( $status ) && ( in_array( $status, array( 'future', 'inherit' ), true ) || ( get_post_status_object( $status )->public ?? false ) );
	$get_value  = static fn( $input, string $part, string $key ) => ( (array) ( ( (array) $input )[ $part ] ?? array() ) )[ $key ] ?? null;
	$get_id     = static fn( $input ): int => is_numeric( $get_value( $input, 'where', 'id' ) ) ? (int) $get_value( $input, 'where', 'id' ) : 0;
	// Zero would be the global post.
	$get_post = static fn( $input ) => $get_id( $input ) ? get_post( $get_id( $input ) ) : null;
	// Visitors see these right away. Some are only files of the theme, and have no post.
	$design_types = array( 'wp_block', 'wp_global_styles', 'wp_navigation', 'wp_template', 'wp_template_part' );
	$is_design    = static fn( $input ): bool => in_array( $get_value( $input, 'where', 'type' ) ?? $get_value( $input, 'data', 'type' ), $design_types, true );
	$get_group    = static fn( $input ): string => $is_design( $input ) ? 'design' : 'content';
	// Without a type, it looks through all of them.
	$get_groups  = static fn( $input ): array => null === $get_value( $input, 'where', 'type' ) ? array( 'content', 'design' ) : array( $get_group( $input ) );
	$change_post = static fn( $input ): array => $is_design( $input ) || ( $get_post( $input ) && $is_live( $get_post( $input )->post_status ) ) || $is_live( $get_value( $input, 'data', 'status' ) ) ? array( 'live' ) : array( 'change' );
	// Where a person can do the same. An answer only counts for the version that the person saw.
	$post_subject  = static function ( $input ) use ( $get_post, $get_value, $is_design ): array {
		$post = $is_design( $input ) ? WP_Abilities_Content_Blocks::get_post( (array) $input ) : $get_post( $input );
		if ( ! $post ) {
			return array();
		}
		if ( $post->ID ) {
			return array(
				'url'     => (string) get_edit_post_link( $post, 'raw' ),
				'version' => $post->post_modified_gmt,
			);
		}
		// Only a file of the theme.
		return array(
			'url'     => add_query_arg(
				array(
					'post_type' => $post->post_type,
					'template'  => rawurlencode( (string) $get_value( $input, 'where', 'id' ) ),
					'action'    => 'edit',
				),
				admin_url( 'post.php' )
			),
			'version' => md5( $post->post_content ),
		);
	};
	$term_subject  = static fn( $input ): array => array( 'url' => (string) get_edit_term_link( $get_id( $input ) ) );
	$user_subject  = static fn(): array => array( 'url' => admin_url( 'users.php' ) );
	$media_subject = static fn(): array => array( 'url' => admin_url( 'upload.php' ) );
	// Visitors see a new featured image right away.
	$change_media = static function ( $input ) use ( $is_live ): array {
		$input = (array) json_decode( (string) wp_json_encode( $input ), true );
		$posts = array_merge( ...array_map( static fn( $item ) => (array) ( ( (array) $item )['featured_image_for'] ?? array() ), array( $input, ...array_values( (array) ( $input['items'] ?? array() ) ) ) ) );
		return array_any( array_filter( $posts, 'is_numeric' ), static fn( $id ) => $id > 0 && $is_live( get_post_status( (int) $id ) ) ) ? array( 'live' ) : array( 'change' );
	};
	$edit_posts   = $get_caps( $post_types, array( 'edit_posts' ) );
	$block_caps   = array(
		'content' => $edit_posts,
		'design'  => array( 'edit_theme_options', 'edit_others_posts' ),
	);
	$everyone     = array( 'exist' );
	$abilities    = array(
		'core/get-site-info'         => array(),
		'core/get-environment-info'  => array(),
		'core/settings-get'          => array(),
		// Settings have no revisions.
		'core/settings-update'       => array( 'effects' => array( 'live', 'delete' ) ),
		'core/get-user-info'         => array( 'capabilities' => $everyone ),
		'core/users-query'           => array( 'capabilities' => $everyone ),
		'core/user-create'           => array( 'effects' => array( 'change' ) ),
		'core/user-update'           => array(
			'capabilities' => $everyone,
			'effects'      => array( 'change' ),
			'subject'      => $user_subject,
		),
		'core/user-delete'           => array(
			'effects' => array( 'delete' ),
			'subject' => $user_subject,
		),
		'core/content-query'         => array(
			'group'        => $get_group,
			'capabilities' => $everyone,
		),
		'core/content-create'        => array(
			'group'        => $get_group,
			'capabilities' => $get_caps( $post_types, array( 'create_posts' ) ),
			'effects'      => $change_post,
		),
		'core/content-update'        => array(
			'group'        => $get_group,
			'capabilities' => $edit_posts,
			'effects'      => $change_post,
			'subject'      => $post_subject,
		),
		'core/run-get'               => array( 'capabilities' => $everyone ),
		'core/content-preview'       => array( 'capabilities' => $edit_posts ),
		'core/content-preview-page'  => array( 'capabilities' => $edit_posts ),
		'core/content-update-many'   => array(
			'capabilities' => $edit_posts,
			'effects'      => static fn( $input ): array => null !== $get_value( $input, 'data', 'status' ) || array_any( array_filter( (array) $get_value( $input, 'where', 'ids' ), 'is_numeric' ), static fn( $id ) => $id > 0 && $is_live( get_post_status( (int) $id ) ) ) ? array( 'live' ) : array( 'change' ),
			// It asks for all of them together, so nobody asks for it a second time.
			'subject'      => static function ( $input ): array {
				$question = is_array( $input ) ? WP_Abilities_Content_Many::get_question_before( $input ) : null;
				return is_array( $question ) ? array( 'question' => $question ) : array();
			},
		),
		// It publishes, and the person has agreed in the view already. A rule that nobody publishes still counts.
		'core/content-approve'       => array(
			'capabilities' => $edit_posts,
			'effects'      => array( 'live' ),
			'subject'      => $post_subject,
		),
		'core/content-delete'        => array(
			'group'        => $get_group,
			'capabilities' => $get_caps( $post_types, array( 'delete_posts' ) ),
			'effects'      => static fn( $input ): array => array_merge( array( 'delete' ), $change_post( $input ) ),
			'subject'      => $post_subject,
		),
		'core/content-blocks-query'  => array(
			'group'        => $get_groups,
			'capabilities' => $block_caps,
		),
		'core/content-blocks-get'    => array(
			'group'        => $get_group,
			'capabilities' => $block_caps,
		),
		'core/content-blocks-update' => array(
			'group'        => $get_group,
			'capabilities' => $block_caps,
			'effects'      => $change_post,
			'subject'      => $post_subject,
		),
		'core/content-blocks-undo'   => array(
			'group'        => $get_group,
			'capabilities' => $block_caps,
			'effects'      => $change_post,
			'subject'      => $post_subject,
		),
		// The call that changes something only has the ID of its plan, so the plan says what it is about.
		'core/content-blocks-update-many' => array(
			'group'        => static function ( $input ) use ( $get_groups ): array {
				$items = WP_Abilities_Many_Items::get_planned_items( $input );
				if ( $items ) {
					return WP_Abilities_Many_Items::get_groups( $items );
				}
				return isset( ( (array) $input )['edits'] ) ? $get_groups( $input ) : array( 'content' );
			},
			'capabilities' => $block_caps,
			// Without a plan, it only looks, or goes on with what somebody has agreed to.
			'effects'      => static function ( $input ) use ( $is_live ): array {
				if ( null === $input ) {
					return array( 'change' );
				}
				$items = WP_Abilities_Many_Items::get_planned_items( $input );
				if ( ! $items ) {
					return array( 'read' );
				}
				return array_any( $items, static fn( $item ) => in_array( $item['type'], WP_Abilities_Design_Content::TYPES, true ) || $is_live( get_post_status( $item['id'] ) ) ) ? array( 'live' ) : array( 'change' );
			},
			// It asks once for all of them on its own. The same question here means that nobody is asked twice.
			'subject'      => static function ( $input ): array {
				$question = WP_Abilities_Many_Items::get_question( $input );
				return $question ? array( 'question' => $question ) : array();
			},
		),
		'core/uses-get'              => array( 'capabilities' => array( 'edit_posts', 'edit_theme_options' ) ),
		// They only return something, and are not `readonly` because their input is too long for an address.
		'core/block-markup-create'   => array(
			'capabilities' => array( 'edit_posts' ),
			'effects'      => array( 'read' ),
		),
		'core/block-markup-validate' => array(
			'capabilities' => array( 'edit_posts' ),
			'effects'      => array( 'read' ),
		),
		'core/terms-query'           => array( 'capabilities' => $everyone ),
		'core/term-create'           => array(
			'capabilities' => $get_caps( $taxonomies, array( 'edit_terms', 'assign_terms' ) ),
			'effects'      => array( 'change' ),
		),
		'core/term-update'           => array(
			'capabilities' => $get_caps( $taxonomies, array( 'edit_terms' ) ),
			'effects'      => array( 'live' ),
			'subject'      => $term_subject,
		),
		'core/term-delete'           => array(
			'capabilities' => $get_caps( $taxonomies, array( 'delete_terms' ) ),
			'effects'      => array( 'live', 'delete' ),
			'subject'      => $term_subject,
		),
		'core/media-query'           => array(
			'group'        => 'media',
			'capabilities' => $everyone,
		),
		'core/media-update'          => array(
			'group'        => 'media',
			'capabilities' => $get_caps( array( get_post_type_object( 'attachment' ) ), array( 'edit_posts' ) ),
			'effects'      => $change_media,
			'subject'      => $media_subject,
		),
		'core/media-upload'          => array(
			'group'        => 'media',
			'capabilities' => array( 'upload_files' ),
			'effects'      => $change_media,
			'subject'      => $media_subject,
		),
		'core/block-types-query'     => array( 'group' => 'design' ),
		'core/patterns-query'        => array( 'group' => 'design' ),
		'core/styles-get'            => array( 'group' => 'design' ),
		'core/styles-update'         => array(
			'group'   => 'design',
			'effects' => array( 'live' ),
			'subject' => static fn(): array => array( 'url' => admin_url( 'themes.php?page=styles' ) ),
		),
		'core/design-tokens-get'     => array( 'group' => 'design' ),
		'core/pattern-create'        => array(
			'group'        => 'design',
			'capabilities' => $get_caps( array( get_post_type_object( 'wp_block' ) ), array( 'publish_posts' ) ),
			'effects'      => array( 'live' ),
			'subject'      => static fn(): array => array( 'url' => admin_url( 'themes.php?page=patterns' ) ),
		),
		'core/changes-query'         => array(
			'group'        => 'content',
			'capabilities' => array( 'edit_posts' ),
		),
		// It only brings back what was there before the app, and asks on its own before that publishes something.
		'core/change-undo'           => array(
			'group'        => 'content',
			'capabilities' => array( 'edit_posts' ),
			'effects'      => array( 'change' ),
		),
		'core/bits-query'            => array(),
		// It only asks something, and nothing changes.
		'core/person-ask'            => array(
			'capabilities' => $everyone,
			'effects'      => array( 'read' ),
		),
	);
	if ( isset( $abilities[ $name ] ) ) {
		$args['access'] = $abilities[ $name ];
	}
	return $args;
}
