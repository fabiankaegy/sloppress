<?php
/**
 * What a person has to agree to before an agent does it, and how the question reads.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

/**
 * Whether an update of an item only has what is there already. An app or a model can send that.
 *
 * Nobody is asked about such an update, and it is not saved: a save has a new date, which visitors and feeds can see.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $post The item as it is.
 * @param array   $data The `data` of `core/content-update`.
 * @return bool Whether nothing would be different.
 */
function _wp_is_content_unchanged( WP_Post $post, array $data ): bool {
	foreach ( $data as $field => $value ) {
		$name     = 'slug' === $field ? 'post_name' : "post_$field";
		$is_known = in_array( $field, array( 'title', 'content', 'excerpt', 'status', 'slug', 'parent' ), true );
		if ( ! $is_known || ! is_scalar( $value ) || (string) $value !== (string) $post->$name ) {
			return false;
		}
	}
	return array() !== $data;
}

/**
 * Adds to the abilities of WordPress when they need a person, and what they are about to do.
 *
 * It is one list, and not in the files of the abilities, so that it can be read and compared. A person has to agree when
 * others notice it at once, or when nothing brings it back: each change of who can log in, of what visitors can see at all,
 * of the settings, and each deletion.
 *
 * A change to something that visitors see needs a yes for each item, and that counts for the next changes to the same item,
 * see WP_Ability::get_approval_scope(). Drafts need none. What loads something from another server always needs one, and
 * unsafe HTML is refused, see WP_Ability_Content_Check.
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
	$format_date = static function ( DateTimeInterface $date ): string {
		$text = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date->getTimestamp() );
		// The format of the site can be without a year.
		return str_contains( $text, (string) wp_date( 'Y', $date->getTimestamp() ) ) ? $text : (string) wp_date( 'Y-m-d H:i', $date->getTimestamp() );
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
	$check        = static fn( $input ): WP_Ability_Content_Check => WP_Ability_Content_Check::get( $name, $input );
	// An item that visitors see, for which one yes is enough. Templates, menus and synced patterns are part of pages.
	$get_public_item = static function ( $input ): ?WP_Post {
		$post = is_array( $input ) && is_array( $input['where'] ?? null ) ? WP_Abilities_Content_Blocks::get_post( $input ) : null;
		return $post && ( in_array( $post->post_type, WP_Abilities_Design_Content::TYPES, true ) || ( get_post_status_object( $post->post_status )->public ?? false ) ) ? $post : null;
	};

	// The question itself says what visitors see. Any other change of the status, such as to a review, is not in it.
	$get_status     = static fn( $status ): string => get_post_status_object( (string) $status )->label ?? (string) $status;
	$has_new_status = static function ( $input ) use ( $get, $get_post, $is_live ): bool {
		$post  = $get_post( $input );
		$after = $get( $input, 'data', 'status' );
		return $post && is_string( $after ) && $after !== $post->post_status && ! $is_live( $post->post_status ) && ! $is_live( $after );
	};

	// Everything else that the same call changes. Otherwise, a person would agree to a text that they have never seen.
	$describe_more = static function ( $input, bool $is_new, bool $has_date ) use ( $quote, $format_date, $read_date, $has_new_status, $get_status ): string {
		$data = (array) ( ( (array) $input )['data'] ?? array() );
		if ( ! $has_new_status( $input ) ) {
			unset( $data['status'] );
		}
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
				case 'status':
					/* translators: %s: Name of a status, such as "Pending". */
					$more[] = sprintf( __( 'the status %s' ), $quote( $get_status( $value ) ) );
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

	// The same as the sentence, but in parts: for a list, where the question is above all lines. See WP_Ability::get_question_parts().
	$get_kind    = static fn( WP_Post $post ): string => str_starts_with( determine_locale(), 'en' ) ? mb_strtolower( get_post_type_object( $post->post_type )->labels->name ) : get_post_type_object( $post->post_type )->labels->name;
	$get_parts   = static function ( WP_Post $post, string $question, string $title, array $changes, string $notes ) use ( $get_kind ): array {
		$around = explode( $title, $question, 2 );
		$type   = get_post_type_object( $post->post_type )->labels->singular_name;
		return array(
			'question' => array( $around[0], $around[1] ?? '' ),
			// A pattern or a template is on many pages, so a question about one thing says what it is.
			/* translators: 1: Title of an item. 2: What it is, such as "Page". */
			'heading'  => $around[0] . sprintf( __( '%1$s (%2$s)' ), $title, $type ) . ( $around[1] ?? '' ),
			'kind'     => $get_kind( $post ),
			'type'     => $type,
			'item'     => _wp_name_for_question( $post->post_title, "$post->ID" ),
			'changes'  => $changes,
			'notes'    => trim( $notes ),
		);
	};
	$get_changes = static function ( $input, WP_Post $post, bool $has_date ) use ( $format_date, $read_date, $has_new_status, $get_status ): array {
		$data = (array) ( ( (array) $input )['data'] ?? array() );
		unset( $data['password'] );
		if ( ! $has_new_status( $input ) ) {
			unset( $data['status'] );
		}
		if ( $has_date ) {
			unset( $data['date'] );
		}
		// Two people or pages can have the same name.
		$get_names = static function ( string $from, string $to, int $old, int $new ): array {
			$from = $old ? _wp_name_for_question( $from, "$old" ) : __( 'None' );
			$to   = $new ? _wp_name_for_question( $to, "$new" ) : __( 'None' );
			return $from === $to ? array( "$from (ID $old)", "$to (ID $new)" ) : array( $from, $to );
		};
		$get_title = static fn( int $id ): string => $id ? get_post( $id )->post_title ?? '' : '';
		$get_name  = static fn( int $id ): string => get_userdata( $id )->display_name ?? '';
		$changes   = array();
		foreach ( $data as $name => $value ) {
			switch ( $name ) {
				case 'title':
					$changes[] = array( __( 'Title' ), $post->post_title, $value );
					break;
				case 'content':
					$changes[] = array( __( 'Content' ), $post->post_content, $value );
					break;
				case 'excerpt':
					$changes[] = array( __( 'Excerpt' ), $post->post_excerpt, $value );
					break;
				case 'status':
					$changes[] = array( __( 'Status' ), $get_status( $post->post_status ), $get_status( $value ) );
					break;
				case 'slug':
					$changes[] = array( __( 'Address' ), $post->post_name, $value );
					break;
				case 'date':
					$old = date_create_immutable( $post->post_date, wp_timezone() );
					$new = $read_date( $value );
					if ( ! $old || ! $new ) {
						$changes[] = array( __( 'Date' ), $post->post_date, $value );
					} elseif ( $old->getTimestamp() !== $new->getTimestamp() ) {
						$is_same   = $format_date( $old ) === $format_date( $new );
						$changes[] = array( __( 'Date' ), $is_same ? wp_date( 'Y-m-d H:i:s', $old->getTimestamp() ) : $format_date( $old ), $is_same ? wp_date( 'Y-m-d H:i:s', $new->getTimestamp() ) : $format_date( $new ) );
					}
					break;
				case 'author':
					$old = (int) $post->post_author;
					$new = (int) ( ( (array) $value )['id'] ?? 0 );
					if ( $old !== $new ) {
						$changes[] = array( __( 'Author' ), ...$get_names( $get_name( $old ), $get_name( $new ), $old, $new ) );
					}
					break;
				case 'parent':
					$old = (int) $post->post_parent;
					$new = (int) $value;
					if ( $old !== $new ) {
						$changes[] = array( __( 'Parent' ), ...$get_names( $get_title( $old ), $get_title( $new ), $old, $new ) );
					}
					break;
				default:
					$changes[] = array( '', '', _wp_describe_ability_input( array( $name => $value ) ) );
			}
		}
		$result = array();
		foreach ( $changes as list( $label, $from, $to ) ) {
			$from = (string) $from;
			$to   = is_scalar( $to ) ? (string) $to : (string) wp_json_encode( $to );
			// The values decide, and not how they look: a change that looks the same is still one.
			if ( $from !== $to ) {
				list( $from, $to ) = _wp_get_difference( $from, $to );
				$result[]          = compact( 'label', 'from', 'to' );
			}
		}
		return $result;
	};

	$describe_post = static function ( $input ) use ( $get, $get_post, $get_title, $get_later, $format_date, $is_live, $quote, $changes_what_visitors_see, $breaks_links, $check, $describe_more, $get_parts, $get_changes ): array {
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
			$text   = sprintf( 'future' === $before ? __( 'Do not publish %s as planned?' ) : __( 'Hide %s from visitors?' ), $title );
			$button = 'future' === $before ? __( 'Do not publish' ) : __( 'Hide' );
		} elseif ( $is_live( $after ) && $changes_what_visitors_see( $input ) && $later ) {
			$has_date = true;
			/* translators: 1: Title of a post. 2: Date. */
			$text   = sprintf( 'publish' === $before ? __( 'Hide %1$s from visitors until %2$s?' ) : __( 'Publish %1$s on %2$s?' ), $title, $format_date( $later ) );
			$button = 'publish' === $before ? __( 'Hide' ) : __( 'Schedule' );
		} elseif ( $is_live( $after ) && 'publish' !== $before && $changes_what_visitors_see( $input ) && ! ( 'future' === $before && 'future' === $after && null === $get( $input, 'data', 'date' ) ) ) {
			/* translators: %s: Title of a post. */
			$text   = sprintf( __( 'Publish %s?' ), $title );
			$button = __( 'Publish' );
		} elseif ( $is_live( $before ) && null !== $password ) {
			/* translators: %s: Title of a post. */
			$text   = sprintf( '' === $password ? __( 'Show %s to visitors without a password?' ) : __( 'Show %s only to visitors with a password?' ), $title );
			$button = '' === $password ? __( 'Show' ) : __( 'Protect' );
		} elseif ( $breaks_links( $input ) ) {
			/* translators: %s: Title of a page. */
			$text   = sprintf( __( 'Change the address of %s? Links to the old one stop working.' ), $title );
			$button = __( 'Change address' );
		} elseif ( ! $post ) {
			// Some sites also ask in this and the last case.
			/* translators: %s: Title of a post. */
			$text   = sprintf( __( 'Add the draft %s?' ), $title );
			$button = __( 'Add draft' );
		} else {
			/* translators: %s: Title of a post. */
			$text   = sprintf( $is_live( $before ) ? __( 'Change %s, which visitors see?' ) : __( 'Change %s, which visitors do not see?' ), $title );
			$button = __( 'Change' );
		}

		$notes = $check( $input )->describe();
		return array(
			$text . $describe_more( $input, ! $post, $has_date ) . $notes,
			$button,
			$post ? $get_parts( $post, $text, $title, $get_changes( $input, $post, $has_date ), $notes ) : null,
		);
	};
	$changes_nothing = static function ( $input ) use ( $get_post ): bool {
		$post = $get_post( $input );
		return $post && _wp_is_content_unchanged( $post, (array) ( ( (array) $input )['data'] ?? array() ) );
	};
	$needs_for_post  = static fn( $input ): bool => $changes_what_visitors_see( $input ) || $breaks_links( $input ) || $check( $input )->needs_person() || ( ! $changes_nothing( $input ) && $get_public_item( $input ) );
	$get_scope       = static function ( $input ) use ( $get, $changes_what_visitors_see, $breaks_links, $check, $get_public_item ): ?string {
		$post = $changes_what_visitors_see( $input ) || $breaks_links( $input ) || $check( $input )->needs_person() || null !== $get( $input, 'data', 'author' ) ? null : $get_public_item( $input );
		// One that is only a file has no ID yet, and gets one with the first change.
		return $post ? 'change:' . $post->post_type . ':' . ( in_array( $post->post_type, WP_Abilities_Design_Content::TYPES, true ) && '' !== $post->post_name ? $post->post_name : $post->ID ) : null;
	};

	$describe_blocks = static function ( $input ) use ( $get, $quote, $get_public_item, $check, $get_parts ) {
		$post = is_array( $input ) && is_array( $input['where'] ?? null ) ? WP_Abilities_Content_Blocks::get_post( $input ) : null;
		if ( ! $post ) {
			return '';
		}
		/* translators: 1: Title of a post. 2: Type, such as "Page". */
		$text = sprintf( $get_public_item( $input ) ? __( 'Change %1$s (%2$s), which visitors see?' ) : __( 'Change %1$s (%2$s), which visitors do not see?' ), $quote( $post->post_title, "$post->ID" ), get_post_type_object( $post->post_type )->labels->singular_name );
		// In a list, the kind is in the heading.
		$title = $quote( $post->post_title, "$post->ID" );
		/* translators: %s: Title of a post. */
		$question = sprintf( $get_public_item( $input ) ? __( 'Change %s, which visitors see?' ) : __( 'Change %s, which visitors do not see?' ), $title );
		if ( isset( $input['revision'] ) ) {
			$undo = __( 'It takes the last change back.' );
			return array( "$text $undo", '', $get_parts( $post, $question, $title, array(), $undo ) );
		}

		$titles = array();
		$blocks = WP_Block_Markup::read( $post->post_content, null, $post->post_type );
		$blocks = is_wp_error( $blocks ) ? array() : $blocks;
		while ( $blocks ) {
			$block                   = array_pop( $blocks );
			$titles[ $block['ref'] ] = trim( ( WP_Block_Type_Registry::get_instance()->get_registered( $block['name'] ?? '' )->title ?? $block['name'] ?? 'HTML' ) . ' ' . ( $block['text'] ?? '' ) );
			array_push( $blocks, ...( $block['innerBlocks'] ?? array() ) );
		}

		$changes = array();
		$parts   = array();
		foreach ( (array) ( $input['edits'] ?? array() ) as $edit ) {
			$edit = (array) $edit;
			if ( 'replace' === ( $edit['action'] ?? '' ) ) {
				list( $from, $to ) = _wp_get_difference( (string) ( $edit['find'] ?? '' ), (string) ( $edit['replace'] ?? '' ) );
				/* translators: 1: Old text. 2: New text. */
				$changes[] = sprintf( __( 'replace %1$s with %2$s' ), $quote( $from ), $quote( $to ) );
				$parts[]   = array( 'label' => '' ) + compact( 'from', 'to' );
				continue;
			}
			// The reference of a block says nothing to a person, so its text does.
			foreach ( array( 'ref', 'to' ) as $key ) {
				if ( isset( $edit[ $key ] ) ) {
					$edit[ $key ] = $titles[ $edit[ $key ] ] ?? $edit[ $key ];
				}
			}
			$changes[] = _wp_describe_ability_input( $edit );
			$parts[]   = array(
				'label' => '',
				'from'  => '',
				'to'    => end( $changes ),
			);
		}
		$more  = count( $changes ) - 10;
		$notes = '';
		$text .= ' ' . implode( '; ', array_slice( $changes, 0, 10 ) );
		if ( $more > 0 ) {
			/* translators: %s: Number of changes. */
			$notes = ' ' . sprintf( _n( '– and %s more change.', '– and %s more changes.', $more ), number_format_i18n( $more ) );
		}
		$notes .= $check( $input )->describe();
		return array( $text . $notes, '', $get_parts( $post, $question, $title, array_slice( $parts, 0, 10 ), $notes ) );
	};
	$describe_fields = static fn( $input ): string => _wp_describe_ability_input( (array) ( ( (array) $input )['data'] ?? array() ) );

	$questions = array(
		// They only return something, and are not `readonly` because their input is too long for an address.
		'core/block-markup-create'        => array( false ),
		'core/block-markup-validate'      => array( false ),
		// It brings back what a person had, and asks on its own before that publishes something.
		'core/change-undo'                => array( false ),
		// A note for whoever builds the site. Visitors see nothing of it.
		'core/gap-record'                 => array( false ),

		'core/content-blocks-update'      => array( $needs_for_post, $describe_blocks, $get_scope ),
		'core/content-blocks-undo'        => array( $needs_for_post, $describe_blocks, $get_scope ),
		// It asks once for all of them on its own, and says there what WP_Ability_Content_Check finds.
		'core/content-blocks-update-many' => array( false ),
		'core/value-update'               => array( false ),
		'core/styles-update'              => array(
			true,
			static function ( $input ) use ( $check ): string {
				$input = (array) $input;
				return isset( $input['undo'] )
					? __( 'Take the last change to the look of the whole site back?' )
					/* translators: %s: Names and values. */
					: sprintf( __( 'Change the look of the whole site? %s' ), _wp_describe_ability_input( $input ) ) . $check( $input )->describe();
			},
			static fn( $input ): ?string => $check( $input )->needs_person() ? null : 'change:styles',
		),
		// The blocks look the same in all places.
		'core/pattern-create'             => array(
			static fn( $input ): bool => $check( $input )->needs_person(),
			static fn( $input ): string => isset( ( (array) $input )['title'] )
				/* translators: %s: Title of a pattern. */
				? sprintf( __( 'Turn blocks into the pattern %s, and use it in all of their places?' ), $quote( ( (array) $input )['title'] ) ) . $check( $input )->describe()
				: '',
		),
		'core/media-update'               => array(
			static function ( $input ) use ( $check ): bool {
				$posts = array_merge( array(), ...array_map( static fn( $item ): array => (array) ( ( (array) $item )['featured_image_for'] ?? array() ), array_values( (array) ( ( (array) $input )['items'] ?? array() ) ) ) );
				return $check( $input )->needs_person() || array_filter( $posts, static fn( $id ): bool => 'publish' === get_post_status( (int) $id ) );
			},
			static fn( $input ): string => sprintf(
				/* translators: %s: Names and values. */
				__( 'Change files in the media library? %s' ),
				_wp_describe_ability_input( ( (array) $input )['items'] ?? array() )
			) . $check( $input )->describe(),
		),
		// It can load something from another site.
		'core/media-upload'               => array(
			true,
			static function ( $input ) use ( $quote, $describe_fields, $check ): string {
				$input = (array) $input;
				$more  = array_diff_key( $input, array_flip( array( 'url', 'data' ) ) );
				$text  = isset( $input['url'] )
					/* translators: %s: URL. */
					? sprintf( __( 'Load %s, and add it to the media library?' ), $quote( $input['url'] ) )
					: __( 'Add a file to the media library?' );
				return trim( $text . ' ' . $describe_fields( array( 'data' => $more ) ) ) . $check( $input )->describe();
			},
		),
		'core/term-create'                => array(
			false,
			/* translators: %s: Name of a term. */
			static fn( $input ): string => sprintf( __( 'Add the term %s?' ), $quote( $get( $input, 'data', 'name' ) ) ),
		),
		// Terms have no revisions, and no redirect from an old address. Only a first description loses nothing.
		'core/term-update'                => array(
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

		'core/content-create'             => array( $needs_for_post, $describe_post ),
		'core/content-update'             => array( $needs_for_post, $describe_post, $get_scope ),
		'core/content-delete'             => array(
			static fn( $input ) => empty( ( (array) $input )['permanent'] ) ? true : 'always',
			static function ( $input ) use ( $get_title, $get_post, $get_parts ): array {
				$title = $get_title( $input );
				$post  = $get_post( $input );
				$text  = empty( ( (array) $input )['permanent'] )
					/* translators: %s: Title of a post. */
					? sprintf( __( 'Move %s to the trash?' ), $title )
					/* translators: %s: Title of a post. */
					: sprintf( __( 'Delete %s for good?' ), $title );
				return array( $text, '', $post ? $get_parts( $post, $text, $title, array(), '' ) : null );
			},
		),
		'core/term-delete'                => array(
			'always',
			/* translators: %s: Name of a term. */
			static fn( $input ): string => sprintf( __( 'Delete %s for good?' ), $get_term( $input ) ),
		),
		'core/settings-update'            => array(
			// Who can register with which role, and the address that can get a new password for the administrator.
			static fn( $input ) => _wp_has_powerful_setting( array_keys( (array) ( ( (array) $input )['data'] ?? array() ) ) ) ? 'always' : true,
			/* translators: %s: Names and values. */
			static fn( $input ): string => sprintf( __( 'Change these settings of the site? %s' ), _wp_describe_ability_input( $input ) ),
		),
		'core/user-create'                => array(
			'always',
			/* translators: %s: Names and values, such as "username: mara". */
			static fn( $input ): string => sprintf( __( 'Add a user who can log in to this site? %s' ), $describe_fields( $input ) ),
		),
		'core/user-update'                => array(
			'always',
			/* translators: 1: Name of a user. 2: Names and values, such as "email: mara@example.org". */
			static fn( $input ): string => sprintf( __( 'Change the user %1$s? %2$s' ), $get_user( $input ), $describe_fields( $input ) ),
		),
		'core/user-delete'                => array(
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

	// What the button says that agrees. Those of posts depend on what happens.
	$buttons = array(
		'core/content-blocks-update' => __( 'Change' ),
		'core/content-blocks-undo'   => __( 'Undo' ),
		'core/content-delete'        => static fn( $input ): string => empty( ( (array) $input )['permanent'] ) ? __( 'Move to trash' ) : __( 'Delete permanently' ),
		'core/styles-update'         => static fn( $input ): string => isset( ( (array) $input )['undo'] ) ? __( 'Undo' ) : __( 'Change styles' ),
		'core/pattern-create'        => __( 'Create pattern' ),
		'core/media-update'          => __( 'Change' ),
		'core/media-upload'          => __( 'Add file' ),
		'core/term-create'           => __( 'Add' ),
		'core/term-update'           => __( 'Change' ),
		'core/term-delete'           => __( 'Delete permanently' ),
		'core/settings-update'       => __( 'Change settings' ),
		'core/user-create'           => __( 'Add user' ),
		'core/user-update'           => __( 'Change user' ),
		'core/user-delete'           => is_multisite() ? __( 'Remove user' ) : __( 'Delete user' ),
	);
	if ( isset( $buttons[ $name ], $questions[ $name ][1] ) ) {
		$describe              = $questions[ $name ][1];
		$button                = $buttons[ $name ];
		$questions[ $name ][1] = static function ( $input ) use ( $describe, $button ): array {
			$described = (array) $describe( $input );
			return array( $described[0] ?? '', $button instanceof Closure ? $button( $input ) : $button, $described[2] ?? null );
		};
	}

	if ( isset( $questions[ $name ] ) ) {
		$args += array(
			'needs_person'            => $questions[ $name ][0],
			'describe_callback'       => $questions[ $name ][1] ?? null,
			'approval_scope_callback' => $questions[ $name ][2] ?? null,
		);
	}

	if ( in_array( $name, WP_Ability_Content_Check::ABILITIES, true ) && is_callable( $args['execute_callback'] ?? null ) ) {
		$execute                  = $args['execute_callback'];
		$args['execute_callback'] = static fn( $input = null ) => $check( $input )->get_error() ?? $execute( $input );

		// Nobody should agree to something that can not happen. Code that a filter allows always needs a person.
		$needs                = $args['needs_person'];
		$args['needs_person'] = static function ( $input ) use ( $check, $needs ) {
			if ( $check( $input )->get_error() ) {
				return false;
			}
			return $check( $input )->has_code() ? 'always' : ( is_callable( $needs ) ? $needs( $input ) : $needs );
		};
	}
	return $args;
}

/**
 * Checks if one of these settings can give somebody power over the site: who can register with which role, and the address
 * that gets a new password for the administrator, and the address of the site, which also decides where its scripts come from.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array<int|string> $names Names of settings, as an ability or the REST API calls them.
 * @return bool Whether there is one.
 */
function _wp_has_powerful_setting( array $names ): bool {
	$options  = array( 'users_can_register', 'default_role', 'admin_email', 'new_admin_email', 'email', 'siteurl', 'home', 'url' );
	$settings = get_registered_settings();
	foreach ( $options as $option ) {
		// The name can be another one than the one of the option.
		foreach ( array( 'show_in_rest', 'show_in_abilities' ) as $place ) {
			$options[] = $settings[ $option ][ $place ]['name'] ?? $option;
		}
	}
	return (bool) array_intersect( array_map( 'strtolower', array_map( 'strval', $names ) ), array_map( 'strtolower', $options ) );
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
 * Returns a name for a question to a person, or the ID when nobody can see anything of the name.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed  $value The name.
 * @param string $id    The ID.
 * @return string One line of text, not escaped.
 */
function _wp_name_for_question( $value, string $id ): string {
	$text = _wp_shorten_for_question( $value );
	// These are letters for Unicode, but they are empty.
	if ( '' === preg_replace( '/[\s\p{Z}\p{M}\x{115F}\x{1160}\x{2800}\x{3164}\x{FFA0}]+/u', '', $text ) ) {
		/* translators: %s: ID of an item. */
		return sprintf( __( 'the one with the ID %s' ), _wp_shorten_for_question( $id ) );
	}
	return $text;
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
	if ( '' !== $fallback ) {
		$name = _wp_name_for_question( $value, $fallback );
		if ( $name !== $text ) {
			return $name;
		}
	}
	return '“' . str_replace( array( '“', '”', '„', '‟' ), '"', $text ) . '”';
}

/**
 * Makes one line of a text, without characters that nobody sees or that turn its direction around.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $text The text.
 * @return string The text, not escaped.
 */
function _wp_scrub_question( string $text ): string {
	return trim( (string) preg_replace( '/[\s\p{C}\p{Z}]+/u', ' ', wp_check_invalid_utf8( $text, true ) ) );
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
	$text = _wp_scrub_question( $text );

	return mb_strlen( $text ) > 2000 ? mb_substr( $text, 0, 1000 ) . ' … ' . mb_substr( $text, -990 ) : $text;
}

/**
 * Checks and cleans the parts of a question, which can come from a plugin.
 *
 * A screen shows them in place of the sentence. So they do not count when something in them is not a text, or when they
 * have no change and no note although the sentence says more than the question.
 *
 * @since 7.3.0
 * @access private
 *
 * @see WP_Ability::get_question_parts()
 *
 * @param mixed  $parts    The parts.
 * @param string $sentence The whole sentence, clean.
 * @return array<string, mixed>|null The parts with all of their keys, or null when only the sentence counts.
 */
function _wp_clean_question_parts( $parts, string $sentence ): ?array {
	if ( ! is_array( $parts ) || ( ! isset( $parts['heading'] ) && ! isset( $parts['question'], $parts['item'] ) ) ) {
		return null;
	}
	$parts   += array(
		'question' => array( '', '' ),
		'kind'     => '',
		'type'     => '',
		'item'     => '',
		'changes'  => array(),
		'notes'    => '',
	);
	$is_clean = true;
	$clean    = static function ( $value ) use ( &$is_clean ): string {
		$is_clean = $is_clean && is_scalar( $value );
		return $is_clean ? _wp_clean_question( (string) $value ) : '';
	};
	if ( ! is_array( $parts['question'] ) || ! is_array( $parts['changes'] ) ) {
		return null;
	}
	// The spaces around the name have to stay.
	$parts['question'] = array_map( static fn( $text ): string => mb_substr( $clean( is_scalar( $text ) ? "|$text|" : $text ), 1, -1 ), array( $parts['question'][0] ?? '', $parts['question'][1] ?? '' ) );
	foreach ( array( 'kind', 'type', 'item', 'notes' ) as $key ) {
		$parts[ $key ] = $clean( $parts[ $key ] );
	}
	$parts['heading'] = $clean( $parts['heading'] ?? $parts['question'][0] . _wp_quote_for_question( $parts['item'] ) . $parts['question'][1] );
	foreach ( $parts['changes'] as $index => $change ) {
		if ( ! is_array( $change ) ) {
			return null;
		}
		$parts['changes'][ $index ] = array(
			'label' => $clean( $change['label'] ?? '' ),
			'from'  => $clean( $change['from'] ?? '' ),
			'to'    => $clean( $change['to'] ?? '' ),
		);
	}
	$parts['changes'] = array_values( $parts['changes'] );

	// Only the question says what kind of thing it is.
	$without_type = static fn( string $text ): string => '' === $parts['type'] ? $text : str_replace( " ({$parts['type']})", '', $text );
	$is_all       = $parts['changes'] || '' !== $parts['notes'] || $without_type( $parts['heading'] ) === $without_type( $sentence );
	return $is_clean && '' !== $parts['heading'] && $is_all ? $parts : null;
}

/**
 * Finds what is different between two texts, for a question to a person.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $from The old text.
 * @param string $to   The new text.
 * @return string[] The different part of each, with some words around it when the texts are long. Not escaped.
 */
function _wp_get_difference( string $from, string $to ): array {
	$texts = array( $from, $to );
	$from  = _wp_scrub_question( $from );
	$to    = _wp_scrub_question( $to );
	if ( $from === $to && $texts[0] !== $texts[1] ) {
		// Only something that nobody sees is different, such as a line break. This shows it as `\n`.
		list( $from, $to ) = array_map( static fn( string $text ): string => trim( (string) wp_json_encode( $text, JSON_UNESCAPED_SLASHES ), '"' ), $texts );
	}
	if ( $from === $to || max( mb_strlen( $from ), mb_strlen( $to ) ) <= 100 ) {
		return array( $from, $to );
	}
	$old   = mb_str_split( $from );
	$new   = mb_str_split( $to );
	$least = min( count( $old ), count( $new ) );
	for ( $start = 0; $start < $least && $old[ $start ] === $new[ $start ]; ) {
		++$start;
	}
	for ( $end = 0; $end < $least - $start && $old[ count( $old ) - 1 - $end ] === $new[ count( $new ) - 1 - $end ]; ) {
		++$end;
	}
	$start = max( 0, $start - 20 );
	$end   = max( 0, $end - 20 );
	$cut   = static function ( array $all ) use ( $start, $end ): string {
		$text = implode( '', array_slice( $all, $start, count( $all ) - $start - $end ) );
		return ( $start ? '…' : '' ) . _wp_shorten_for_question( $text ) . ( $end ? '…' : '' );
	};
	return array( $cut( $old ), $cut( $new ) );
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
			// A list of texts has its name once: `roles: “editor”, “author”`.
			$is_plain = '' !== $path && array_is_list( $value ) && ! array_filter( $value, static fn( $item ): bool => is_array( $item ) || is_object( $item ) );
			foreach ( $value as $key => $item ) {
				if ( ! $is_plain ) {
					$add( $item, '' === $path ? (string) $key : "$path.$key" );
				} elseif ( 0 === $key ) {
					$add( $item, $path );
				} else {
					$fields[] = _wp_quote_for_question( $item );
					$names[]  = end( $names );
				}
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
