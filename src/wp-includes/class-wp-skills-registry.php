<?php
/**
 * Skills: WP_Skills_Registry class
 *
 * @package WordPress
 * @subpackage Skills
 * @since 7.3.0
 */

/**
 * Knows the skills of the site. See `skills.php` for the functions to use.
 *
 * @since 7.3.0
 * @access private
 */
class WP_Skills_Registry {

	/**
	 * How many files a skill can have, and how large they can be together. Clients refuse more.
	 */
	const MAX_FILES = 512;
	const MAX_SIZE  = 16 * MB_IN_BYTES;

	/**
	 * What was registered, by name.
	 *
	 * @var array[]
	 */
	private $registered = array();

	/**
	 * The files of the skills that were read, by name.
	 *
	 * @var array[]
	 */
	private $contents = array();

	/**
	 * Registers a skill.
	 *
	 * @param string $name The name.
	 * @param array  $args The arguments of wp_register_skill().
	 * @return bool Whether it is registered.
	 */
	public function register( $name, $args ) {
		if ( ! preg_match( '~^[a-z0-9][a-z0-9.-]*(/[a-z0-9]+(-[a-z0-9]+)*)+$~D', $name ) || ( empty( $args['path'] ) && ! is_callable( $args['files'] ?? null ) ) ) {
			_doing_it_wrong( 'wp_register_skill', __( 'A skill needs a name such as "my-plugin/refunds", in lowercase letters, numbers and dashes, and either a path or files.' ), '7.3.0' );
			return false;
		}
		$this->registered[ $name ] = $args + array( 'capability' => 'edit_posts' );
		unset( $this->contents[ $name ] );
		return true;
	}

	/**
	 * Registers the skills in the `skills` folders of the theme, its parent and the active plugins.
	 */
	public function register_folders() {
		$folders = array();
		foreach ( wp_get_active_and_valid_plugins() as $file ) {
			$folder = dirname( $file );
			// A plugin with only one file has no folder of its own.
			if ( untrailingslashit( WP_PLUGIN_DIR ) !== $folder ) {
				$folders[ basename( $folder ) ] = $folder;
			}
		}
		$folders[ get_template() ]   = get_template_directory();
		$folders[ get_stylesheet() ] = get_stylesheet_directory();

		foreach ( $folders as $source => $folder ) {
			foreach ( (array) glob( "$folder/skills/*/SKILL.md" ) as $file ) {
				$name = sanitize_title( $source ) . '/' . basename( dirname( $file ) );
				$this->register( $name, array( 'path' => dirname( $file ) ) );
			}
		}
	}

	/**
	 * Returns the skills that the current user can read. One with a mistake is left out.
	 *
	 * @return array[] The skills. See wp_get_skills().
	 */
	public function get_all() {
		$skills = array();
		ksort( $this->registered );
		foreach ( array_keys( $this->registered ) as $name ) {
			$files = $this->get_files( $name );
			if ( ! $files ) {
				continue;
			}
			$frontmatter = self::parse_frontmatter( $files['SKILL.md'] ?? '' );
			if ( basename( $name ) !== ( $frontmatter['name'] ?? null ) || ! is_string( $frontmatter['description'] ?? null ) || count( $files ) > self::MAX_FILES || array_sum( array_map( 'strlen', $files ) ) > self::MAX_SIZE ) {
				/* translators: %s: Name of a skill. */
				wp_trigger_error( 'wp_get_skills', sprintf( __( 'The skill "%s" is left out. Its SKILL.md has to start with a name, which is the one of its folder, and a description.' ), $name ) );
				continue;
			}
			$skills[ $name ] = array(
				'name'        => $name,
				'frontmatter' => $frontmatter,
				'files'       => array_map(
					static function ( $content ) {
						return array(
							'size' => strlen( $content ),
							'hash' => hash( 'sha256', $content ),
						);
					},
					$files
				),
			);
		}
		return $skills;
	}

	/**
	 * Returns a file.
	 *
	 * @param string $name The name of the skill.
	 * @param string $file The path in its folder.
	 * @return string|null The content.
	 */
	public function get_file( $name, $file ) {
		return $this->get_files( $name )[ $file ] ?? null;
	}

	/**
	 * Returns all files of a skill that the current user can read.
	 *
	 * Only what this finds can be read, so no path that somebody sends reaches the disk.
	 *
	 * @param string $name The name of the skill.
	 * @return string[] The contents by path.
	 */
	private function get_files( $name ) {
		$skill = $this->registered[ $name ] ?? null;
		if ( ! $skill || ! current_user_can( $skill['capability'] ) ) {
			return array();
		}
		if ( ! isset( $this->contents[ $name ] ) ) {
			$files                   = isset( $skill['path'] ) ? $this->read_folder( $skill['path'] ) : array_filter( (array) call_user_func( $skill['files'] ), 'is_string' );
			$this->contents[ $name ] = $files;
		}
		return $this->contents[ $name ];
	}

	/**
	 * Reads a folder, without hidden files and links to other places.
	 *
	 * @param string $path The folder.
	 * @return string[] The contents by path.
	 */
	private function read_folder( $path ) {
		$files = array();
		$size  = 0;
		// This does not follow links to folders, and the check below leaves out links to files.
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			$relative = str_replace( '\\', '/', $iterator->getSubPathname() );
			if ( $file->isLink() || ! $file->isFile() || preg_match( '~(^|/)\.~', $relative ) ) {
				continue;
			}
			$size += $file->getSize();
			if ( $size > self::MAX_SIZE || count( $files ) > self::MAX_FILES ) {
				break;
			}
			$files[ $relative ] = (string) file_get_contents( $file->getPathname() );
		}
		ksort( $files );
		return $files;
	}

	/**
	 * Reads what is at the start of a `SKILL.md`: YAML with texts, lists of texts, and one level of names below a name.
	 *
	 * @param string $content The content of the file.
	 * @return array The values.
	 */
	public static function parse_frontmatter( $content ) {
		if ( ! preg_match( '/^\x{FEFF}?---\r?\n(.*?)\r?\n---(\r?\n|$)/su', $content, $matches ) ) {
			return array();
		}
		$values = array();
		$key    = null;
		$block  = null;
		$ends   = array();
		foreach ( preg_split( '/\r?\n/', $matches[1] ) as $line ) {
			if ( preg_match( '/^([\w.\/-]+):(?:\s+(.*))?$/', $line, $parts ) ) {
				$key   = $parts[1];
				$value = trim( $parts[2] ?? '' );
				$block = preg_match( '/^([|>])([+-]?)$/', $value, $type ) ? $type[1] : null;
				if ( $block && '-' !== $type[2] ) {
					// A text in several lines ends with a line break, except with `>-`.
					$ends[ $key ] = "\n";
				}
				// Without a value, the next lines have it.
				$values[ $key ] = $block ? '' : self::parse_value( $value );
			} elseif ( null === $key || '' === trim( $line ) || ( ! $block && '#' === trim( $line )[0] ) ) {
				if ( $block && null !== $key ) {
					$values[ $key ] .= "\n";
				}
			} elseif ( $block || ( is_string( $values[ $key ] ) && '' !== $values[ $key ] ) ) {
				$text            = trim( $line );
				$glue            = '' === $values[ $key ] || "\n" === substr( $values[ $key ], -1 ) ? '' : ( '|' === $block ? "\n" : ' ' );
				$values[ $key ] .= $glue . $text;
			} elseif ( preg_match( '/^\s*-\s+(.*)$/', $line, $parts ) ) {
				$values[ $key ]   = is_array( $values[ $key ] ) ? $values[ $key ] : array();
				$values[ $key ][] = self::parse_value( $parts[1] );
			} elseif ( preg_match( '/^\s+["\']?([^"\':]+)["\']?:\s*(.*)$/', $line, $parts ) ) {
				$values[ $key ]              = is_array( $values[ $key ] ) ? $values[ $key ] : array();
				$values[ $key ][ $parts[1] ] = self::parse_value( $parts[2] );
			}
		}
		foreach ( $values as $key => $value ) {
			if ( is_string( $value ) ) {
				$values[ $key ] = trim( $value ) . ( $ends[ $key ] ?? '' );
			}
		}
		return $values;
	}

	/**
	 * Reads a value in YAML. Everything but true and false is a text.
	 *
	 * @param string $value The value.
	 * @return string|bool|array The value.
	 */
	private static function parse_value( $value ) {
		$value = trim( $value );
		if ( preg_match( '/^"((?:[^"\\\\]|\\\\.)*)"/', $value, $matches ) ) {
			$text = json_decode( $matches[0] );
			return is_string( $text ) ? $text : stripslashes( $matches[1] );
		}
		if ( preg_match( "/^'((?:[^']|'')*)'/", $value, $matches ) ) {
			return str_replace( "''", "'", $matches[1] );
		}
		if ( preg_match( '/^\[(.*)\]$/', $value, $matches ) ) {
			return '' === trim( $matches[1] ) ? array() : array_map( array( self::class, 'parse_value' ), explode( ',', $matches[1] ) );
		}
		$value = preg_replace( '/\s+#.*$/', '', $value );
		return 'true' === $value || 'false' === $value ? 'true' === $value : $value;
	}
}
