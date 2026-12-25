<?php
/**
 * Tests for the translations that scripts get from other language files.
 *
 * @package WordPress
 * @subpackage i18n
 *
 * @group l10n
 * @group i18n
 */
class Tests_L10n_ScriptTranslations extends WP_UnitTestCase {

	private $folder;

	public function set_up() {
		parent::set_up();
		$this->folder = get_temp_dir() . 'script-translations-' . wp_generate_password( 8, false );
		mkdir( $this->folder );
		$this->write(
			'admin-de_DE.l10n.php',
			"<?php return array( 'plural-forms' => 'nplurals=2; plural=n != 1;', 'messages' => array( 'Add filter' => 'Filter hinzufügen', 'Quick Edit' => 'QuickEdit', '%s item\0%s items' => '%s Eintrag\0%s Einträge', 'verb\4Post' => 'Posten' ) );"
		);
		$this->write_json( 'wp-includes/js/dist/editor.js', array( 'Save' => array( 'Speichern' ) ) );
		$this->write_json(
			'wp-includes/js/dist/dataviews.js',
			array(
				'Clear' => array( 'Leeren' ),
				'Empty' => array( '' ),
			)
		);
	}

	public function tear_down() {
		array_map( 'unlink', glob( "$this->folder/*" ) );
		rmdir( $this->folder );
		parent::tear_down();
	}

	private function write( $name, $content ) {
		file_put_contents( "$this->folder/$name", $content );
	}

	private function write_json( $path, $messages ) {
		$this->write( 'de_DE-' . md5( $path ) . '.json', wp_json_encode( array( 'locale_data' => array( 'messages' => array( '' => array( 'domain' => 'messages' ) ) + $messages ) ) ) );
	}

	/**
	 * Returns where the translations for a locale are. A request only reads them once, so each test needs its own.
	 *
	 * @param string $locale The locale.
	 */
	private function get_key( $locale ) {
		return 'script_translations_' . md5( implode( ' ', array( $locale, filemtime( ABSPATH . WPINC . '/assets/script-texts.php' ), (int) filemtime( WP_LANG_DIR ) ) ) );
	}

	/**
	 * Returns what is missing for one script.
	 *
	 * @param string[] $texts  The texts of the script.
	 * @param string   $path   Optional. The path of the script.
	 * @param string   $locale Optional. The locale.
	 */
	private function find( $texts, $path = 'wp-includes/js/dist/admin-app.js', $locale = 'de_DE' ) {
		$found = _wp_find_script_translations( array( $path => $texts ), $this->folder, $locale );
		return isset( $found[ $path ] ) ? json_decode( "{{$found[ $path ]}}", true ) : array();
	}

	/**
	 * @covers ::_wp_find_script_translations
	 */
	public function test_finds_texts_in_the_files_of_php_and_of_other_scripts() {
		$this->assertSame(
			array(
				'Add filter' => array( 'Filter hinzufügen' ),
				'%s item'    => array( '%s Eintrag', '%s Einträge' ),
				"verb\4Post" => array( 'Posten' ),
				'Clear'      => array( 'Leeren' ),
			),
			$this->find( array( 'Add filter', "%s item\0%s items", "verb\4Post", 'Clear', 'Empty', 'Not in any file' ) )
		);
	}

	/**
	 * @covers ::_wp_find_script_translations
	 */
	public function test_the_case_does_not_matter_apart_from_english() {
		$this->assertSame( array( 'Quick edit' => array( 'QuickEdit' ) ), $this->find( array( 'Quick edit' ) ) );
		rename( "$this->folder/admin-de_DE.l10n.php", "$this->folder/admin-en_GB.l10n.php" );
		$this->assertSame( array(), $this->find( array( 'Quick edit' ), 'wp-includes/js/dist/admin-app.js', 'en_GB' ) );
	}

	/**
	 * @covers ::_wp_find_script_translations
	 */
	public function test_a_label_has_a_capital_and_a_format_stays() {
		$this->write( 'de_DE.l10n.php', "<?php return array( 'messages' => array( 'friend' => 'freund', 'M jS' => 'j. M', 'H:i' => 'H:i' ) );" );
		$this->assertSame(
			array(
				'Friend' => array( 'Freund' ),
				'friend' => array( 'freund' ),
				'M jS'   => array( 'j. M' ),
			),
			$this->find( array( 'Friend', 'friend', 'M jS', 'h:i' ) )
		);
	}

	/**
	 * @covers ::_wp_find_script_translations
	 */
	public function test_a_context_that_is_only_here_does_not_hide_a_translation() {
		$this->assertSame(
			array(
				"list\4Add filter" => array( 'Filter hinzufügen' ),
				"menu\4Quick edit" => array( 'QuickEdit' ),
			),
			$this->find( array( "list\4Add filter", "menu\4Quick edit", 'Post' ) )
		);
	}

	/**
	 * @covers ::_wp_find_script_translations
	 */
	public function test_a_sentence_with_a_translated_word_is_not_half_translated() {
		$this->write( 'de_DE.l10n.php', "<?php return array( 'messages' => array( 'Delete Permanently' => 'Endgültig löschen', 'Options' => 'Optionen', 'Shown in %s' => 'Gezeigt in %s' ) );" );
		$texts = array( 'Showing %1$s of %2$s', "%s will be deleted. You can’t undo this.\0%s will be deleted. You can’t undo this.", 'Options for %s', "%s file\0%s files", 'Actions for %s', 'Shown in %s' );
		$this->assertSame(
			array(
				'Showing %1$s of %2$s'                     => array( '%2$s' ),
				'%s will be deleted. You can’t undo this.' => array( 'Endgültig löschen: %s', 'Endgültig löschen: %s' ),
				'Options for %s'                           => array( 'Optionen: %s' ),
				'%s file'                                  => array( '%s Eintrag', '%s Einträge' ),
				// "Actions" has no translation here, and the last one has its own.
				'Shown in %s'                              => array( 'Gezeigt in %s' ),
			),
			$this->find( $texts )
		);

		rename( "$this->folder/de_DE.l10n.php", "$this->folder/en_GB.l10n.php" );
		$this->assertArrayNotHasKey( 'Options for %s', $this->find( $texts, 'wp-includes/js/dist/admin-app.js', 'en_GB' ) );
	}

	/**
	 * @covers ::_wp_add_php_translations
	 */
	public function test_php_counts_with_words_that_have_a_translation() {
		$pack = new Translations();
		$pack->add_entry(
			new Translation_Entry(
				array(
					'singular'     => '%s user',
					'plural'       => '%s users',
					'translations' => array( '%s Benutzer', '%s Benutzende' ),
				)
			)
		);
		$pack->add_entry(
			new Translation_Entry(
				array(
					'singular'     => '%s themes',
					'translations' => array( '%s Themes' ),
				)
			)
		);
		$GLOBALS['l10n']['default'] = $pack;
		add_filter( 'determine_locale', static fn() => 'ww_WW' );
		set_current_screen( 'users' );
		_wp_add_php_translations();
		$this->assertSame( '%s Benutzer', _n( '%s person', '%s people', 1 ) );
		$this->assertSame( '%s Benutzende', _n( '%s person', '%s people', 3 ) );
		$this->assertSame( '%s Themes', _n( '%s theme', '%s themes', 3 ) );
		$this->assertSame( '%s requests', _n( '%s request', '%s requests', 3 ), 'There is no translation for items here.' );
		unset( $GLOBALS['l10n']['default'] );
	}

	/**
	 * @covers ::_wp_find_script_translations
	 * @covers ::_wp_add_php_translations
	 */
	public function test_php_gets_them_in_the_admin() {
		$texts = array( 'Quick edit', 'Add filter', 'Clear', "post field\4Title", 'Not in any file' );
		$found = _wp_find_script_translations( array( 'php' => $texts ), $this->folder, 'de_DE' );
		$this->assertSame(
			array(
				'Quick edit' => 'QuickEdit',
				'Clear'      => 'Leeren',
			),
			$found['php']
		);

		set_site_transient(
			$this->get_key( 'yy_YY' ),
			array(
				'php' => array(
					'Quick edit'        => 'QuickEdit',
					"post field\4Title" => 'Titel',
				),
			)
		);
		add_filter( 'determine_locale', static fn() => 'yy_YY' );
		_wp_add_php_translations();
		$this->assertSame( 'Quick edit', __( 'Quick edit' ), 'Visitors have none of these texts.' );
		set_current_screen( 'edit-post' );
		_wp_add_php_translations();
		$this->assertSame( 'QuickEdit', __( 'Quick edit' ) );
		$this->assertSame( 'Titel', _x( 'Title', 'post field' ) );
		$this->assertSame( 'Title', __( 'Title' ) );
		$this->assertSame( 'Quick edit', __( 'Quick edit', 'a-plugin' ) );
	}

	/**
	 * Otherwise, one item is in the language and two are in English.
	 *
	 * @covers ::_wp_find_script_translations
	 */
	public function test_a_plural_needs_all_forms() {
		$this->write( 'de_DE.l10n.php', "<?php return array( 'messages' => array( '%s plugin' => '%s Plugin' ) );" );
		$this->assertSame( array(), $this->find( array( "%s plugin\0%s plugins" ) ) );
		$this->assertSame( array( '%s plugin' => array( '%s Plugin' ) ), $this->find( array( '%s plugin' ) ) );
	}

	/**
	 * @covers ::_wp_find_script_translations
	 */
	public function test_leaves_out_what_the_script_has() {
		$this->assertSame( array( 'Clear' => array( 'Leeren' ) ), $this->find( array( 'Save', 'Clear' ), 'wp-includes/js/dist/editor.js' ) );
	}

	/**
	 * @covers ::_wp_create_script_translations
	 * @covers ::_wp_add_script_translations
	 * @covers ::_wp_get_borrowed_script_translations
	 */
	public function test_scripts_and_modules_get_them() {
		$texts_file = ABSPATH . WPINC . '/assets/script-texts.php';
		if ( ! is_file( $texts_file ) ) {
			$this->markTestSkipped( 'It is made by the build.' );
		}
		set_site_transient(
			$this->get_key( 'xx_XX' ),
			array(
				'header'                          => 'nplurals=1; plural=0;',
				'wp-includes/js/dist/commands.js' => '"Close":["Zu"]',
				'wp-includes/js/dist/script-modules/core-fields/controls.js' => '"Remove":["Weg"]',
			)
		);
		add_filter( 'determine_locale', static fn() => 'xx_XX' );

		$script = json_decode( load_script_textdomain( 'wp-commands' ), true )['locale_data']['messages'];
		$this->assertSame( array( 'Zu' ), $script['Close'] );
		$this->assertSame( 'nplurals=1; plural=0;', $script['']['plural-forms'] );
		$this->assertStringContainsString( '"Close":["Zu"]', wp_scripts()->print_translations( 'wp-commands', false ) );

		$module = json_decode( load_script_module_textdomain( '@wordpress/core-fields/controls' ), true )['locale_data']['messages'];
		$this->assertSame( array( 'Weg' ), $module['Remove'] );

		$file = _wp_add_script_translations( '{"locale_data":{"messages":{"":{"domain":"messages"},"Open":["Auf"]}}}', 'commands.json', 'wp-commands', 'default' );
		$this->assertSame( array( 'Close', '', 'Open' ), array_keys( json_decode( $file, true )['locale_data']['messages'] ) );

		$this->assertFalse( load_script_textdomain( 'wp-commands', 'a-plugin' ) );
	}

	/**
	 * @covers ::_wp_get_borrowed_script_translations
	 */
	public function test_english_has_nothing_extra() {
		$this->assertSame( '', _wp_get_borrowed_script_translations( 'wp-commands' ) );
		$this->assertFalse( load_script_textdomain( 'wp-commands' ) );
	}

	/**
	 * Without the list, the words of new scripts are English in all languages.
	 *
	 * @coversNothing
	 */
	public function test_the_build_lists_the_texts_of_the_scripts() {
		$texts_file = ABSPATH . WPINC . '/assets/script-texts.php';
		$this->assertFileExists( $texts_file );
		$texts = require $texts_file;
		foreach ( wp_scripts()->registered as $handle => $script ) {
			if ( str_starts_with( $handle, 'wp-admin-app-' ) && in_array( 'wp-i18n', $script->deps, true ) ) {
				$path = ltrim( str_replace( '.min.js', '.js', $script->src ), '/' );
				$this->assertNotEmpty( $texts[ $path ] ?? array(), "$handle has no texts." );
			}
		}
		$this->assertContains( 'Add filter', array_merge( ...array_values( $texts ) ) );
	}
}
