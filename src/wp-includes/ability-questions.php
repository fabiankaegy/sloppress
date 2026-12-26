<?php
/**
 * What a person has to agree to before an agent does it, and how the question reads.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

/**
 * Adds to the abilities of WordPress when they need a person, and what they are about to do.
 *
 * It is one list, and not in the files of the abilities, so that it can be read and compared. A person has to agree when
 * others notice it at once, or when nothing brings it back: each change of who can log in, of what visitors can see at all,
 * of the settings, and each deletion. A change to the blocks of a published post or to the styles needs no question,
 * because it has a revision and a way to undo it. `'always'` is for what no setting of the site can turn off.
 *
 * @since 7.3.0
 * @access private
 *
 * @see WP_Ability::needs_person()
 * @see WP_Ability::describe()
 *
 * @param array<string, mixed> $args The arguments of the ability.
 * @param string               $name The name of the ability.
 * @return array<string, mixed> The arguments.
 */
function _wp_add_core_ability_questions( array $args, string $name ): array {
	if ( ! str_starts_with( $name, 'core/' ) ) {
		return $args;
	}

	$get     = static fn( $input, string $part, string $key ) => ( (array) ( ( (array) $input )[ $part ] ?? array() ) )[ $key ] ?? null;
	$quote   = static fn( $text ): string => '“' . _wp_shorten_for_question( $text ) . '”';
	$is_live = static fn( $status ): bool => is_string( $status ) && ( 'future' === $status || ( get_post_status_object( $status )->public ?? false ) );

	$get_post = static function ( $input ) use ( $get ): ?WP_Post {
		$id = $get( $input, 'where', 'id' );
		// Zero would be the global post.
		return is_numeric( $id ) && (int) $id > 0 ? get_post( (int) $id ) : null;
	};
	$get_user = static function ( $input ) use ( $get, $quote ): string {
		$id   = $get( $input, 'where', 'id' );
		$user = is_numeric( $id ) ? get_userdata( (int) $id ) : false;
		/* translators: 1: Name of a user. 2: Login name. */
		return $user ? sprintf( __( '%1$s (login name: %2$s)' ), $quote( $user->display_name ), $user->user_login ) : __( 'an unknown user' );
	};
	$get_term = static function ( $input ) use ( $get, $quote ): string {
		$id   = $get( $input, 'where', 'id' );
		$term = is_numeric( $id ) ? get_term( (int) $id ) : null;
		return $term instanceof WP_Term ? $quote( $term->name ) : __( 'an unknown term' );
	};

	// Into a status that visitors see, or out of it.
	$changes_what_visitors_see = static function ( $input ) use ( $get, $get_post, $is_live ): bool {
		$post   = $get_post( $input );
		$before = $post ? $post->post_status : 'draft';
		$after  = $get( $input, 'data', 'status' );
		if ( null !== $after && $after !== $before && ( $is_live( $before ) || $is_live( $after ) ) ) {
			return true;
		}
		// Another date can hide what is published, or publish it at another time. A password hides it, too.
		return $is_live( $before ) && ( null !== $get( $input, 'data', 'date' ) || null !== $get( $input, 'data', 'password' ) );
	};
	$describe_post             = static function ( $input ) use ( $get, $get_post, $is_live, $quote ): string {
		$post   = $get_post( $input );
		$title  = $quote( $post ? $post->post_title : $get( $input, 'data', 'title' ) );
		$after  = $get( $input, 'data', 'status' );
		$before = $post ? $post->post_status : 'draft';
		if ( 'future' === $after || ( $is_live( $before ) && null !== $get( $input, 'data', 'date' ) ) ) {
			$date = $get( $input, 'data', 'date' );
			/* translators: 1: Title of a post. 2: Date. */
			return is_string( $date ) ? sprintf( __( 'Publish %1$s on %2$s?' ), $title, _wp_shorten_for_question( $date ) ) : sprintf( __( 'Schedule %s?' ), $title );
		}
		if ( $is_live( $before ) && null !== $after && ! $is_live( $after ) ) {
			/* translators: %s: Title of a post. */
			return sprintf( __( 'Hide %s from visitors?' ), $title );
		}
		if ( ! $is_live( $before ) && $is_live( $after ) ) {
			/* translators: %s: Title of a post. */
			return sprintf( __( 'Publish %s?' ), $title );
		}
		if ( $is_live( $before ) && null !== $get( $input, 'data', 'password' ) ) {
			/* translators: %s: Title of a post. */
			return sprintf( '' === $get( $input, 'data', 'password' ) ? __( 'Show %s to visitors without a password?' ) : __( 'Show %s only to visitors with a password?' ), $title );
		}

		// Some sites also ask in these cases.
		if ( ! $post ) {
			/* translators: %s: Title of a post. */
			return sprintf( __( 'Add the draft %s?' ), $title );
		}
		/* translators: %s: Title of a post. */
		return sprintf( $is_live( $before ) ? __( 'Change %s, which visitors see?' ) : __( 'Change %s, which visitors do not see?' ), $title );
	};
	$describe_blocks           = static function ( $input ) use ( $is_live, $quote ): string {
		// Some are only a file of the theme.
		$post = WP_Abilities_Content_Blocks::get_post( (array) $input );
		if ( ! $post ) {
			return __( 'Change an unknown item?' );
		}
		$is_seen = $is_live( $post->post_status ) || in_array( $post->post_type, WP_Abilities_Design_Content::TYPES, true );
		return sprintf(
			/* translators: 1: Title of a post. 2: Type, such as "Page". */
			$is_seen ? __( 'Change the blocks of %1$s (%2$s), which visitors see?' ) : __( 'Change the blocks of %1$s (%2$s), which visitors do not see?' ),
			$quote( $post->post_title ),
			get_post_type_object( $post->post_type )->labels->singular_name ?? $post->post_type
		);
	};
	$describe_styles           = static function ( $input ): string {
		$parts = array();
		foreach ( (array) ( ( (array) $input )['changes'] ?? array() ) as $change ) {
			$change  = (array) $change;
			$parts[] = $change['block'] ?? $change['element'] ?? __( 'the basic styles' );
		}
		foreach ( (array) ( ( (array) $input )['tokens'] ?? array() ) as $token ) {
			$parts[] = ( (array) $token )['slug'] ?? '';
		}
		$parts = array_values( array_unique( array_filter( $parts, 'is_string' ) ) );
		/* translators: %s: List of what changes, such as "heading, core/button". */
		return $parts ? sprintf( __( 'Change the look of the whole site: %s?' ), _wp_join_for_question( array_map( '_wp_shorten_for_question', $parts ) ) ) : __( 'Change the look of the whole site?' );
	};
	$describe_fields           = static fn( $input ): string => _wp_describe_ability_input( (array) ( ( (array) $input )['data'] ?? array() ) );

	// A script can do everything that the next person who opens the page can.
	$with_code = static fn( $needs, ?callable $describe = null ): array => array(
		static fn( $input ) => _wp_find_code_in_ability_input( $input ) ? 'always' : ( is_callable( $needs ) ? $needs( $input ) : $needs ),
		static function ( $input ) use ( $describe ): string {
			$text  = $describe ? $describe( $input ) : _wp_describe_ability_input( $input );
			$found = _wp_find_code_in_ability_input( $input );
			/* translators: %s: List of HTML, such as "<script>, onclick". */
			return $found ? $text . ' ' . sprintf( __( 'It adds code to the site: %s.' ), _wp_join_for_question( array_map( '_wp_shorten_for_question', $found ) ) ) : $text;
		},
	);
	// Who can register, and what they can do then. WordPress does not offer these to abilities, but a plugin can.
	$is_about_accounts = static fn( $input ): bool => (bool) array_intersect( array_keys( (array) $input ), array( 'users_can_register', 'default_role', 'admin_email', 'new_admin_email', 'email' ) );

	$questions = array(
		// They only return something, and are not `readonly` because their input is too long for an address.
		'core/block-markup-create'   => array( false ),
		'core/block-markup-validate' => array( false ),

		// There is a way back.
		'core/content-blocks-update' => $with_code( false, $describe_blocks ),
		'core/content-blocks-undo'   => array( false, $describe_blocks ),
		'core/pattern-create'        => $with_code(
			false,
			/* translators: %s: Title of a pattern. */
			static fn( $input ): string => isset( ( (array) $input )['title'] ) ? sprintf( __( 'Add the pattern %s?' ), $quote( $input['title'] ) ) : '',
		),
		'core/styles-update'         => array( false, $describe_styles ),
		'core/term-create'           => $with_code(
			false,
			/* translators: %s: Name of a term. */
			static fn( $input ): string => sprintf( __( 'Add the term %s?' ), $quote( $get( $input, 'data', 'name' ) ) ),
		),
		// The address of a term has no redirect.
		'core/term-update'           => $with_code(
			static fn( $input ): bool => null !== $get( $input, 'data', 'slug' ),
			static fn( $input ): string => null === $get( $input, 'data', 'slug' )
				/* translators: 1: Name of a term. 2: Names and values. */
				? sprintf( __( 'Change %1$s? %2$s' ), $get_term( $input ), $describe_fields( $input ) )
				/* translators: 1: Name of a term. 2: Slug. */
				: sprintf( __( 'Change the address of %1$s to %2$s? Links to the old one stop working.' ), $get_term( $input ), $quote( $get( $input, 'data', 'slug' ) ) ),
		),

		'core/content-create'        => $with_code( $changes_what_visitors_see, $describe_post ),
		'core/content-update'        => $with_code( $changes_what_visitors_see, $describe_post ),
		// The answer has the old values.
		'core/media-update'          => $with_code(
			false,
			/* translators: %s: Names and values, such as "items.0.alt_text: A red teapot". */
			static fn( $input ): string => sprintf( __( 'Change the texts of files? %s' ), _wp_describe_ability_input( $input ) )
		),
		// It reads any address.
		'core/media-upload'          => $with_code(
			true,
			static function ( $input ): string {
				$input = (array) $input;
				unset( $input['data'] );
				/* translators: %s: Names and values, such as "url: https://example.org/teapot.jpg". */
				return sprintf( __( 'Add a file to the media library? %s' ), _wp_describe_ability_input( $input ) );
			}
		),
		'core/content-delete'        => array(
			static fn( $input ) => empty( ( (array) $input )['permanent'] ) ? true : 'always',
			static function ( $input ) use ( $get_post, $quote ): string {
				$post  = $get_post( $input );
				$title = $post ? $quote( $post->post_title ) : __( 'an unknown item' );
				return empty( ( (array) $input )['permanent'] )
					/* translators: %s: Title of a post. */
					? sprintf( __( 'Move %s to the trash?' ), $title )
					/* translators: %s: Title of a post. */
					: sprintf( __( 'Delete %s for good?' ), $title );
			},
		),
		'core/term-delete'           => array(
			'always',
			/* translators: %s: Name of a term. */
			static fn( $input ): string => sprintf( __( 'Delete %s for good?' ), $get_term( $input ) ),
		),
		'core/settings-update'       => $with_code(
			static fn( $input ) => $is_about_accounts( $input ) ? 'always' : true,
			/* translators: %s: Names and values. */
			static fn( $input ): string => sprintf( __( 'Change these settings of the site? %s' ), _wp_describe_ability_input( $input ) ),
		),
		'core/user-create'           => array(
			'always',
			/* translators: %s: Names and values, such as "username: mara". */
			static fn( $input ): string => sprintf( __( 'Add a user who can log in to this site? %s' ), $describe_fields( $input ) ),
		),
		'core/user-update'           => array(
			'always',
			/* translators: 1: Name of a user. 2: Names and values, such as "email: mara@example.org". */
			static fn( $input ): string => sprintf( __( 'Change the user %1$s? %2$s' ), $get_user( $input ), $describe_fields( $input ) ),
		),
		'core/user-delete'           => array(
			'always',
			static function ( $input ) use ( $get_user ): string {
				$heir = ( (array) $input )['reassign'] ?? null;
				$text = sprintf(
					/* translators: %s: Name of a user. */
					is_multisite() ? __( 'Remove the user %s from this site?' ) : __( 'Delete the user %s for good?' ),
					$get_user( $input )
				);
				return $text . ' ' . ( is_numeric( $heir ) && (int) $heir > 0
					/* translators: %s: Name of a user. */
					? sprintf( __( 'Their content goes to %s.' ), $get_user( array( 'where' => array( 'id' => $heir ) ) ) )
					: ( is_multisite() ? __( 'Their content stays.' ) : __( 'Their content is deleted, too.' ) ) );
			},
		),
	);

	if ( isset( $questions[ $name ] ) ) {
		$args += array(
			'needs_person'      => $questions[ $name ][0],
			'describe_callback' => $questions[ $name ][1] ?? null,
		);
	}
	return $args;
}

/**
 * Finds HTML in the input of an ability that only people with the capability `unfiltered_html` can save, such as a script.
 *
 * For somebody without it, WordPress removes the HTML when it saves, so there is nothing to ask about.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $input The input.
 * @return string[] What it is, such as `<script>`. Empty when there is none.
 */
function _wp_find_code_in_ability_input( $input ): array {
	if ( ! current_user_can( 'unfiltered_html' ) ) {
		return array();
	}
	$found = array();
	$read  = static function ( $value ) use ( &$read, &$found ): void {
		if ( is_array( $value ) || is_object( $value ) ) {
			array_map( $read, array_values( (array) $value ) );
		} elseif ( is_string( $value ) && str_contains( $value, '<' ) ) {
			array_push( $found, ...( WP_Removed_Html::find( $value, wp_kses( $value, 'post' ) ) ?? array( __( 'markup that WordPress can not compare' ) ) ) );
		}
	};
	$read( $input );
	// The start of a tag says it already.
	return array_values( array_unique( array_filter( $found, static fn( $name ) => ! str_starts_with( $name, '</' ) ) ) );
}

/**
 * Shortens a value for a question to a person.
 *
 * Tags stay, because the person has to see them. So whoever shows the text has to escape it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $value The value.
 * @return string One line of text, not escaped.
 */
function _wp_shorten_for_question( $value ): string {
	if ( is_bool( $value ) ) {
		return $value ? __( 'Yes' ) : __( 'No' );
	}
	$text = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	// Some characters have no width, or turn the direction of the text around.
	$text = trim( (string) preg_replace( '/[\s\p{C}]+/u', ' ', wp_check_invalid_utf8( $text, true ) ) );

	return mb_strlen( $text ) > 100 ? mb_substr( $text, 0, 99 ) . '…' : $text;
}

/**
 * Describes the input of an ability, for a question to a person.
 *
 * Each value is shortened on its own. Otherwise, a long first one could hide the one that matters.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $input The input.
 * @return string Such as `title: Summer menu, status: publish`.
 */
function _wp_describe_ability_input( $input ): string {
	$fields = array();
	$add    = static function ( $value, string $path ) use ( &$add, &$fields ): void {
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( is_array( $value ) && $value ) {
			foreach ( $value as $key => $item ) {
				$add( $item, '' === $path ? (string) $key : "$path.$key" );
			}
			return;
		}
		$fields[] = ( '' === $path ? '' : _wp_shorten_for_question( $path ) . ': ' ) . _wp_shorten_for_question( $value );
	};
	if ( null !== $input && array() !== $input ) {
		$add( $input, '' );
	}

	return _wp_join_for_question( $fields );
}

/**
 * Joins texts for a question to a person, and says how many are left out.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $texts The texts, each already shortened.
 * @return string One text.
 */
function _wp_join_for_question( array $texts ): string {
	$more = count( $texts ) - 30;
	$text = implode( ', ', array_slice( $texts, 0, 30 ) );
	if ( $more > 0 ) {
		/* translators: %s: Number of values. */
		$text .= ' ' . sprintf( _n( '– and %s more value that is not shown here.', '– and %s more values that are not shown here.', $more ), number_format_i18n( $more ) );
	}
	return $text;
}
