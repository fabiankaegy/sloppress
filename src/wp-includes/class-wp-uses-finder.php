<?php
/**
 * WP_Uses_Finder class.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Core class that finds the shared things that content uses.
 *
 * It returns a key for each of them:
 *
 *  - `template:<slug>`
 *  - `part:<theme>//<slug>`, or `part:<slug>` for one of the active theme
 *  - `pattern:<ID or slug>`
 *  - `menu:<ID>`, or `menu:fallback` for a navigation that shows the newest menu
 *  - `file:<ID>` for a file of the media library, or `file:<hash>` if there is only its address
 *  - `attached:<ID>` for all files that were uploaded to a post, or `attached:self` for those of the post itself
 *  - `fact:<key>` for a site fact
 *  - `maybe:<ID>` for a number in a place that WordPress does not know, which can be the ID of anything
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Uses_Finder {

	/**
	 * The attribute with the ID of a file, for each block that has one.
	 *
	 * @since 7.3.0
	 * @var array<string, string>
	 */
	private const FILE_ATTRIBUTES = array(
		'core/audio'          => 'id',
		'core/cover'          => 'id',
		'core/file'           => 'id',
		'core/image'          => 'id',
		'core/media-text'     => 'mediaId',
		'core/playlist-track' => 'id',
		'core/video'          => 'id',
	);

	/**
	 * The keys that were found, as array keys.
	 *
	 * @since 7.3.0
	 * @var array<string, true>
	 */
	private $keys = array();

	/**
	 * Whether the content mentions site facts. Most does not, and then there is no need to look at all attributes.
	 *
	 * @since 7.3.0
	 * @var bool
	 */
	private $has_facts = false;

	/**
	 * Finds what a post uses.
	 *
	 * @since 7.3.0
	 *
	 * @param string $post_type    The post type.
	 * @param string $content      The content of the post.
	 * @param string $thumbnail_id Optional. The ID of the featured image.
	 * @param string $template     Optional. The slug of the template that someone chose.
	 * @param mixed  $crops        Optional. The crops of the featured image, which can have other pictures.
	 * @return string[] The keys.
	 */
	public static function in_post( string $post_type, string $content, string $thumbnail_id = '', string $template = '', $crops = array() ): array {
		$finder = new self();
		if ( 'wp_global_styles' === $post_type ) {
			$styles = json_decode( $content, true );
			$finder->read_styles( $styles );
			$finder->read_addresses( $styles );
		} else {
			$finder->read_blocks( $content );
		}
		if ( (int) $thumbnail_id > 0 ) {
			$finder->keys[ 'file:' . (int) $thumbnail_id ] = true;
		}
		$crops = _wp_sanitize_featured_image_crops( $crops );
		// They are only for the featured image that the post had when someone chose them.
		foreach ( ( $crops['image'] ?? 0 ) === (int) $thumbnail_id ? array_column( $crops['crops'] ?? array(), 'id' ) : array() as $id ) {
			$finder->keys[ 'file:' . $id ] = true;
		}
		if ( '' !== $template && 'default' !== $template ) {
			$finder->keys[ "template:$template" ] = true;
		}

		return array_keys( $finder->keys );
	}

	/**
	 * Returns the key for the address of a file.
	 *
	 * All sizes and edited versions of an image have the same key. So do an image and its copy in another
	 * format, because WordPress can create these.
	 *
	 * @since 7.3.0
	 *
	 * @param string $path The path in the folder for uploads.
	 * @return string The key.
	 */
	public static function get_file_key( string $path ): string {
		$name = preg_replace( '~\.[a-z0-9]+$~i', '', rawurldecode( $path ) );
		$name = preg_replace( '~(?:-e\d{13})?(?:-scaled|-rotated)?(?:-\d+x\d+)?$~', '', $name );

		return 'file:' . md5( $name );
	}

	/**
	 * Finds the addresses of uploaded files in text that WordPress does not know, such as the JSON that a page builder
	 * keeps its layout in.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text The text.
	 * @return string[] The keys of the files.
	 */
	public static function in_text( string $text ): array {
		$finder = new self();
		// JSON can have a backslash before each slash.
		$finder->read_addresses( str_replace( '\\/', '/', $text ) );

		return array_keys( $finder->keys );
	}

	/**
	 * Tells whether a name is one that people give to the ID of something, such as `heroImage` or `form_id`.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name The name of an attribute or of a custom field.
	 * @return bool Whether the value can be an ID.
	 */
	public static function can_be_id( string $name ): bool {
		return preg_match( '~(?:^|[_-])(?i:ids?|ref)$|[a-z]I[dD]s?$|(?i:image|img|media|photo|picture|thumb|avatar|logo|icon|banner|cover|poster|background|video|audio|file|document|pdf|download|attachment|gallery|pattern|menu)~', $name )
			&& ! preg_match( '~width|height|size|ratio|count|position|opacity~i', $name );
	}

	/**
	 * Reads blocks, and the HTML in and around them.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup or HTML.
	 */
	private function read_blocks( string $content ): void {
		$this->has_facts = str_contains( $content, 'site-facts' );
		$processor = new WP_Block_Processor( $content );
		// For each open block, whether an attribute says which file its HTML shows.
		$open = array();
		while ( $processor->next_token() ) {
			if ( $processor->is_html() ) {
				$this->read_html( $processor->get_html_content() ?? '', (bool) end( $open ) );
				continue;
			}
			$type = $processor->get_delimiter_type();
			if ( WP_Block_Processor::CLOSER === $type ) {
				array_pop( $open );
				continue;
			}
			$is_void  = WP_Block_Processor::VOID === $type;
			$has_file = $this->read_block(
				$processor->get_block_type(),
				$processor->allocate_and_return_parsed_attributes() ?? array(),
				$is_void
			);
			if ( ! $is_void ) {
				$open[] = $has_file;
			}
		}
	}

	/**
	 * Reads the attributes of a block.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name       The name of the block.
	 * @param array  $attributes Its attributes.
	 * @param bool   $is_void    Whether the block has no content.
	 * @return bool Whether an attribute has the ID of the file that the block shows.
	 */
	private function read_block( string $name, array $attributes, bool $is_void ): bool {
		$this->read_styles( $attributes['style'] ?? null );
		if ( $this->has_facts ) {
			$this->read_facts( $attributes );
		}

		if ( ! str_starts_with( $name, 'core/' ) ) {
			$this->read_addresses( $attributes );
			$this->read_numbers( $attributes );
			return false;
		}

		switch ( $name ) {
			case 'core/block':
				$this->add( 'pattern', $attributes['ref'] ?? '' );
				// What an instance has instead of the images of the pattern.
				foreach ( (array) ( $attributes['content'] ?? array() ) as $values ) {
					if ( is_array( $values ) && isset( $values['url'] ) ) {
						$this->add( 'file', $values['id'] ?? '' );
					}
				}
				break;

			case 'core/pattern':
				$this->add( 'pattern', $attributes['slug'] ?? '' );
				break;

			case 'core/template-part':
				$theme = $attributes['theme'] ?? '';
				$this->add( 'part', ( $theme && is_string( $theme ) ? "$theme//" : '' ) . ( is_string( $attributes['slug'] ?? '' ) ? $attributes['slug'] ?? '' : '' ) );
				break;

			case 'core/navigation':
				if ( isset( $attributes['ref'] ) ) {
					$this->add( 'menu', $attributes['ref'] );
				} elseif ( $is_void ) {
					$this->keys['menu:fallback'] = true;
				}
				break;

			case 'core/gallery':
				foreach ( (array) ( $attributes['ids'] ?? array() ) as $id ) {
					$this->add( 'file', $id );
				}
				break;
		}

		$id = $attributes[ self::FILE_ATTRIBUTES[ $name ] ?? '' ] ?? 0;
		if ( is_numeric( $id ) && $id > 0 ) {
			$this->add( 'file', $id );
			return true;
		}
		$this->read_addresses( $attributes );

		return false;
	}

	/**
	 * Reads HTML, with the shortcodes in it.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html     The HTML.
	 * @param bool   $has_file Whether the ID of its file is known already.
	 */
	private function read_html( string $html, bool $has_file ): void {
		if ( $this->has_facts ) {
			$this->read_facts( $html );
		}
		if ( ! $has_file ) {
			$this->read_addresses( $html );
			if ( preg_match_all( '~\bwp-image-(\d+)~', $html, $matches ) ) {
				foreach ( $matches[1] as $id ) {
					$this->add( 'file', $id );
				}
			}
		}

		// Without a list, these show all files that were uploaded to the post.
		if ( str_contains( $html, '[' ) && preg_match_all( '~\[(?:gallery|playlist)(?=[\s\]/])([^\]]*)\]~', $html, $matches ) ) {
			foreach ( $matches[1] as $attributes ) {
				$attributes = shortcode_parse_atts( $attributes );
				if ( empty( $attributes['ids'] ) && empty( $attributes['include'] ) ) {
					$this->add( 'attached', empty( $attributes['id'] ) ? 'self' : $attributes['id'] );
				}
			}
		}

		if ( ! str_contains( $html, '[' ) || ! preg_match_all( '~\[([a-z][\w-]*)\s([^\[\]]*\d[^\[\]]*)\]~i', $html, $matches, PREG_SET_ORDER ) ) {
			return;
		}
		foreach ( $matches as $match ) {
			$attributes = shortcode_parse_atts( $match[2] );
			if ( in_array( $match[1], array( 'gallery', 'playlist' ), true ) ) {
				foreach ( array( 'ids', 'include' ) as $name ) {
					foreach ( wp_parse_id_list( $attributes[ $name ] ?? '' ) as $id ) {
						$this->add( 'file', $id );
					}
				}
			} elseif ( 'caption' !== $match[1] ) {
				// A number without a name is an ID too, as in `[slider 12]`.
				foreach ( $attributes as $name => $value ) {
					if ( is_int( $name ) || self::can_be_id( $name ) ) {
						$this->read_ids( $value );
					}
				}
			}
		}
	}

	/**
	 * Reads the site facts in a text, or in the attributes of a block: in their texts, and in bindings.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value HTML, or attributes.
	 */
	private function read_facts( $value ): void {
		if ( is_array( $value ) ) {
			if ( 'core/site-facts' === ( $value['source'] ?? null ) ) {
				$this->add( 'fact', $value['args']['key'] ?? '' );
			}
			array_walk( $value, fn( $item ) => $this->read_facts( $item ) );
			return;
		}
		if ( ! is_string( $value ) || ! str_contains( $value, 'core/site-facts' ) ) {
			return;
		}
		$processor = new WP_Bits_Processor( $value );
		while ( $bit = $processor->next_bit() ) {
			if ( 'core/site-facts' === $bit['name'] ) {
				$this->add( 'fact', $bit['attributes']['key'] ?? '' );
			}
		}
	}

	/**
	 * Reads the background images in styles.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $styles The `style` attribute of a block, or global styles.
	 */
	private function read_styles( $styles ): void {
		if ( ! is_array( $styles ) ) {
			return;
		}
		if ( is_array( $styles['backgroundImage'] ?? null ) ) {
			$this->add( 'file', $styles['backgroundImage']['id'] ?? '' );
		}
		foreach ( $styles as $value ) {
			$this->read_styles( $value );
		}
	}

	/**
	 * Reads the addresses of uploaded files.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value HTML, or attributes.
	 */
	private function read_addresses( $value ): void {
		if ( is_array( $value ) ) {
			array_walk( $value, fn( $item ) => $this->read_addresses( $item ) );
			return;
		}
		if ( ! is_string( $value ) || ! str_contains( $value, '/' ) ) {
			return;
		}
		// The domain does not matter, because it can be the one of a CDN, or an old one.
		$folder = (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH );
		if ( strlen( $folder ) > 1 && preg_match_all( '~' . preg_quote( $folder, '~' ) . '/([^"\'\s<>()?#\\\\]+\.[a-z0-9]{2,5})\b~i', $value, $matches ) ) {
			foreach ( $matches[1] as $path ) {
				$this->keys[ self::get_file_key( $path ) ] = true;
			}
		}
	}

	/**
	 * Reads the attributes of a block that WordPress does not know, for numbers that can be IDs.
	 *
	 * @since 7.3.0
	 *
	 * @param array $attributes The attributes.
	 * @param bool  $is_data    Optional. Whether all numbers can be IDs. Blocks of field plugins have the
	 *                          values of all fields in `data`, with names that people chose. Default false.
	 */
	private function read_numbers( array $attributes, bool $is_data = false ): void {
		foreach ( $attributes as $name => $value ) {
			$can_be_id = $is_data || self::can_be_id( (string) $name );
			if ( is_array( $value ) ) {
				if ( $can_be_id && array_is_list( $value ) ) {
					array_walk( $value, fn( $item ) => is_array( $item ) ? $this->read_numbers( $item, $is_data ) : $this->read_ids( $item ) );
				} else {
					$this->read_numbers( $value, $is_data || 'data' === $name );
				}
			} elseif ( $can_be_id ) {
				$this->read_ids( $value );
			}
		}
	}

	/**
	 * Reads one or several IDs of something that is not known.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value A number, or numbers with commas between them.
	 */
	private function read_ids( $value ): void {
		if ( is_int( $value ) || ( is_string( $value ) && preg_match( '~^\d+(?:\s*,\s*\d+)*$~', $value ) ) ) {
			foreach ( wp_parse_id_list( (string) $value ) as $id ) {
				$this->add( 'maybe', $id );
			}
		}
	}

	/**
	 * Adds a key.
	 *
	 * @since 7.3.0
	 *
	 * @param string $kind  The kind of thing.
	 * @param mixed  $value Its ID or slug.
	 */
	private function add( string $kind, $value ): void {
		if ( ( is_int( $value ) || is_string( $value ) || is_float( $value ) ) && $value ) {
			$this->keys[ "$kind:" . ( is_numeric( $value ) ? (int) $value : $value ) ] = true;
		}
	}
}
