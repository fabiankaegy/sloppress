<?php
/**
 * Abilities API: WP_Ability_Question class
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

/**
 * Says in parts what an ability is about to do, for a question that a person has to understand completely.
 *
 * There is one short question, below it a line for each value, and what else matters, such as what a role may do. Names of
 * fields are the ones that people know, and never a path such as `data.roles.0`.
 *
 * @since 7.3.0
 * @access private
 *
 * @phpstan-type Parts array{ question: string[], heading: string, item: string, changes: list<array{ label: string, from: string, to: string }>, notes: string, title: string }
 */
final class WP_Ability_Question {

	/**
	 * How many lines there can be. After that, there is only the number of the others and their names.
	 */
	const MAX_CHANGES = 30;

	/**
	 * Stands for the name of the item in a translated sentence.
	 */
	const ITEM = "\x01";

	/**
	 * What somebody with one of these can control the whole site with.
	 */
	const POWERFUL = array( 'manage_options', 'create_users', 'edit_users', 'promote_users', 'delete_users', 'install_plugins', 'activate_plugins', 'edit_plugins', 'update_plugins', 'install_themes', 'switch_themes', 'edit_themes', 'edit_files', 'update_core', 'unfiltered_upload', 'manage_network' );

	/**
	 * Returns the parts of the question.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Ability $ability The ability.
	 * @param mixed      $input   Its input, from WP_Ability::prepare_input().
	 * @return array<string, mixed> {
	 *     The parts. All of them are plain text and not escaped.
	 *
	 *     @type string[] $question The question before and after the name of the item, such as `Add ` and ` as Editor?`.
	 *     @type string   $heading  The question with the name in quotes.
	 *     @type string   $item     Name of the item. Empty when the question has none.
	 *     @type array[]  $changes  What else there is to know: `label`, `from` and `to`. `from` can be empty.
	 *     @type string   $notes    What this means, as sentences. Can be empty.
	 *     @type string   $title    What an app wants, with `%s` for its name, such as `%s wants to add a user`.
	 * }
	 * @phpstan-return Parts
	 */
	public static function get( WP_Ability $ability, $input ): array {
		$original = $input;

		$input = json_decode( (string) wp_json_encode( $input ), true );
		$data  = is_array( $input['data'] ?? null ) ? $input['data'] : array();
		$id    = is_numeric( $input['where']['id'] ?? null ) ? (int) $input['where']['id'] : 0;
		$parts = null;
		$used  = array();
		switch ( $ability->get_name() ) {
			case 'core/user-create':
				$parts = self::get_new_user( $data );
				$used  = array( 'data' );
				break;
			case 'core/user-update':
				$parts = self::get_changed_user( get_userdata( $id ), $data );
				$used  = array( 'data' );
				break;
			case 'core/user-delete':
				$parts = self::get_deleted_user( get_userdata( $id ), $input['reassign'] ?? null );
				$used  = array( 'reassign', 'permanent' );
				break;
			case 'core/term-delete':
				$parts = self::get_deleted_term( get_term( $id ) );
				$used  = array( 'permanent' );
				break;
			case 'core/content-delete':
				$parts = empty( $input['permanent'] ) || $id < 1 ? null : self::get_deleted_post( get_post( $id ) );
				$used  = array( 'permanent' );
				break;
			case 'core/settings-update':
				$parts = self::get_changed_settings( $data );
				$used  = array( 'data' );
				break;
		}
		if ( ! $parts ) {
			$parts = self::get_from_schema( $ability, $original, $input );
		} else {
			// The parts are all that people see, so what is not in them comes after. A plugin can add fields to an ability.
			$rest          = array_diff_key( $input, array_flip( array_merge( $used, array( 'where', 'fields' ) ) ) );
			$rest['where'] = array_diff_key( (array) ( $input['where'] ?? array() ), array_flip( array( 'id', 'type', 'taxonomy' ) ) );

			$parts['changes'] = array_merge( $parts['changes'], self::get_lines( $ability->get_input_schema(), array_filter( $rest, static fn( $value ) => array() !== $value ) ) );
		}

		$changes = array();
		$groups  = array();
		foreach ( $parts['changes'] as $change ) {
			list( $label, $from, $to ) = $change;

			$short = array( self::shorten( $from ), self::shorten( $to ) );
			if ( $short[0] === $short[1] && $from !== $to ) {
				// Only the middle is different, which is what is missing in both.
				$short = _wp_get_difference( $from, $to );
			}
			$changes[] = array(
				'label' => self::shorten( $label, 200 ),
				'from'  => '' === $short[0] && '' !== $from ? __( 'Empty' ) : $short[0],
				'to'    => '' === $short[1] ? __( 'Empty' ) : $short[1],
			);
			$groups[]  = self::shorten( $change[3] ?? $label );
		}
		$others = array_slice( $changes, self::MAX_CHANGES );
		if ( $others ) {
			$names          = array_values( array_unique( array_slice( $groups, self::MAX_CHANGES ) ) );
			$parts['notes'] = trim(
				$parts['notes'] . ' ' . sprintf(
					/* translators: 1: Number of values. 2: Their names. */
					_n( '%1$s more value is not shown here: %2$s.', '%1$s more values are not shown here: %2$s.', count( $others ) ),
					number_format_i18n( count( $others ) ),
					implode( ', ', array_slice( $names, 0, 50 ) ) . ( count( $names ) > 50 ? ', …' : '' )
				)
			);
		}
		$around = explode( self::ITEM, $parts['question'], 2 );
		$item   = isset( $around[1] ) ? self::shorten( $parts['item'] ) : '';
		return array(
			'question' => array( $around[0], $around[1] ?? '' ),
			'heading'  => $around[0] . ( '' === $item ? '' : _wp_quote_for_question( $item ) ) . ( $around[1] ?? '' ),
			'item'     => $item,
			'changes'  => array_slice( $changes, 0, self::MAX_CHANGES ),
			'notes'    => $parts['notes'],
			'title'    => $parts['title'],
		);
	}

	/**
	 * Returns all of it as a text in one line, for places that can only show that.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $parts The parts, from get().
	 * @return string The text, not escaped.
	 */
	public static function get_sentence( array $parts ): string {
		$text = $parts['heading'];
		foreach ( $parts['changes'] as $change ) {
			$text .= ' ' . sprintf(
				'' === $change['from']
					/* translators: 1: Name of a value, such as "Email address". 2: The value, in quotes. */
					? __( '%1$s: %2$s.' )
					/* translators: 1: Name of a value, such as "Role". 2: The value. 3: The value before. Both are in quotes. */
					: __( '%1$s: %2$s, and not %3$s anymore.' ),
				str_replace( array( '“', '”' ), '"', $change['label'] ),
				_wp_quote_for_question( $change['to'] ),
				_wp_quote_for_question( $change['from'] )
			);
		}
		return trim( $text . ' ' . $parts['notes'] );
	}

	/**
	 * Returns the parts for a new user.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $data What the user gets.
	 * @return array<string, mixed> The parts.
	 */
	private static function get_new_user( array $data ): array {
		$roles = $data['roles'] ?? ( is_multisite() ? array() : array( get_option( 'default_role' ) ) );
		$roles = is_array( $roles ) ? $roles : array( $roles );
		return array(
			'question' => $roles
				/* translators: 1: Name of a user. 2: Name of a role, such as "Editor". */
				? sprintf( __( 'Add %1$s as %2$s?' ), self::ITEM, self::get_role_names( $roles ) )
				/* translators: %s: Name of a user. */
				: sprintf( __( 'Add %s without a role?' ), self::ITEM ),
			'item'     => (string) ( $data['username'] ?? '' ),
			'changes'  => self::get_user_changes( array_diff_key( $data, array_flip( array( 'username', 'roles' ) ) ) ),
			'notes'    => self::describe_roles( $roles ),
			/* translators: %s: Name of an app. */
			'title'    => __( '%s wants to add a user' ),
		);
	}

	/**
	 * Returns the parts for a change of a user.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_User|false        $user The user.
	 * @param array<string, mixed> $data What changes.
	 * @return array<string, mixed>|null The parts, or null when there is no such user.
	 */
	private static function get_changed_user( $user, array $data ): ?array {
		if ( ! $user ) {
			return null;
		}
		$notes = array();
		if ( isset( $data['roles'] ) ) {
			$notes[] = self::describe_roles( (array) $data['roles'] );
		}
		if ( isset( $data['email'] ) ) {
			$notes[] = __( 'With this email address, somebody can get a new password for this user.' );
		}
		return array(
			/* translators: %s: Name of a user. */
			'question' => sprintf( __( 'Change the user %s?' ), self::ITEM ),
			'item'     => self::get_user_name( $user ),
			'changes'  => self::get_user_changes( $data, $user ),
			'notes'    => implode( ' ', array_filter( $notes ) ),
			/* translators: %s: Name of an app. */
			'title'    => __( '%s wants to change a user' ),
		);
	}

	/**
	 * Returns the parts for the deletion of a user.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_User|false $user The user.
	 * @param mixed         $heir ID of the user who gets the content.
	 * @return array<string, mixed>|null The parts, or null when there is no such user.
	 */
	private static function get_deleted_user( $user, $heir ): ?array {
		if ( ! $user ) {
			return null;
		}
		$heir = is_numeric( $heir ) && (int) $heir > 0 ? get_userdata( (int) $heir ) : null;
		if ( $heir ) {
			/* translators: %s: Name of a user, in quotes. */
			$notes = sprintf( __( 'The posts and pages of this user go to %s.' ), _wp_quote_for_question( self::get_user_name( $heir ) ) );
		} else {
			$count = count_user_posts( $user->ID, get_post_types( array( 'public' => true ) ) );
			$notes = is_multisite() ? __( 'The posts and pages of this user stay.' ) : sprintf(
				EMPTY_TRASH_DAYS
					/* translators: %s: Number of posts. */
					? _n( 'What this user wrote goes to the trash: %s post or page. Files and other content of this user are deleted for good.', 'What this user wrote goes to the trash: %s posts and pages. Files and other content of this user are deleted for good.', $count )
					/* translators: %s: Number of posts. */
					: _n( 'What this user wrote is deleted for good, too: %s post or page. So are files and other content of this user.', 'What this user wrote is deleted for good, too: %s posts and pages. So are files and other content of this user.', $count ),
				number_format_i18n( $count )
			);
		}
		return array(
			'question' => sprintf(
				/* translators: %s: Name of a user. */
				is_multisite() ? __( 'Remove the user %s from this site?' ) : __( 'Delete the user %s for good?' ),
				self::ITEM
			),
			'item'     => self::get_user_name( $user ),
			'changes'  => array(
				array( __( 'Email address' ), '', $user->user_email ),
				array( __( 'Role' ), '', self::get_role_names( $user->roles ) ),
			),
			'notes'    => $notes,
			/* translators: %s: Name of an app. */
			'title'    => is_multisite() ? __( '%s wants to remove a user' ) : __( '%s wants to delete a user' ),
		);
	}

	/**
	 * Returns the parts for the deletion of a term.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $term The term.
	 * @return array<string, mixed>|null The parts, or null when there is no such term.
	 */
	private static function get_deleted_term( $term ): ?array {
		if ( ! $term instanceof WP_Term ) {
			return null;
		}
		$taxonomy = get_taxonomy( $term->taxonomy );
		return array(
			/* translators: %s: Name of a term. */
			'question' => sprintf( __( 'Delete %s for good?' ), self::ITEM ),
			'item'     => self::get_title( $term->name, $term->term_id ),
			'changes'  => array(
				array( __( 'What it is' ), '', $taxonomy->labels->singular_name ),
				// Two can have the same name.
				array( __( 'Address' ), '', self::get_text( get_term_link( $term ) ) ),
			),
			'notes'    => sprintf(
				/* translators: %s: Number of items. */
				_n( '%s item loses it, but is not deleted.', '%s items lose it, but are not deleted.', $term->count ),
				number_format_i18n( $term->count )
			),
			/* translators: %s: Name of an app. */
			'title'    => __( '%s wants to delete something for good' ),
		);
	}

	/**
	 * Returns the parts for the deletion of a post.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post|null $post The post.
	 * @return array<string, mixed>|null The parts, or null when there is no such post.
	 */
	private static function get_deleted_post( ?WP_Post $post ): ?array {
		if ( ! $post ) {
			return null;
		}
		$status = get_post_status_object( $post->post_status );
		$author = get_userdata( (int) $post->post_author );
		return array(
			/* translators: %s: Title of a post. */
			'question' => sprintf( __( 'Delete %s for good?' ), self::ITEM ),
			'item'     => self::get_title( $post->post_title, $post->ID ),
			'changes'  => array(
				array( __( 'What it is' ), '', get_post_type_object( $post->post_type )->labels->singular_name ?? $post->post_type ),
				array( __( 'Status' ), '', $status ? $status->label : $post->post_status ),
				array( __( 'Author' ), '', $author ? self::get_user_name( $author ) : __( 'None' ) ),
				array( __( 'Address' ), '', self::get_text( get_permalink( $post ) ) ),
			),
			'notes'    => __( 'It does not go to the trash, so nobody can bring it back.' ),
			/* translators: %s: Name of an app. */
			'title'    => __( '%s wants to delete something for good' ),
		);
	}

	/**
	 * Returns the parts for a change of settings.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $data The new values, by the name that abilities have for the setting.
	 * @return array<string, mixed> The parts.
	 */
	private static function get_changed_settings( array $data ): array {
		$options = array();
		foreach ( get_registered_settings() as $option => $args ) {
			$options[ $args['show_in_abilities']['name'] ?? $option ] = array( $option, $args );
		}
		$changes = array();
		$new     = array();
		foreach ( $data as $name => $value ) {
			list( $option, $args ) = $options[ $name ] ?? array( $name, array() );
			$new[ $option ]        = $value;
			$labels                = array(
				'users_can_register' => __( 'Anyone can register' ),
				'default_role'       => __( 'Role of a new user' ),
				'admin_email'        => __( 'Email address of the administrator' ),
				'new_admin_email'    => __( 'Email address of the administrator' ),
			);
			$show                  = static function ( $value ) use ( $option, $args ): string {
				if ( 'default_role' === $option && is_string( $value ) ) {
					return self::get_role_names( array( $value ) );
				}
				return 'users_can_register' === $option || 'boolean' === ( $args['type'] ?? '' ) ? ( $value ? __( 'Yes' ) : __( 'No' ) ) : self::get_text( $value );
			};
			$changes[]             = array( $labels[ $option ] ?? $args['label'] ?? self::get_readable_name( $name ), $show( get_option( $option ) ), null === $value ? __( 'Back to the default' ) : $show( $value ) );
		}

		$notes     = array();
		$role      = $new['default_role'] ?? get_option( 'default_role' );
		$can_enter = $new['users_can_register'] ?? get_option( 'users_can_register' );
		if ( array_intersect_key( $new, array_flip( array( 'users_can_register', 'default_role' ) ) ) && $can_enter && is_string( $role ) ) {
			/* translators: %s: Name of a role, such as "Subscriber". */
			$notes[] = sprintf( __( 'Everybody can then create an account and is %s.' ), self::get_role_names( array( $role ) ) );
			$notes[] = self::describe_roles( array( $role ) );
		}
		if ( isset( $new['admin_email'] ) || isset( $new['new_admin_email'] ) ) {
			$notes[] = __( 'Messages about the security of this site go to this address.' );
		}
		return array(
			'question' => _n( 'Change this setting of the site?', 'Change these settings of the site?', count( $data ) ),
			'item'     => '',
			'changes'  => $changes,
			'notes'    => implode( ' ', $notes ),
			/* translators: %s: Name of an app. */
			'title'    => __( '%s wants to change settings' ),
		);
	}

	/**
	 * Returns the parts for an ability of a plugin: its question, and a line for each value.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Ability $ability  The ability.
	 * @param mixed      $original The input as the ability gets it.
	 * @param mixed      $input    The same with arrays in place of objects.
	 * @return array<string, mixed> The parts.
	 */
	private static function get_from_schema( WP_Ability $ability, $original, $input ): array {
		// Without a sentence of the plugin, describe() has the label and all values, which are below.
		$sentence = $ability->describe( $original );
		$label    = _wp_shorten_for_question( $ability->get_label() );
		$is_own   = $sentence !== $label && ! str_starts_with( $sentence, "$label (" );
		return array(
			/* translators: %s: Name of an ability, such as "Send Newsletter". */
			'question' => str_replace( self::ITEM, '', $is_own ? $sentence : sprintf( __( 'Allow this: %s?' ), $label ) ),
			'item'     => '',
			'changes'  => self::get_lines( $ability->get_input_schema(), $input ),
			'notes'    => '',
			/* translators: %s: Name of an app. */
			'title'    => __( '%s wants to do something' ),
		);
	}

	/**
	 * Returns a line for each value of an input.
	 *
	 * An app decides which fields it sends, and in which order. So the fields that the ability has come first, in its order,
	 * then what is in lists, which can be long, and then what the ability does not know.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $schema The schema of the input.
	 * @param mixed                $input  The input.
	 * @return array[] The label, an empty text, the value, and the name of the field that it is in.
	 */
	private static function get_lines( array $schema, $input ): array {
		$lines = array( array(), array(), array() );
		$add   = static function ( $value, array $schema, ?string $label, int $place, ?string $group ) use ( &$add, &$lines ): void {
			$is_list = is_array( $value ) && array_is_list( $value );
			if ( ! is_array( $value ) || ( $is_list && ! array_filter( $value, 'is_array' ) ) ) {
				$label             = $label ?? $schema['title'] ?? __( 'Value' );
				$lines[ $place ][] = array( $label, '', self::get_text( $value ), $group ?? $label );
				return;
			}
			/* translators: 1: Name of a group of values. 2: Name of a value in it. */
			$join = static fn( string $name ): string => null === $label ? $name : sprintf( _x( '%1$s, %2$s', 'name of a value' ), $label, $name );
			if ( $is_list ) {
				foreach ( $value as $index => $item ) {
					$add( $item, (array) ( $schema['items'] ?? array() ), $join( number_format_i18n( $index + 1 ) ), max( 1, $place ), $group ?? $label ?? __( 'Value' ) );
				}
				return;
			}
			$known = array_intersect_key( (array) ( $schema['properties'] ?? array() ), $value );
			foreach ( $known as $key => $part ) {
				$part = (array) $part;
				$add( $value[ $key ], $part, $join( (string) ( $part['title'] ?? self::get_readable_name( $key ) ) ), $place, $group );
			}
			foreach ( array_diff_key( $value, $known ) as $key => $item ) {
				$name = $join( self::get_unknown_name( $key, $schema ) );
				$add( $item, array(), $name, 2, $group ?? $name );
			}
		};
		if ( null !== $input && array() !== $input ) {
			$add( $input, $schema, null, 0, null );
		}
		return array_merge( ...$lines );
	}

	/**
	 * Returns a line for each value of a user.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $data The values.
	 * @param WP_User|null         $user Optional. The user as it is now.
	 * @return array[] The label, the value before and the new one.
	 */
	private static function get_user_changes( array $data, ?WP_User $user = null ): array {
		$fields  = array(
			'email'       => array( __( 'Email address' ), 'user_email' ),
			'roles'       => array( __( 'Role' ), 'roles' ),
			'name'        => array( __( 'Name on the site' ), 'display_name' ),
			'first_name'  => array( __( 'First name' ), 'first_name' ),
			'last_name'   => array( __( 'Last name' ), 'last_name' ),
			'nickname'    => array( __( 'Nickname' ), 'nickname' ),
			'slug'        => array( __( 'Address of the author page' ), 'user_nicename' ),
			'description' => array( __( 'About the user' ), 'description' ),
			'url'         => array( __( 'Website' ), 'user_url' ),
			'locale'      => array( __( 'Language' ), 'locale' ),
		);
		$changes = array();
		// What matters most comes first.
		foreach ( array_intersect_key( $fields, $data ) + $data as $name => $value ) {
			$show = static fn( $value ): string => 'roles' === $name ? self::get_role_names( (array) $value ) : self::get_text( $value );
			$old  = $user && isset( $fields[ $name ] ) ? $user->{$fields[ $name ][1]} : null;
			$new  = $data[ $name ];
			$from = null === $old ? '' : $show( $old );
			$to   = $show( $new );
			// The values count and not how they look.
			$is_same = is_array( $old ) || is_array( $new ) ? array_values( (array) $old ) === array_values( (array) $new ) : (string) $old === (string) $new;
			if ( null === $old || ! $is_same ) {
				$changes[] = array( $fields[ $name ][0] ?? self::get_readable_name( $name ), $from, $to );
			}
		}
		return $changes;
	}

	/**
	 * Returns the title of a post or the name of a term, or its ID when nobody can see anything of that.
	 *
	 * @since 7.3.0
	 *
	 * @param string $title The title, as it is stored.
	 * @param int    $id    The ID.
	 * @return string The title.
	 */
	private static function get_title( string $title, int $id ): string {
		$title = wp_specialchars_decode( $title, ENT_QUOTES );
		return _wp_shorten_for_question( $title ) === _wp_name_for_question( $title, (string) $id )
			? $title
			/* translators: %d: ID of a post or a term. */
			: sprintf( __( '(no title, ID %d)' ), $id );
	}

	/**
	 * Returns the name of a user, with the login name when that is another one.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_User $user The user.
	 * @return string The name.
	 */
	private static function get_user_name( WP_User $user ): string {
		// Short enough that the login name is always there.
		$name = mb_strlen( $user->display_name ) > 40 ? mb_substr( $user->display_name, 0, 39 ) . '…' : $user->display_name;
		return $name === $user->user_login ? $name : "$name ($user->user_login)";
	}

	/**
	 * Returns the names of roles. When two roles of the site have the same name, it also has the one for code.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $roles The roles.
	 * @return string The names, such as "Editor".
	 */
	private static function get_role_names( array $roles ): string {
		$all   = array_map( static fn( $name ): string => self::shorten( translate_user_role( $name ) ), wp_roles()->role_names );
		$count = array_count_values( array_map( 'mb_strtolower', $all ) );
		$names = array();
		foreach ( $roles as $role ) {
			if ( ! is_string( $role ) || ! isset( $all[ $role ] ) ) {
				$names[] = _wp_quote_for_question( $role );
			} else {
				$names[] = $count[ mb_strtolower( $all[ $role ] ) ] > 1 ? "{$all[ $role ]} ($role)" : $all[ $role ];
			}
		}
		return $names ? self::shorten( self::join( $names ) ) : __( 'None' );
	}

	/**
	 * Says what somebody with these roles may do. It looks at the rights, because a plugin can change every role.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $roles The roles.
	 * @return string The sentences. Empty for a role that does not exist.
	 */
	private static function describe_roles( array $roles ): string {
		$caps = array();
		foreach ( $roles as $name ) {
			$role = is_string( $name ) ? get_role( $name ) : null;
			$caps = $role ? array_filter( $role->capabilities ) + $caps : $caps;
		}
		if ( ! $caps ) {
			return $roles ? '' : __( 'Without a role, a user can only log in.' );
		}
		if ( array_intersect_key( $caps, array_flip( self::POWERFUL ) ) ) {
			return __( 'This role can control the site: its settings, plugins or users.' );
		}
		if ( isset( $caps['edit_others_posts'] ) || isset( $caps['edit_others_pages'] ) ) {
			$text = isset( $caps['publish_posts'] ) || isset( $caps['publish_pages'] )
				? __( 'This role can publish, change and delete the posts and pages of everybody.' )
				: __( 'This role can change the posts and pages of everybody.' );
		} elseif ( isset( $caps['publish_posts'] ) || isset( $caps['publish_pages'] ) ) {
			$text = __( 'This role can publish its own posts, and change and delete them.' );
		} elseif ( isset( $caps['edit_posts'] ) ) {
			$text = __( 'This role can write drafts, but not publish them.' );
		} else {
			$text = __( 'This role can read, and change its own profile.' );
		}
		// WordPress has this for editors. In a network, only for its administrators.
		if ( isset( $caps['unfiltered_html'] ) && ! is_multisite() && ! ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) ) {
			$text .= ' ' . __( 'It can also put code into pages, which runs for everybody who opens them.' );
		}
		$others = array_diff( $roles, array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ) );
		return $others ? $text . ' ' . __( 'It is from a plugin or the theme, and may do more there.' ) : $text;
	}

	/**
	 * Returns a value as a text.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value The value.
	 * @return string The text.
	 */
	private static function get_text( $value ): string {
		if ( null === $value || '' === $value || array() === $value ) {
			return __( 'Empty' );
		}
		if ( is_bool( $value ) ) {
			return $value ? __( 'Yes' ) : __( 'No' );
		}
		if ( is_array( $value ) && array_is_list( $value ) && ! array_filter( $value, 'is_array' ) ) {
			return self::join( array_map( array( self::class, 'get_text' ), $value ) );
		}
		return is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Joins the values of a list. When not all of them can show, it starts with their number.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $values The values.
	 * @return string The text.
	 */
	private static function join( array $values ): string {
		$text = implode( ', ', $values );
		if ( count( $values ) < 2 || mb_strlen( $text ) <= 100 ) {
			return $text;
		}
		/* translators: 1: Number of values. 2: The first and the last ones. */
		return sprintf( _n( '%1$s value: %2$s', '%1$s values: %2$s', count( $values ) ), number_format_i18n( count( $values ) ), $text );
	}

	/**
	 * Makes one line of a text. When it is too long, the middle is missing, because the end can be what matters, such as in
	 * an email address.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text The text.
	 * @param int    $max  Optional. How long it can be. Default 100.
	 * @return string The text, not escaped.
	 */
	private static function shorten( string $text, int $max = 100 ): string {
		$text = _wp_scrub_question( $text );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$end = (int) floor( $max * 0.4 ) - 3;
		return mb_substr( $text, 0, $max - 3 - $end ) . ' … ' . mb_substr( $text, -$end );
	}

	/**
	 * Returns the name of a field that has none in the schema. An app can have made it up, so it must not look like the others.
	 *
	 * @since 7.3.0
	 *
	 * @param int|string           $name   The name.
	 * @param array<string, mixed> $schema The schema of the object that it is in.
	 * @return string The name in quotes.
	 */
	private static function get_unknown_name( $name, array $schema ): string {
		$name = _wp_quote_for_question( self::shorten( (string) $name, 60 ) );
		// With one of these, the ability can know it.
		$rules = array( 'additionalProperties', 'patternProperties', 'anyOf', 'oneOf', 'allOf' );
		if ( empty( $schema['properties'] ) || array_filter( array_intersect_key( $schema, array_flip( $rules ) ) ) ) {
			return $name;
		}
		/* translators: %s: Name of a field, in quotes. */
		return sprintf( __( 'Unknown field %s' ), $name );
	}

	/**
	 * Makes a name for people from one for code, for a field without a title.
	 *
	 * @since 7.3.0
	 *
	 * @param int|string $name The name, such as `sendCopy` or `send_copy`.
	 * @return string The name, such as "Send copy".
	 */
	private static function get_readable_name( $name ): string {
		return ucfirst( strtolower( trim( (string) preg_replace( array( '/([a-z])([A-Z])/', '/[_\-\s]+/' ), array( '$1 $2', ' ' ), (string) $name ) ) ) );
	}
}
