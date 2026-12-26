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
 * others notice it at once, when nothing brings it back, or when it is code: each change of who can log in, of what visitors
 * can see at all, of the settings, and each deletion. A change to the blocks of a published post or to the styles needs no
 * question, because it has a revision and a way to undo it. With code in it, it does: that runs for everybody who opens the
 * page, with all that they are allowed to do.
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
	$quote   = '_wp_quote_for_question';
	$is_live = static fn( $status ): bool => is_string( $status ) && ( 'future' === $status || ( get_post_status_object( $status )->public ?? false ) );

	$get_post  = static function ( $input ) use ( $get ): ?WP_Post {
		$id = $get( $input, 'where', 'id' );
		// Zero would be the global post.
		return is_numeric( $id ) && (int) $id > 0 ? get_post( (int) $id ) : null;
	};
	$get_title = static function ( $input ) use ( $get, $get_post, $quote ): string {
		$id   = $get( $input, 'where', 'id' );
		$type = $get( $input, 'where', 'type' );
		if ( is_string( $id ) && in_array( $type, array( 'wp_template', 'wp_template_part' ), true ) && ! is_numeric( $id ) ) {
			return $quote( get_block_template( $id, $type )->title ?? $id, $id );
		}
		$post = $get_post( $input );
		return $post ? $quote( $post->post_title, "$post->ID" ) : __( 'an unknown item' );
	};
	$get_user  = static function ( $input ) use ( $get, $quote ): string {
		$id   = $get( $input, 'where', 'id' );
		$user = is_numeric( $id ) ? get_userdata( (int) $id ) : false;
		/* translators: 1: Name of a user. 2: Login name. */
		return $user ? sprintf( __( '%1$s (login name: %2$s)' ), $quote( $user->display_name, "$user->ID" ), _wp_shorten_for_question( $user->user_login ) ) : __( 'an unknown user' );
	};
	$find_term = static function ( $input ) use ( $get ): ?WP_Term {
		$id   = $get( $input, 'where', 'id' );
		$term = is_numeric( $id ) ? get_term( (int) $id ) : null;
		return $term instanceof WP_Term ? $term : null;
	};
	$get_term  = static function ( $input ) use ( $find_term, $quote ): string {
		$term = $find_term( $input );
		return $term ? $quote( $term->name, "$term->term_id" ) : __( 'an unknown term' );
	};

	$read_date = static function ( $value ): ?DateTimeInterface {
		// The same order as in the abilities.
		foreach ( array(
			'site' => wp_timezone(),
			'gmt'  => new DateTimeZone( 'UTC' ),
		) as $name => $timezone ) {
			$text = ( (array) $value )[ $name ] ?? null;
			if ( is_string( $text ) && '' !== $text ) {
				$date = date_create_immutable( $text, $timezone );
				return $date ? $date : null;
			}
		}
		return null;
	};
	// When a post is going to be published with this input. Null when that is at once.
	$get_later   = static function ( $input ) use ( $get, $get_post, $read_date ): ?DateTimeInterface {
		$date = $get( $input, 'data', 'date' );
		$post = $get_post( $input );
		if ( null !== $date ) {
			$date = $read_date( $date );
		} else {
			$date = $post && '0000-00-00 00:00:00' !== $post->post_date_gmt ? get_post_datetime( $post, 'date', 'gmt' ) : null;
		}
		return $date && $date->getTimestamp() > time() ? $date : null;
	};
	$format_date = static fn( DateTimeInterface $date ): string => (string) wp_date( __( 'F j, Y g:i a' ), $date->getTimestamp() );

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
	// Only types without a hierarchy have a redirect from the old address.
	$breaks_links = static function ( $input ) use ( $get, $get_post ): bool {
		$post = $get_post( $input );
		if ( ! $post || 'publish' !== $post->post_status || ! is_post_type_hierarchical( $post->post_type ) ) {
			return false;
		}
		$slug   = $get( $input, 'data', 'slug' );
		$parent = $get( $input, 'data', 'parent' );
		return ( null !== $slug && $slug !== $post->post_name ) || ( null !== $parent && (int) $parent !== $post->post_parent );
	};
	$has_code     = static fn( $input ): bool => _wp_has_code( ( (array) $input )['data'] ?? null );
	/* translators: %s: Title of a post. */
	$describe_code = static fn( string $title ): string => sprintf( __( 'Add code to %s that runs for everybody who opens it?' ), $title );

	// Everything else that the same call changes. Otherwise, a person would agree to a text that they have never seen.
	$describe_more = static function ( $input, bool $is_new, bool $has_date ) use ( $quote, $format_date, $read_date ): string {
		$data = (array) ( ( (array) $input )['data'] ?? array() );
		unset( $data['status'] );
		if ( $has_date ) {
			unset( $data['date'] );
		}
		if ( $is_new ) {
			// The sentence has the title, and everything about a new item is new.
			unset( $data['type'], $data['title'], $data['content'], $data['blocks'], $data['excerpt'] );
		}
		$more = array();
		foreach ( $data as $name => $value ) {
			switch ( $name ) {
				case 'title':
					/* translators: %s: Title. */
					$more[] = sprintf( __( 'a new title %s' ), $quote( $value ) );
					break;
				case 'content':
				case 'blocks':
					$more[] = __( 'new content' );
					break;
				case 'excerpt':
					/* translators: %s: Text. */
					$more[] = sprintf( __( 'a new excerpt %s' ), $quote( $value ) );
					break;
				case 'slug':
					/* translators: %s: Slug. */
					$more[] = sprintf( __( 'the address %s' ), $quote( $value ) );
					break;
				case 'date':
					$date = $read_date( $value );
					/* translators: %s: Date. */
					$more[] = sprintf( __( 'the date %s' ), $date ? $format_date( $date ) : $quote( $value ) );
					break;
				case 'author':
					$user = get_userdata( (int) ( ( (array) $value )['id'] ?? 0 ) );
					/* translators: %s: Name of a user. */
					$more[] = sprintf( __( 'the author %s' ), $user ? $quote( $user->display_name, "$user->ID" ) : $quote( $value ) );
					break;
				case 'parent':
					/* translators: %s: Title of a page. */
					$more[] = $value ? sprintf( __( 'the parent %s' ), $quote( get_the_title( (int) $value ), (string) $value ) ) : __( 'no parent' );
					break;
				case 'password':
					// The sentence has it, or visitors do not see the post.
					break;
				default:
					$more[] = _wp_describe_ability_input( array( $name => $value ) );
			}
		}
		/* translators: %s: What changes, such as "a new title “Winter menu”, new content". */
		return $more ? ' ' . sprintf( __( 'It gets: %s.' ), implode( ', ', array_unique( $more ) ) ) : '';
	};

	$describe_post   = static function ( $input ) use ( $get, $get_post, $get_title, $get_later, $format_date, $is_live, $quote, $changes_what_visitors_see, $breaks_links, $has_code, $describe_code, $describe_more ): string {
		$post     = $get_post( $input );
		$title    = $post ? $get_title( $input ) : $quote( $get( $input, 'data', 'title' ) ?? __( '(no title)' ) );
		$before   = $post ? $post->post_status : 'draft';
		$after    = $get( $input, 'data', 'status' ) ?? $before;
		$later    = $get_later( $input );
		$password = $get( $input, 'data', 'password' );
		$has_date = false;

		// The status decides if visitors see it, and only then the date decides when.
		if ( $is_live( $before ) && ! $is_live( $after ) ) {
			/* translators: %s: Title of a post. */
			$text = sprintf( 'future' === $before ? __( 'Do not publish %s as planned?' ) : __( 'Hide %s from visitors?' ), $title );
		} elseif ( $is_live( $after ) && $changes_what_visitors_see( $input ) && $later ) {
			$has_date = true;
			/* translators: 1: Title of a post. 2: Date. */
			$text = sprintf( 'publish' === $before ? __( 'Hide %1$s from visitors until %2$s?' ) : __( 'Publish %1$s on %2$s?' ), $title, $format_date( $later ) );
		} elseif ( $is_live( $after ) && 'publish' !== $before && $changes_what_visitors_see( $input ) && ! ( 'future' === $before && 'future' === $after && null === $get( $input, 'data', 'date' ) ) ) {
			/* translators: %s: Title of a post. */
			$text = sprintf( __( 'Publish %s?' ), $title );
		} elseif ( $is_live( $before ) && null !== $password ) {
			/* translators: %s: Title of a post. */
			$text = sprintf( '' === $password ? __( 'Show %s to visitors without a password?' ) : __( 'Show %s only to visitors with a password?' ), $title );
		} elseif ( $breaks_links( $input ) ) {
			/* translators: %s: Title of a page. */
			$text = sprintf( __( 'Change the address of %s? Links to the old one stop working.' ), $title );
		} elseif ( $has_code( $input ) ) {
			return $describe_code( $title ) . $describe_more( $input, ! $post, false );
		} elseif ( ! $post ) {
			// Some sites also ask in this and the last case.
			/* translators: %s: Title of a post. */
			$text = sprintf( __( 'Add the draft %s?' ), $title );
		} else {
			/* translators: %s: Title of a post. */
			$text = sprintf( $is_live( $before ) ? __( 'Change %s, which visitors see?' ) : __( 'Change %s, which visitors do not see?' ), $title );
		}

		return $text . $describe_more( $input, ! $post, $has_date )
			. ( $has_code( $input ) ? ' ' . __( 'There is code in it that runs for everybody who opens it.' ) : '' );
	};
	$needs_for_post  = static fn( $input ): bool => $changes_what_visitors_see( $input ) || $breaks_links( $input ) || $has_code( $input );
	$describe_fields = static fn( $input ): string => _wp_describe_ability_input( (array) ( ( (array) $input )['data'] ?? array() ) );

	$questions = array(
		// They only return something, and are not `readonly` because their input is too long for an address.
		'core/block-markup-create'   => array( false ),
		'core/block-markup-validate' => array( false ),

		// There is a way back.
		'core/content-blocks-update' => array(
			static fn( $input ): bool => _wp_has_code( ( (array) $input )['edits'] ?? null ),
			static fn( $input ): string => _wp_has_code( ( (array) $input )['edits'] ?? null ) ? $describe_code( $get_title( $input ) ) : '',
		),
		'core/content-blocks-undo'   => array( false ),
		'core/pattern-create'        => array(
			'_wp_has_code',
			static function ( $input ) use ( $quote ): string {
				if ( ! isset( ( (array) $input )['title'] ) ) {
					return '';
				}
				/* translators: %s: Title of a pattern. */
				$text = _wp_has_code( $input ) ? __( 'Add the pattern %s, with code that runs for everybody who opens a page with it?' ) : __( 'Add the pattern %s?' );
				return sprintf( $text, $quote( $input['title'] ) );
			},
		),
		'core/styles-update'         => array(
			static fn( $input ): bool => _wp_has_code( $input, true ),
			static fn( $input ): string => _wp_has_code( $input, true )
				/* translators: %s: Names and values. */
				? sprintf( __( 'Change the look of the whole site with code, which can also hide something, or load it from another site? %s' ), _wp_describe_ability_input( $input ) )
				: '',
		),
		'core/media-update'          => array(
			'_wp_has_code',
			static function ( $input ) use ( $get_title, $describe_code ): string {
				$items = array_map( static fn( $item ): array => (array) $item, (array) ( ( (array) $input )['items'] ?? array() ) );
				$names = array_map( static fn( array $item ): string => $get_title( array( 'where' => $item ) ), array_slice( $items, 0, 5 ) );
				$names = implode( ', ', $names ) . ( count( $items ) > 5 ? ' …' : '' );
				return _wp_has_code( $input )
					? $describe_code( $names )
					/* translators: 1: Number of files. 2: Their names. */
					: sprintf( _n( 'Change %1$s file in the media library? %2$s', 'Change %1$s files in the media library? %2$s', count( $items ) ), number_format_i18n( count( $items ) ), $names );
			},
		),
		// It can load something from another site.
		'core/media-upload'          => array(
			true,
			static function ( $input ) use ( $quote, $describe_fields ): string {
				$input = (array) $input;
				$more  = array_diff_key( $input, array_flip( array( 'url', 'data' ) ) );
				$text  = isset( $input['url'] )
					/* translators: %s: URL. */
					? sprintf( __( 'Load %s, and add it to the media library?' ), $quote( $input['url'] ) )
					: __( 'Add a file to the media library?' );
				return trim( $text . ' ' . $describe_fields( array( 'data' => $more ) ) );
			},
		),
		'core/term-create'           => array(
			false,
			/* translators: %s: Name of a term. */
			static fn( $input ): string => sprintf( __( 'Add the term %s?' ), $quote( $get( $input, 'data', 'name' ) ) ),
		),
		// Terms have no revisions, and no redirect from an old address. Only a first description loses nothing.
		'core/term-update'           => array(
			static function ( $input ) use ( $find_term ): bool {
				$data = (array) ( ( (array) $input )['data'] ?? array() );
				$term = $find_term( $input );
				if ( $term && '' === $term->description ) {
					unset( $data['description'] );
				}
				return array() !== $data;
			},
			static fn( $input ): string => sprintf(
				null === $get( $input, 'data', 'slug' )
					/* translators: 1: Name of a term. 2: Names and values. */
					? __( 'Change %1$s? %2$s' )
					/* translators: 1: Name of a term. 2: Names and values. */
					: __( 'Change the address of %1$s? Links to the old one stop working. %2$s' ),
				$get_term( $input ),
				$describe_fields( $input )
			),
		),

		'core/content-create'        => array( $needs_for_post, $describe_post ),
		'core/content-update'        => array( $needs_for_post, $describe_post ),
		'core/content-delete'        => array(
			true,
			static function ( $input ) use ( $get_title ): string {
				$title = $get_title( $input );
				return empty( ( (array) $input )['permanent'] )
					/* translators: %s: Title of a post. */
					? sprintf( __( 'Move %s to the trash?' ), $title )
					/* translators: %s: Title of a post. */
					: sprintf( __( 'Delete %s for good?' ), $title );
			},
		),
		'core/term-delete'           => array(
			true,
			/* translators: %s: Name of a term. */
			static fn( $input ): string => sprintf( __( 'Delete %s for good?' ), $get_term( $input ) ),
		),
		'core/settings-update'       => array(
			true,
			/* translators: %s: Names and values. */
			static fn( $input ): string => sprintf( __( 'Change these settings of the site? %s' ), _wp_describe_ability_input( $input ) ),
		),
		'core/user-create'           => array(
			true,
			/* translators: %s: Names and values, such as "username: mara". */
			static fn( $input ): string => sprintf( __( 'Add a user who can log in to this site? %s' ), $describe_fields( $input ) ),
		),
		'core/user-update'           => array(
			true,
			/* translators: 1: Name of a user. 2: Names and values, such as "email: mara@example.org". */
			static fn( $input ): string => sprintf( __( 'Change the user %1$s? %2$s' ), $get_user( $input ), $describe_fields( $input ) ),
		),
		'core/user-delete'           => array(
			true,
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
 * Checks if something that is going to be saved has code in it, such as a script, a form or a shortcode.
 *
 * An agent works with the rights of a person who can often use all HTML, but the text can be from a stranger. For everybody
 * else, WordPress removes unsafe HTML when it is saved, so only shortcodes and CSS count.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $value    A text, or an array with texts and blocks.
 * @param bool  $is_style Optional. Whether the texts are values for CSS. Default false.
 * @param string $name    Optional. The key of the value. Default empty.
 * @return bool Whether it does. True when that is not clear.
 */
function _wp_has_code( $value, bool $is_style = false, string $name = '' ): bool {
	if ( is_object( $value ) ) {
		$value = (array) $value;
	}
	if ( is_array( $value ) ) {
		if ( in_array( 'core/shortcode', array( $value['name'] ?? null, $value['blockName'] ?? null ), true ) ) {
			return true;
		}
		foreach ( $value as $key => $item ) {
			// An option of a pattern can have HTML in its names, too.
			if ( _wp_has_code( $item, $is_style, (string) $key ) || _wp_has_code( (string) $key, $is_style ) ) {
				return true;
			}
		}
		return false;
	}
	if ( ! is_string( $value ) || '' === $value ) {
		return false;
	}

	require_once ABSPATH . WPINC . '/class-wp-block-markup-site-checker.php';

	if ( $is_style ) {
		return 1 === preg_match( '/[{};<\\\\]|url\s*\(|@import/i', $value );
	}
	if ( 'css' === $name || 'srcdoc' === $name ) {
		return true;
	}
	if ( preg_match( '/(?:href|link|src|url)$/i', $name ) && WP_Block_Markup_Site_Checker::is_script( $value ) ) {
		return true;
	}
	if ( str_contains( $value, '[' ) && $GLOBALS['shortcode_tags'] && preg_match( '/' . get_shortcode_regex() . '/', $value ) ) {
		return true;
	}
	if ( ! str_contains( $value, '<' ) || ! current_user_can( 'unfiltered_html' ) ) {
		return false;
	}

	$allowed   = wp_kses_allowed_html( 'post' );
	$processor = new WP_HTML_Tag_Processor( $value );
	while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
		if ( ! isset( $allowed[ strtolower( $processor->get_tag() ) ] ) ) {
			return true;
		}
		foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? array() as $attribute ) {
			if ( str_starts_with( $attribute, 'on' ) || 'srcdoc' === $attribute
				|| ( in_array( $attribute, wp_kses_uri_attributes(), true ) && WP_Block_Markup_Site_Checker::is_script( (string) $processor->get_attribute( $attribute ) ) )
			) {
				return true;
			}
		}
	}
	// Something can follow that makes a tag of it.
	if ( $processor->paused_at_incomplete_token() || str_ends_with( rtrim( $value ), '<' ) ) {
		return true;
	}

	// The attributes of blocks are JSON in a comment, where a script does not look like one.
	if ( has_blocks( $value ) ) {
		$blocks = parse_blocks( $value );
		while ( $blocks ) {
			$block = array_pop( $blocks );
			if ( 'core/shortcode' === $block['blockName'] || _wp_has_code( $block['attrs'] ) ) {
				return true;
			}
			array_push( $blocks, ...$block['innerBlocks'] );
		}
	}
	return false;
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
	$text = _wp_clean_question( $text );

	return mb_strlen( $text ) > 100 ? mb_substr( $text, 0, 99 ) . '…' : $text;
}

/**
 * Puts a value for a question to a person between quotes. There are none in it, so that it can not look like the end.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed  $value    The value.
 * @param string $fallback Optional. What to show when nobody can see anything of the value, such as its ID.
 * @return string One line of text, not escaped.
 */
function _wp_quote_for_question( $value, string $fallback = '' ): string {
	$text = _wp_shorten_for_question( $value );
	// These are letters for Unicode, but they are empty.
	if ( '' !== $fallback && '' === preg_replace( '/[\s\p{Z}\p{M}\x{115F}\x{1160}\x{2800}\x{3164}\x{FFA0}]+/u', '', $text ) ) {
		/* translators: %s: ID of an item. */
		return sprintf( __( 'the one with the ID %s' ), _wp_shorten_for_question( $fallback ) );
	}
	return '“' . str_replace( array( '“', '”', '„', '‟' ), '"', $text ) . '”';
}

/**
 * Makes one clean line of a question to a person.
 *
 * Some characters have no width, turn the direction of the text around, or start a new line. When it is too long, the
 * middle is missing, because the end can be what matters.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $text The text.
 * @return string The text, not escaped.
 */
function _wp_clean_question( string $text ): string {
	$text = trim( (string) preg_replace( '/[\s\p{C}\p{Z}]+/u', ' ', wp_check_invalid_utf8( $text, true ) ) );

	return mb_strlen( $text ) > 2000 ? mb_substr( $text, 0, 1000 ) . ' … ' . mb_substr( $text, -990 ) : $text;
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
 * @return string Such as `title: “Summer menu”, status: “publish”`.
 */
function _wp_describe_ability_input( $input ): string {
	$fields = array();
	$names  = array();
	$add    = static function ( $value, string $path ) use ( &$add, &$fields, &$names ): void {
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( is_array( $value ) && $value ) {
			foreach ( $value as $key => $item ) {
				$add( $item, '' === $path ? (string) $key : "$path.$key" );
			}
			return;
		}
		// A value must not look like another field.
		$name     = str_replace( array( '“', '”' ), '"', _wp_shorten_for_question( $path ) );
		$fields[] = ( '' === $name ? '' : "$name: " ) . _wp_quote_for_question( $value );
		$names[]  = trim( (string) preg_replace( '/(^|\.)\d+(?=\.|$)/', '', $name ), '.' );
	};
	if ( null !== $input && array() !== $input ) {
		$add( $input, '' );
	}

	$more = count( $fields ) - 30;
	$text = implode( ', ', array_slice( $fields, 0, 30 ) );
	if ( $more > 0 ) {
		/* translators: %s: Number of values. */
		$text .= ' ' . sprintf( _n( '– and %s more value that is not shown here.', '– and %s more values that are not shown here.', $more ), number_format_i18n( $more ) );

		// The one that matters can be the last one.
		$hidden = array_filter( array_unique( array_slice( $names, 30 ) ) );
		if ( $hidden ) {
			/* translators: %s: Names of values. */
			$text .= ' ' . sprintf( __( 'Their names: %s' ), implode( ', ', array_slice( $hidden, 0, 50 ) ) . ( count( $hidden ) > 50 ? ' …' : '' ) );
		}
	}
	return $text;
}
