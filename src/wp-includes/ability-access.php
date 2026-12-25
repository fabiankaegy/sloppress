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
		$apps  = array_filter( $callers, static fn( $caller ) => 'ai' !== $caller['type'] );
		$known = array_filter( $apps, static fn( $caller ) => ! empty( $caller['claims'] ) || ! empty( $caller['password'] ) );
		if ( ! $callers || ( $apps && ! $known ) ) {
			// Nobody can find out if this app is still connected.
			$callers[] = array(
				'type'     => 'app',
				'is_ended' => true,
			);
		}
	}
	$wp_ability_callers = array_merge( (array) $before, $callers );
	try {
		return $callback();
	} finally {
		$wp_ability_callers = $before;
	}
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
		// Tokens of another authorization server may not say which app it is.
		$caller = array(
			'type'   => 'app',
			'id'     => $claims['client'] ?? '',
			'name'   => $claims['client_name'] ?? '',
			'claims' => $claims,
		);
	} elseif ( $uuid ) {
		$password = WP_Application_Passwords::get_user_application_password( get_current_user_id(), $uuid );
		$caller   = array(
			'type'     => 'app',
			'id'       => ! empty( $password['app_id'] ) ? $password['app_id'] : $uuid,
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
 * @param array|null $args    Optional. For somebody else: `roles`, `callers`, `effects` and `group`, and `level` for the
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

	$groups = isset( $args['group'] ) ? array( $args['group'] ) : _wp_get_possible_ability_groups( $ability, $input );
	if ( count( $groups ) > 1 ) {
		// Nobody runs it yet, and it belongs to several groups. One that allows more is enough to offer it.
		$ranks = array();
		foreach ( $groups as $group ) {
			$limits[] = _wp_get_ability_limit( $ability, $input, array( 'group' => $group ) + (array) $args );
			$ranks[]  = array_search( end( $limits )['access'], WP_ABILITY_ACCESS_ANSWERS, true );
		}
		return $limits[ array_search( min( $ranks ), $ranks, true ) ];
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
	$roles  = $args['roles'] ?? array_values( wp_get_current_user()->roles );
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
		// Without a choice, an old ability that says nothing keeps working in the AI features of its plugin, which picked it.
		$is_trusted = ! $ability->declares_effects() && ! in_array( 'app', array_column( $callers, 'type' ), true );
		if ( ! $is_chosen && $is_trusted ) {
			$answer = 'allow';
		} elseif ( ! $is_chosen ) {
			$is_current = ! isset( $args['roles'] );
			$answer     = _wp_get_ability_answer( array( 'groups' => array( $group => _wp_get_default_ability_choice( $roles, $is_current ) ) ), $name, $group, $effects );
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
			$answer = _wp_get_ability_answer( $settings['apps'][ $caller['id'] ?? '' ] ?? array(), $name, $group, $effects )
				?? _wp_get_ability_answer( $settings['apps'][ WP_ABILITY_OTHER_APPS ] ?? array(), $name, $group, $effects );
		}
		if ( null !== $answer ) {
			/* translators: %s: Name of an app. */
			$add( $answer, 'app', 'ai' === $caller['type'] ? __( 'This is the limit for the AI features of this site.' ) : sprintf( __( 'This is the limit for the app “%s”.' ), _wp_get_ability_caller_name( $caller ) ) );
		}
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
 * Returns the choice for apps of people with these roles, when nobody has made one.
 *
 * An owner wants an agent that works on its own. For all others, a person agrees before visitors see something.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $roles      The names of the roles.
 * @param bool     $is_current Optional. Whether they are the ones of the current user, who can be a super admin without a role.
 * @return string The name of the choice.
 */
function _wp_get_default_ability_choice( array $roles, bool $is_current = false ): string {
	foreach ( $roles as $role ) {
		$role = get_role( $role );
		if ( $role && $role->has_cap( 'manage_options' ) ) {
			return 'change';
		}
	}
	return $is_current && ! $roles && is_multisite() && is_super_admin() ? 'change' : 'draft';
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
 *
 * @since 7.3.0
 *
 * @return array[] The choices by name, each with a `label`, a `short` one for a list, and `answers`.
 */
function wp_get_ability_access_choices(): array {
	$get = static fn( string $label, string $short, string $read, string $change, string $live, string $delete ): array => array(
		'label'   => $label,
		'short'   => $short,
		'answers' => compact( 'read', 'change', 'live', 'delete' ),
	);
	return array(
		'off'    => $get( __( 'Nothing' ), __( 'Nothing' ), 'off', 'off', 'off', 'off' ),
		'read'   => $get( __( 'Only read' ), __( 'Only read' ), 'allow', 'off', 'off', 'off' ),
		'ask'    => $get( __( 'Ask before each change' ), __( 'Ask before each change' ), 'allow', 'ask', 'ask', 'ask' ),
		'review' => $get( __( 'Change drafts, propose changes to what is published' ), __( 'Propose what visitors see' ), 'allow', 'allow', 'review', 'review' ),
		'draft'  => $get( __( 'Make changes, ask before visitors see them' ), __( 'Ask before visitors see it' ), 'allow', 'allow', 'ask', 'ask' ),
		'change' => $get( __( 'Make changes, ask before deleting' ), __( 'Ask before deleting' ), 'allow', 'allow', 'allow', 'ask' ),
		'all'    => $get( __( 'Everything without asking' ), __( 'Never ask' ), 'allow', 'allow', 'allow', 'allow' ),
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
	$group = $ability->get_access()['group'] ?? '';
	if ( is_callable( $group ) ) {
		$group = $group( $input );
	}
	if ( isset( wp_get_ability_groups()[ $group ] ) ) {
		return $group;
	}
	$groups = array(
		'content' => 'content',
		'user'    => 'users',
		'site'    => 'settings',
	);
	return $groups[ $ability->get_category() ] ?? 'plugins';
}

/**
 * Returns the groups that an ability can belong to.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Ability $ability The ability.
 * @param mixed      $input   Optional. The input. With it, there is only one.
 * @return string[] The names of the groups.
 */
function _wp_get_possible_ability_groups( WP_Ability $ability, $input = null ): array {
	$capabilities = $ability->get_access()['capabilities'] ?? array();
	return null === $input && $capabilities && ! array_is_list( $capabilities )
		? array_keys( $capabilities )
		: array( wp_get_ability_group( $ability, $input ) );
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
 * @return WP_Error The error. Its message says who can change it, because the agent can not.
 */
function _wp_get_ability_not_allowed_error( WP_Ability $ability, array $limit ): WP_Error {
	/* translators: %s: Name of an ability, such as "Delete Content". */
	$message = 'review' === $limit['access'] ? __( 'Only a person can do this, because visitors would see it right away: “%s”.' ) : __( 'Apps and AI may not do this here: “%s”.' );
	$parts   = array(
		sprintf( $message, $ability->get_label() ),
		$limit['reason'],
		__( 'Nothing changed. Do not try again.' ),
		current_user_can( 'manage_options' )
			/* translators: %s: URL. */
			? sprintf( __( 'You can change the limit at %s.' ), admin_url( 'options-general.php?page=app-permissions' ) )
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
 * Returns the reason that an app gives for a change, as one line of plain text.
 *
 * It comes from outside, so it always shows as something that the app says.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $reason The reason.
 * @return string The reason, with 200 characters at most.
 */
function _wp_get_reason_of_app( $reason ): string {
	return is_string( $reason ) ? wp_html_excerpt( sanitize_text_field( $reason ), 200, '…' ) : '';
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
	if ( is_array( $subject['question'] ?? null ) && ! empty( $subject['question']['key'] ) && ! empty( $subject['question']['message'] ) ) {
		return wp_ask_person( $subject['question'] );
	}
	$name   = _wp_get_ability_caller_name( $callers[0] );
	$reason = _wp_get_reason_of_app( is_array( $input ) ? ( $input['reason'] ?? '' ) : '' );
	/* translators: 1: Name of an app. 2: Why it wants to do something, in its own words. */
	$reason = '' === $reason ? '' : ' ' . sprintf( __( '%1$s says why: “%2$s”' ), $name, $reason );
	return wp_ask_person(
		array(
			// The answer only counts for the same input, and for what the item was when the person saw the question.
			'key'     => 'ability-' . md5( (string) wp_json_encode( array( $ability->get_name(), get_current_user_id(), $input, $subject ) ) ),
			'message' => sprintf(
				/* translators: 1: Name of an app. 2: Name of an ability, such as "Delete Content". 3: What it is about, such as the title of a page. */
				'' === $subject['text'] ? __( '%1$s wants to do this: %2$s. Allow it?' ) : __( '%1$s wants to do this: %2$s, for %3$s. Allow it?' ),
				$name,
				$ability->get_label(),
				$subject['text']
			) . $reason,
			'url'     => $subject['url'],
			'hint'    => $subject['url']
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
	$design_types   = array( 'wp_block', 'wp_global_styles', 'wp_navigation', 'wp_template', 'wp_template_part' );
	$is_design      = static fn( $input ): bool => in_array( $get_value( $input, 'where', 'type' ) ?? $get_value( $input, 'data', 'type' ), $design_types, true );
	$get_group      = static fn( $input ): string => $is_design( $input ) ? 'design' : 'content';
	$change_post    = static fn( $input ): array => $is_design( $input ) || ( $get_post( $input ) && $is_live( $get_post( $input )->post_status ) ) || $is_live( $get_value( $input, 'data', 'status' ) ) ? array( 'live' ) : array( 'change' );
	$post_subject   = static function ( $input ) use ( $get_post, $get_value, $is_live, $is_design ): array {
		$post = $is_design( $input ) ? WP_Abilities_Content_Blocks::get_post( (array) $input ) : $get_post( $input );
		if ( ! $post ) {
			return array();
		}
		if ( ! $post->ID ) {
			// Only a file of the theme.
			return array(
				/* translators: 1: Title of a post. 2: Type, such as "Page". */
				'text' => sprintf( __( '“%1$s” (%2$s), which visitors see' ), $post->post_title, get_post_type_object( $post->post_type )->labels->singular_name ?? $post->post_type ),
				'url'  => add_query_arg(
					array(
						'post_type' => $post->post_type,
						'template'  => rawurlencode( (string) $get_value( $input, 'where', 'id' ) ),
						'action'    => 'edit',
					),
					admin_url( 'post.php' )
				),
				'time' => md5( $post->post_content ),
			);
		}
		if ( $is_design( $input ) || $is_live( $post->post_status ) ) {
			/* translators: 1: Title of a post. 2: Type, such as "Page". */
			$text = __( '“%1$s” (%2$s), which visitors see' );
		} elseif ( $is_live( $get_value( $input, 'data', 'status' ) ) ) {
			/* translators: 1: Title of a post. 2: Type, such as "Page". */
			$text = __( '“%1$s” (%2$s), and publish it' );
		} else {
			/* translators: 1: Title of a post. 2: Type, such as "Page". */
			$text = __( '“%1$s” (%2$s)' );
		}
		return array(
			'text' => sprintf( $text, get_the_title( $post ), get_post_type_object( $post->post_type )->labels->singular_name ?? $post->post_type ),
			'url'  => (string) get_edit_post_link( $post, 'raw' ),
			'time' => $post->post_modified_gmt,
		);
	};
	$term_subject   = static function ( $input ) use ( $get_id ): array {
		$term = get_term( $get_id( $input ) );
		return $term instanceof WP_Term ? array(
			/* translators: %s: Name of a term or a person. */
			'text' => sprintf( __( '“%s”' ), $term->name ),
			'url'  => (string) get_edit_term_link( $term ),
		) : array();
	};
	$user_subject   = static function ( $input ) use ( $get_id ): array {
		$user = get_userdata( $get_id( $input ) );
		return $user ? array(
			/* translators: %s: Name of a term or a person. */
			'text' => sprintf( __( '“%s”' ), $user->display_name ),
			'url'  => admin_url( 'users.php' ),
		) : array();
	};
	$styles_subject = static function ( $input ): array {
		$parts = array();
		foreach ( (array) ( ( (array) $input )['changes'] ?? array() ) as $change ) {
			$change  = (array) $change;
			$parts[] = $change['block'] ?? $change['element'] ?? __( 'the basic styles' );
		}
		foreach ( (array) ( ( (array) $input )['tokens'] ?? array() ) as $token ) {
			$parts[] = ( (array) $token )['slug'] ?? '';
		}
		$parts = array_slice( array_unique( array_filter( $parts, 'is_string' ) ), 0, 8 );
		return array(
			/* translators: %s: List of what changes, such as "heading, core/button". */
			'text' => $parts ? sprintf( __( 'the look of the whole site: %s' ), implode( ', ', array_filter( $parts ) ) ) : __( 'the look of the whole site' ),
			'url'  => admin_url( 'themes.php?page=styles' ),
		);
	};
	$edit_posts     = $get_caps( $post_types, array( 'edit_posts' ) );
	$block_caps     = array(
		'content' => $edit_posts,
		'design'  => array( 'edit_theme_options', 'edit_others_posts' ),
	);
	$everyone       = array( 'exist' );
	$abilities      = array(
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
			'subject'      => static fn( $input ): array => array(
				/* translators: %s: Title of a post. */
				'text' => sprintf( $is_live( $get_value( $input, 'data', 'status' ) ) ? __( '“%s”, and publish it' ) : __( '“%s”' ), wp_html_excerpt( (string) $get_value( $input, 'data', 'title' ), 200, '…' ) ),
			),
		),
		'core/content-update'        => array(
			'group'        => $get_group,
			'capabilities' => $edit_posts,
			'effects'      => $change_post,
			'subject'      => $post_subject,
		),
		'core/content-delete'        => array(
			'group'        => $get_group,
			'capabilities' => $get_caps( $post_types, array( 'delete_posts' ) ),
			'effects'      => static fn( $input ): array => array_merge( array( 'delete' ), $change_post( $input ) ),
			'subject'      => $post_subject,
		),
		'core/content-blocks-query'  => array(
			'group'        => $get_group,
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
		'core/block-types-query'     => array( 'group' => 'design' ),
		'core/patterns-query'        => array( 'group' => 'design' ),
		'core/styles-get'            => array( 'group' => 'design' ),
		'core/styles-update'         => array(
			'group'   => 'design',
			'effects' => array( 'live' ),
			'subject' => $styles_subject,
		),
		'core/design-tokens-get'     => array( 'group' => 'design' ),
		'core/bits-query'            => array(),
	);
	if ( isset( $abilities[ $name ] ) ) {
		$args['access'] = $abilities[ $name ];
		if ( in_array( $name, array( 'core/content-create', 'core/content-update', 'core/content-blocks-update', 'core/content-blocks-undo' ), true ) ) {
			$args['access']['review_callback'] = static fn( $input ) => _wp_propose_with_ability( $args['execute_callback'], $input );
			// The ability ignores it. It is for the person who has to agree. Short, because it is part of every conversation: a
			// longer reason is cut later.
			$args['input_schema']['properties']['reason'] = array(
				'type'        => 'string',
				'description' => __( 'Why, for the approver.' ),
			);
		}
	}
	return $args;
}
