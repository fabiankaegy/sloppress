<?php
/**
 * Translations for texts that the language pack only has in another place, or with other capitals.
 *
 * A language pack has a file for each script of WordPress.org, by its path. It has none for the scripts that are only
 * here, such as the ones of the admin app, and does not know that a text moved to another script. Most of these texts
 * have a translation in another file, so this looks for them there.
 *
 * The same goes for the texts of PHP that WordPress.org has as "Site Title", and that are "Site title" here.
 *
 * The build lists the texts of PHP and of all scripts in `assets/script-texts.php`, see `tools/slopfork/script-texts.js`.
 * Nothing here runs in English.
 *
 * @package WordPress
 * @subpackage i18n
 * @since 7.3.0
 */

/**
 * Short forms for sentences that would only be half translated.
 *
 * Into these goes a text that has a translation, such as the name of a post type: "Showing 20 of 650 Beiträge". Until
 * the sentence has a translation, other languages get what is here. A part in braces is a text of WordPress, and the
 * short form only counts when all of them have a translation.
 *
 * @since 7.3.0
 * @access private
 */
const WP_SHORT_TEXTS = array(
	'Showing %1$s of %2$s'                          => '%2$s',
	'Move %s to the trash?'                         => '{Move to Trash}: %s?',
	'%s will be deleted. You can’t undo this.'      => '{Delete Permanently}: %s',
	'%s to add'                                     => '{Add}: %s',
	'Search %s'                                     => '{Search}: %s',
	'Options for %s'                                => '{Options}: %s',
	'Actions for %s'                                => '{Actions}: %s',
	'Add below %s'                                  => '{Add after}: %s',
	// The button also says whether it is open.
	'Expand %s'                                     => '%s',
	'Collapse %s'                                   => '%s',
	'Modified: %s'                                  => '{Last Modified}: %s',
	'Scheduled: %s'                                 => '{Scheduled}: %s',
	'Published: %s'                                 => '{Published}: %s',
	'Updated %s ago'                                => '{Last Updated:} {%s ago}',
	'%s (Required)'                                 => '%s {(required)}',
	'%s (Optional)'                                 => '%s ({Optional})',
	'%s italic'                                     => '%s {Italic}',
	'%s, on all pages'                              => '%s',
	'Shown in %s'                                   => '%s',
	'%s. Visitors do not see this item.'            => '%s',
	'%s. Visitors see this item, but not the page.' => '%s',
	// What a list has, next to its title.
	'%s person'                                     => '{%s user}',
	'%s file'                                       => '{%s item}',
	'%s request'                                    => '{%s item}',
	'%s theme'                                      => '{%s themes}',
	'%s font'                                       => '%s {Font}',
	'%s fonts'                                      => '%s {Fonts}',
	'%s setting'                                    => '%s {Settings}',
	'%s settings'                                   => '%s {Settings}',
	// Formats of dates, which otherwise have the words of one language in the order of another.
	'M j'                                           => '{M jS}',
	'M j, Y'                                        => '{M jS Y}',
	'D, M j, Y'                                     => '{l, M j, Y}',
);

/**
 * Returns the translations that a script gets from other files, for a language file of the script.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string|null $handle The handle of a script, or the ID of a script module. Null for the rules for plurals.
 * @return string The translations as JSON, without the braces around them. Empty if there are none.
 */
function _wp_get_borrowed_script_translations( $handle ) {
	$all = _wp_get_borrowed_translations();
	if ( null === $handle ) {
		return $all['header'] ?? '';
	}
	$src = wp_scripts()->registered[ $handle ]->src ?? wp_script_modules()->get_registered( $handle )['src'] ?? '';
	// Language files go by the path of the script that is not minified.
	return preg_match( '~wp-(?:admin|includes)/js/[^?]+?(?=(?:\.min)?\.js(?:$|\?))~', (string) $src, $path ) ? $all[ "$path[0].js" ] ?? '' : '';
}

/**
 * Returns all translations that come from another place in the language pack.
 *
 * Finding them reads the whole language pack, so the result is kept until there is a new version of it, or of the
 * texts.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array See _wp_find_script_translations().
 */
function _wp_get_borrowed_translations() {
	static $all = array();

	$locale     = determine_locale();
	$texts_file = ABSPATH . WPINC . '/assets/script-texts.php';
	if ( 'en_US' === $locale || ! is_file( $texts_file ) ) {
		return array();
	}
	if ( ! isset( $all[ $locale ] ) ) {
		// An update of a language pack deletes the old files first, which changes the time of the folder.
		$key   = 'script_translations_' . md5( implode( ' ', array( $locale, filemtime( $texts_file ), (int) @filemtime( WP_LANG_DIR ) ) ) );
		$found = get_site_transient( $key );
		if ( ! is_array( $found ) ) {
			$found = _wp_find_script_translations( require $texts_file, WP_LANG_DIR, $locale );
			set_site_transient( $key, $found, MONTH_IN_SECONDS );
		}
		$all[ $locale ] = $found;
	}
	return $all[ $locale ];
}

/**
 * Finds the translations that the language files of scripts lack, in the other files of a language pack.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array[] $texts  The texts of each script, by its path, and of 'php'. A context comes before its text, with a
 *                        "\4" between, and a plural after it, with a "\0", as in a language file.
 * @param string  $folder The folder with the language pack.
 * @param string  $locale The locale.
 * @return array JSON for each script that lacks something. See _wp_get_borrowed_script_translations(). The key
 *               'header' has the rules for plurals, and 'php' an array of translations by their text.
 */
function _wp_find_script_translations( $texts, $folder, $locale ) {
	// Many texts only changed their case, and the case of a translation is the one of its language. English is the
	// exception, and so is what has no words, such as the format of a date.
	$is_english      = str_starts_with( $locale, 'en_' );
	$normalize       = static fn( $text ) => $is_english || ! preg_match( '~\p{L}{3}~u', $text ) ? $text : mb_strtolower( $text );
	$without_context = static fn( $text ) => substr( strrchr( "\4$text", "\4" ), 1 );

	$wanted = array();
	foreach ( $texts as $list ) {
		foreach ( $list as $text ) {
			$text                          = strtok( $text, "\0" );
			$wanted[ $normalize( $text ) ] = true;
			$wanted[ $normalize( $without_context( $text ) ) ] = true;
		}
	}
	foreach ( $is_english ? array() : WP_SHORT_TEXTS as $short ) {
		preg_match_all( '~\{(.+?)\}~', $short, $parts );
		$wanted += array_fill_keys( array_map( $normalize, $parts[1] ), true );
	}
	$exact = array();
	$other = array();
	$add   = static function ( $text, $forms ) use ( &$exact, &$other, $wanted, $normalize ) {
		$normal = $normalize( $text );
		if ( isset( $wanted[ $normal ] ) && is_array( $forms ) && '' !== (string) ( $forms[0] ?? '' ) ) {
			// The first one wins, but one with a plural is better.
			$exact[ $text ]   = count( $forms ) > count( $exact[ $text ] ?? array() ) ? $forms : $exact[ $text ];
			$other[ $normal ] = count( $forms ) > count( $other[ $normal ] ?? array() ) ? $forms : $other[ $normal ];
		}
	};

	// The translations of PHP come first, because they are for the admin in general.
	$headers = array();
	$own     = array();
	foreach ( array( 'admin-', '', 'admin-network-' ) as $prefix ) {
		$path = "$folder/$prefix$locale";
		$file = is_readable( "$path.l10n.php" ) ? "$path.l10n.php" : "$path.mo";
		$file = is_readable( $file ) ? WP_Translation_File::create( $file ) : false;
		if ( ! $file ) {
			continue;
		}
		foreach ( $file->entries() as $text => $forms ) {
			// The plural is a part of the key.
			$text = explode( "\0", (string) $text )[0];
			$add( $text, explode( "\0", (string) $forms ) );
			$own['php'][ $text ] = true;
		}
		$headers += array_change_key_case( $file->headers() );
	}
	foreach ( (array) glob( "$folder/$locale-*.json" ) as $file ) {
		$messages = json_decode( (string) file_get_contents( $file ), true )['locale_data']['messages'] ?? array();
		$has      = array();
		foreach ( $messages as $text => $forms ) {
			$add( (string) $text, $forms );
			$has[ $text ] = '' !== (string) ( $forms[0] ?? '' );
		}
		$own[ basename( $file, '.json' ) ] = array_filter( $has );
	}

	$number_of_forms = preg_match( '~nplurals=(\d+)~', $headers['plural-forms'] ?? '', $match ) ? (int) $match[1] : 1;

	$find    = static function ( $text, $needed ) use ( &$exact, &$other, $normalize, $without_context ) {
		// A context that is only here says what the text is about, and usually the translation is the same without it.
		foreach ( array( $text, $without_context( $text ) ) as $key ) {
			if ( count( $exact[ $key ] ?? array() ) >= $needed ) {
				return $exact[ $key ];
			}
			if ( count( $other[ $normalize( $key ) ] ?? array() ) >= $needed ) {
				// WordPress also has some labels in lowercase, such as "friend".
				$is_label = (bool) preg_match( '~^\p{Lu}~u', $without_context( $key ) );
				return array_map( static fn( $form ) => $is_label ? mb_strtoupper( mb_substr( $form, 0, 1 ) ) . mb_substr( $form, 1 ) : $form, $other[ $normalize( $key ) ] );
			}
		}
		return null;
	};
	$shorten = static function ( $text, $needed ) use ( $find, $is_english ) {
		$forms = array();
		for ( $form = 0; ! $is_english && isset( WP_SHORT_TEXTS[ $text ] ) && $form < $needed; $form++ ) {
			$is_complete = true;
			$forms[]     = preg_replace_callback(
				'~\{(.+?)\}~',
				static function ( $part ) use ( $find, $form, &$is_complete ) {
					$translation = $find( $part[1], 1 );
					$is_complete = $is_complete && $translation;
					return $translation[ $form ] ?? $translation[0] ?? '';
				},
				WP_SHORT_TEXTS[ $text ]
			);
			if ( ! $is_complete ) {
				return null;
			}
		}
		return $forms;
	};

	$found = array();
	foreach ( $texts as $path => $list ) {
		$has  = $own[ 'php' === $path ? $path : "$locale-" . md5( $path ) ] ?? array();
		$more = array();
		foreach ( $list as $text ) {
			$needed = str_contains( $text, "\0" ) ? $number_of_forms : 1;
			$text   = strtok( $text, "\0" );
			if ( isset( $has[ $text ] ) ) {
				continue;
			}
			$forms = $find( $text, $needed ) ?? $shorten( $text, $needed );
			if ( $forms ) {
				$more[ $text ] = $forms;
			}
		}
		if ( $more && 'php' === $path ) {
			$found[ $path ] = array_map( static fn( $forms ) => $forms[0], $more );
		} elseif ( $more ) {
			$found[ $path ] = substr( wp_json_encode( $more, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 1, -1 );
		}
	}
	if ( $found ) {
		$found['header'] = $headers['plural-forms'] ?? '';
	}
	return $found;
}

/**
 * Gives a script without a language file the translations from others.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string|false|null $translations JSON of a plugin, or null.
 * @param string|false      $file         The language file. False when WordPress found none.
 * @param string            $handle       The handle of the script, or the ID of the script module.
 * @param string            $domain       The text domain.
 * @return string|false|null JSON, or what it was.
 */
function _wp_create_script_translations( $translations, $file, $handle, $domain ) {
	if ( null !== $translations || $file || 'default' !== $domain ) {
		return $translations;
	}
	$more = _wp_get_borrowed_script_translations( $handle );
	if ( '' === $more ) {
		return $translations;
	}
	$header = wp_json_encode(
		array(
			'domain'       => 'messages',
			'plural-forms' => _wp_get_borrowed_script_translations( null ),
		),
		JSON_HEX_TAG
	);
	return "{\"locale_data\":{\"messages\":{\"\":$header,$more}}}";
}
add_filter( 'pre_load_script_translations', '_wp_create_script_translations', 100, 4 );

/**
 * Adds what the language file of a script lacks.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $translations JSON of the language file.
 * @param string $file         The language file.
 * @param string $handle       The handle of the script, or the ID of the script module.
 * @param string $domain       The text domain.
 * @return string JSON.
 */
function _wp_add_script_translations( $translations, $file, $handle, $domain ) {
	$start = '"messages":{';
	$place = 'default' === $domain ? strpos( $translations, $start ) : false;
	$more  = false === $place ? '' : _wp_get_borrowed_script_translations( $handle );
	// The file can be large, so this does not decode it.
	return '' === $more ? $translations : substr_replace( $translations, "$start$more,", $place, strlen( $start ) );
}
add_filter( 'load_script_translations', '_wp_add_script_translations', 100, 4 );

/**
 * Lets PHP use the translations from another place in the admin.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_add_php_translations() {
	if ( ! is_admin() || 'en_US' === determine_locale() ) {
		return;
	}
	// These run for each text, so they only do something when a text has no translation.
	add_filter(
		'gettext_default',
		static fn( $translation, $text ) => $translation === $text ? _wp_get_borrowed_translations()['php'][ $text ] ?? $text : $translation,
		1,
		2
	);
	add_filter(
		'gettext_with_context_default',
		static fn( $translation, $text, $context ) => $translation === $text ? _wp_get_borrowed_translations()['php'][ "$context\4$text" ] ?? $text : $translation,
		1,
		3
	);
	// What a list has. WordPress has the rules for plurals with the text that is in the braces.
	add_filter(
		'ngettext_default',
		static function ( $translation, $single, $plural, $number ) {
			$is_missing = $translation === $single || $translation === $plural;
			if ( $is_missing && preg_match( '~^\{(%s \w+)\}$~', WP_SHORT_TEXTS[ $single ] ?? '', $text ) && $text[1] !== $single ) {
				$translations = get_translations_for_domain( 'default' );
				$short        = $translations->translate_plural( $text[1], "$text[1]s", $number );
				$short        = in_array( $short, array( $text[1], "$text[1]s" ), true ) ? $translations->translate( $text[1] ) : $short;
				return $short === $text[1] ? $translation : $short;
			}
			return $translation;
		},
		1,
		4
	);
}
add_action( 'after_setup_theme', '_wp_add_php_translations', 0 );
