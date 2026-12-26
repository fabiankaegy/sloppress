<?php
/**
 * Abilities API: WP_Abilities_Media_Files class
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Registers the abilities that change and add files in the media library.
 *
 * `WP_Abilities_Media` has the one that reads them.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Media_Files {

	/**
	 * Meta key for where a file is from: the connector, the document and the file in it, as JSON.
	 *
	 * @since 7.3.0
	 */
	private const SOURCE_KEY = '_wp_attachment_source';

	/**
	 * How many files one call can change.
	 *
	 * @since 7.3.0
	 */
	private const MAX_ITEMS = 100;

	/**
	 * For how many seconds to wait for a file from another server.
	 *
	 * @since 7.3.0
	 */
	private const TIMEOUT = 30;

	/**
	 * How many redirects to follow for a file, such as to the server that has all images.
	 *
	 * @since 7.3.0
	 */
	private const MAX_REDIRECTS = 3;

	/**
	 * How many pixels an image can have. A small file can have so many that creating its sizes stops the server.
	 *
	 * @since 7.3.0
	 */
	private const MAX_PIXELS = 100000000;

	/**
	 * File types that run scripts on the site. WordPress allows them for people with `unfiltered_html`, but an agent
	 * that wants an image must not store a page.
	 *
	 * @since 7.3.0
	 */
	private const REFUSED_TYPES = array( 'htm', 'html', 'xhtml', 'shtml', 'js', 'mjs' );

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		// The same condition as in WP_Abilities_Media.
		if ( empty( get_post_type_object( 'attachment' )->show_in_abilities ) ) {
			return;
		}

		$texts = array(
			'alt_text'           => array(
				'type'        => 'string',
				'description' => __( 'What the image shows, for people who can not see it.' ),
			),
			'title'              => array( 'type' => 'string' ),
			'caption'            => array( 'type' => 'string' ),
			'description'        => array( 'type' => 'string' ),
			'featured_image_for' => array(
				'type'        => 'array',
				'items'       => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'uniqueItems' => true,
				'description' => __( 'IDs of posts and pages that get this file as their featured image.' ),
			),
		);

		wp_register_ability(
			'core/media-update',
			array(
				'label'               => __( 'Update Media' ),
				'description'         => __( 'Changes the alternative text, title, caption, and description of files in the media library, many at once, and makes them the featured image of posts. Images that are already in the content of a post keep the alternative text that they have there: change it with `core/content-blocks-update`. Either all files are changed, or none. `before` in the answer has the old values: send them as `items` to take the change back.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'items' ),
					'properties'           => array(
						'items' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => self::MAX_ITEMS,
							'items'    => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'id' ),
								'minProperties'        => 2,
								'properties'           => array(
									'id' => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
								) + $texts,
							),
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'before' ),
					'properties'           => array(
						'before'              => array(
							'type'  => 'array',
							'items' => array( 'type' => 'object' ),
						),
						'featured_image_before' => array(
							'type'        => 'object',
							'description' => __( 'The old featured image by the ID of the post, or 0.' ),
						),
					),
				),
				'execute_callback'    => static fn( $input ) => self::update( json_decode( wp_json_encode( $input ), true )['items'] ),
				'permission_callback' => static fn(): bool => current_user_can( get_post_type_object( 'attachment' )->cap->edit_posts ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);

		wp_register_ability(
			'core/media-upload',
			array(
				'label'               => __( 'Upload Media' ),
				'description'         => __( 'Adds a file to the media library, from a public address, from its data, or from a document of a connected service, with its texts, and can make it the featured image of posts. Always describe an image in `alt_text`, unless you do not know what it shows: then ask. Returns the `block` that shows the image, for `core/content-blocks-update` and `core/content-create`.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'url'       => array(
							'type'        => 'string',
							'format'      => 'uri',
							'description' => __( 'Address of the file. Only one of `url`, `data` and `document`.' ),
						),
						'data'      => array(
							'type'        => 'string',
							'description' => __( 'The file in Base64. Needs `file_name`.' ),
						),
						'document'  => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'required'             => array( 'id', 'file' ),
							'description'          => __( 'A picture in a document from `core/document-get`. When it is in the media library already, it is not added again.' ),
							'properties'           => array(
								'id'   => array(
									'type'        => 'string',
									'description' => __( 'The ID of the document.' ),
								),
								'file' => array(
									'type'        => 'string',
									'description' => __( 'The ID of the file, from `files` or from `data-file` in the content.' ),
								),
							),
						),
						'file_name' => array(
							'type'        => 'string',
							'description' => __( 'Such as `red-teapot.jpg`. People see it in the address of the file.' ),
						),
					) + $texts,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'id', 'url' ),
					'properties'           => array(
						'id'                  => array( 'type' => 'integer' ),
						'url'                 => array( 'type' => 'string' ),
						'mime_type'           => array( 'type' => 'string' ),
						'width'               => array( 'type' => 'integer' ),
						'height'              => array( 'type' => 'integer' ),
						'block'               => array( 'type' => 'object' ),
						'featured_image_before' => array( 'type' => 'object' ),
						'hint'                => array( 'type' => 'string' ),
						'repeated'            => WP_Abilities_Content_Blocks::get_repeated_schema(),
					),
				),
				'execute_callback'    => static function ( $input ) {
					$input = json_decode( wp_json_encode( $input ), true );
					return WP_Abilities_Content_Blocks::run_once( $input, static fn() => self::upload( $input ) );
				},
				// The same as in the media library, and as for reading a document.
				'permission_callback' => static fn( $input = null ): bool => current_user_can( 'upload_files' )
					&& ( ! isset( rest_sanitize_object( $input )['document'] ) || current_user_can( wp_get_connector_abilities()['core/document-get']['capability'] ) ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
						// It can load a file from another server.
						'open_world'  => true,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Changes files.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $items Changes, each with the `id` of the file.
	 * @return array<string, mixed>|WP_Error Output of the ability, or an error if nothing was saved.
	 */
	private static function update( array $items ) {
		$errors = new WP_Error();
		foreach ( $items as $index => $item ) {
			$file = get_post( $item['id'] );
			if ( ! $file || 'attachment' !== $file->post_type || ! current_user_can( 'edit_post', $file->ID ) ) {
				$errors->add( 'media_not_found', "items[{$index}].id: " . __( 'There is no file with this ID that you can edit.' ) );
				continue;
			}
			self::check_featured_images( $item, "items[{$index}].", $file, $errors );
		}
		if ( $errors->has_errors() ) {
			return self::add_status( $errors );
		}

		$before   = array();
		$featured = array();
		foreach ( $items as $index => $item ) {
			$before[] = self::get_texts( $item );
			$result   = self::save_texts( $item['id'], $item );
			if ( is_wp_error( $result ) ) {
				// A plugin can refuse it. Then the ones before go back, also what is saved of this one.
				foreach ( array_reverse( $before ) as $old ) {
					self::save_texts( $old['id'], $old );
				}
				self::restore_featured_images( $featured );
				/* translators: 1: Number of the item. 2: Error message. */
				return self::add_status( new WP_Error( $result->get_error_code(), sprintf( __( 'Nothing was changed, because items[%1$d] can not be saved: %2$s' ), $index, $result->get_error_message() ) ) );
			}
			$featured += self::set_featured_images( $item['id'], $item );
		}
		return compact( 'before' ) + ( $featured ? array( 'featured_image_before' => (object) $featured ) : array() );
	}

	/**
	 * Adds a file.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed>|WP_Error Output of the ability, or an error if nothing was added.
	 */
	private static function upload( array $input ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$errors = new WP_Error();
		if ( 1 !== count( array_intersect_key( $input, array_flip( array( 'url', 'data', 'document' ) ) ) ) || ( isset( $input['data'] ) && ! isset( $input['file_name'] ) ) ) {
			$errors->add( 'invalid_input', __( 'Send either `url`, or `document`, or `data` with `file_name`.' ) );
		}
		self::check_featured_images( $input, '', null, $errors );
		if ( is_multisite() && ! is_upload_space_available() ) {
			$errors->add( 'no_space', __( 'There is no space left for files on this site.' ) );
		}
		if ( $errors->has_errors() ) {
			return self::add_status( $errors );
		}

		$source = null;
		if ( isset( $input['document'] ) ) {
			$file = self::find_file_of_document( $input['document'] );
			if ( is_wp_error( $file ) ) {
				return self::add_status( $file );
			}
			if ( isset( $file['attachment'] ) ) {
				$featured = self::set_featured_images( $file['attachment'], $input );
				return self::get_output( $file['attachment'], $input['alt_text'] ?? null, $featured );
			}
			$source = $file['source'];
			$input += array_filter( array_intersect_key( $file, array_flip( array( 'url', 'file_name' ) ) ) );
		}

		$without_scripts = static fn( array $types ): array => array_filter( $types, static fn( string $extensions ): bool => ! array_intersect( explode( '|', $extensions ), self::REFUSED_TYPES ), ARRAY_FILTER_USE_KEY );
		add_filter( 'upload_mimes', $without_scripts, PHP_INT_MAX );
		try {
			$id = self::store( $input );
		} finally {
			remove_filter( 'upload_mimes', $without_scripts, PHP_INT_MAX );
		}
		if ( is_wp_error( $id ) ) {
			return self::add_status( $id );
		}

		$result = self::save_texts( $id, $input );
		if ( is_wp_error( $result ) ) {
			wp_delete_attachment( $id, true );
			return self::add_status( $result );
		}
		if ( null !== $source ) {
			update_post_meta( $id, self::SOURCE_KEY, wp_slash( $source ) );
		}
		return self::get_output( $id, null, self::set_featured_images( $id, $input ) );
	}

	/**
	 * Finds a file of a document, in the media library or in the service that it is from.
	 *
	 * Agents never see its address, because everybody who has that can load the file for some time.
	 *
	 * @since 7.3.0
	 *
	 * @param array{ id: string, file: string } $where The document and the file.
	 * @return array<string, mixed>|WP_Error {
	 *     The file, or an error if there is none.
	 *
	 *     @type int    $attachment Only if it is in the media library already. Its ID there.
	 *     @type string $source     Where it is from, for the post meta.
	 *     @type string $url        Its address. It works for a short time.
	 *     @type string $file_name  Its name, if the service has one.
	 * }
	 */
	private static function find_file_of_document( array $where ) {
		$document = wp_ask_connector( 'core/agents-documents', 'core/document-get', array( 'id' => $where['id'] ) );
		if ( is_wp_error( $document ) ) {
			return $document;
		}
		$files = array_column( $document['files'], null, 'id' );
		$file  = $files[ $where['file'] ] ?? null;
		if ( ! $file ) {
			return new WP_Error( 'file_not_found', $files ? __( 'The document has no file with this ID.' ) . ' ' . sprintf( /* translators: %s: List of IDs. */ __( 'It has: %s.' ), implode( ', ', array_keys( $files ) ) ) : __( 'The document has no files.' ), array( 'status' => 404 ) );
		}

		$source   = (string) wp_json_encode( array( $document['connector'], $document['id'], $file['id'] ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$existing = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'numberposts'      => 1,
				'fields'           => 'ids',
				'suppress_filters' => false,
				'meta_key'         => self::SOURCE_KEY,
				'meta_value'       => $source,
			)
		);
		if ( $existing ) {
			return array( 'attachment' => $existing[0] );
		}
		if ( empty( $file['url'] ) ) {
			return new WP_Error( 'file_not_loaded', __( 'The service has this file, but did not say where it can be loaded.' ) );
		}
		return array(
			'source'    => $source,
			'url'       => $file['url'],
			'file_name' => $file['name'],
		);
	}

	/**
	 * Returns the output for a file.
	 *
	 * @since 7.3.0
	 *
	 * @param int         $id       ID of the file.
	 * @param string|null $alt      Alternative text for the block, or null for the one of the file.
	 * @param array       $featured What `set_featured_images()` returned.
	 * @return array<string, mixed> Output of the ability.
	 */
	private static function get_output( int $id, ?string $alt, array $featured ): array {
		$meta     = wp_get_attachment_metadata( $id );
		$is_image = wp_attachment_is_image( $id );
		$alt      = $alt ?? (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		$output   = array(
			'id'        => $id,
			'url'       => (string) wp_get_attachment_url( $id ),
			'mime_type' => (string) get_post_mime_type( $id ),
		);
		if ( $is_image ) {
			$output += array_filter(
				array(
					'width'  => (int) ( $meta['width'] ?? 0 ),
					'height' => (int) ( $meta['height'] ?? 0 ),
				)
			);
			// The same size as when somebody inserts it in the editor.
			$output['block'] = array(
				'name'       => 'core/image',
				'attributes' => array(
					'id'       => $id,
					'url'      => (string) wp_get_attachment_image_url( $id, 'large' ),
					'alt'      => $alt,
					'sizeSlug' => 'large',
				),
			);
		}
		if ( $featured ) {
			$output['featured_image_before'] = (object) $featured;
		}
		if ( $is_image && '' === $alt ) {
			$output['hint'] = __( 'This image has no alternative text yet. Add one with `core/media-update` when you know what it shows.' );
		}
		return $output;
	}

	/**
	 * Gets a file, checks it, and adds it to the library.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return int|WP_Error ID of the file, or an error if nothing was added.
	 */
	private static function store( array $input ) {
		$name = sanitize_file_name( $input['file_name'] ?? wp_basename( (string) wp_parse_url( $input['url'], PHP_URL_PATH ) ) );
		$path = wp_tempnam( $name );
		try {
			$size = isset( $input['url'] ) ? self::load( $input['url'], $path ) : self::decode( $input['data'], $path );
			if ( is_wp_error( $size ) ) {
				return $size;
			}

			$image = wp_getimagesize( $path );
			/**
			 * Filters how many pixels an image can have that an ability adds to the media library.
			 *
			 * @since 7.3.0
			 *
			 * @param int $max Number of pixels. Default 100 million.
			 */
			if ( $image && $image[0] * $image[1] > apply_filters( 'media_upload_ability_max_pixels', self::MAX_PIXELS ) ) {
				/* translators: 1: Width in pixels. 2: Height in pixels. */
				return new WP_Error( 'image_too_large', sprintf( __( 'The image has %1$d by %2$d pixels, which is too much for this site. Make it smaller first.' ), $image[0], $image[1] ) );
			}
			if ( ! $image && ! empty( $input['featured_image_for'] ) ) {
				return new WP_Error( 'invalid_input', 'featured_image_for: ' . __( 'This file is not an image.' ) );
			}

			// An address often has no file extension. WordPress checks later if it is the right one.
			if ( ! wp_check_filetype( $name )['ext'] ) {
				$mime      = wp_get_image_mime( $path );
				$extension = strtok( (string) array_search( $mime ? $mime : mime_content_type( $path ), get_allowed_mime_types(), true ), '|' );
				$name      = ( '' === $name ? 'file' : $name ) . ( $extension ? ".{$extension}" : '' );
			}
			// Some sites let administrators upload everything, also programs. That is not for an app.
			$type = wp_check_filetype_and_ext( $path, $name );
			if ( ! $type['ext'] || ! $type['type'] ) {
				return new WP_Error( 'upload_error', __( 'An app can not add files of this type. Somebody can do that in the media library.' ) );
			}
			return media_handle_sideload(
				array(
					'name'     => $name,
					'tmp_name' => $path,
					'size'     => $size,
					'error'    => 0,
				)
			);
		} finally {
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Loads a file from another server.
	 *
	 * @since 7.3.0
	 *
	 * @param string $url  Address.
	 * @param string $path Where to put it.
	 * @return int|WP_Error Size of the file, or an error.
	 */
	private static function load( string $url, string $path ) {
		$max      = wp_max_upload_size();
		$response = WP_Public_Request::get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => self::MAX_REDIRECTS,
				'stream'              => true,
				'filename'            => $path,
				// One byte more shows that it is too large.
				'limit_response_size' => $max + 1,
			)
		);
		if ( is_wp_error( $response ) ) {
			switch ( $response->get_error_code() ) {
				case 'response_too_large':
					return self::check_size( $max + 1, $max );
				case 'request_not_supported':
					return new WP_Error( 'file_not_loaded', __( 'This site can not load files from other servers. Send the file as `data` with `file_name`.' ) );
			}
			return new WP_Error( 'file_not_loaded', __( 'The file could not be loaded. It needs a public address on another server. A file of this site is in the media library already: find it with `core/media-query`.' ) );
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'file_not_loaded', sprintf( __( 'The file could not be loaded, because the other server answered with the status %d.' ), $code ) );
		}
		clearstatcache( true, $path );
		return self::check_size( (int) filesize( $path ), $max );
	}

	/**
	 * Writes the data of a file.
	 *
	 * @since 7.3.0
	 *
	 * @param string $data The file in Base64.
	 * @param string $path Where to put it.
	 * @return int|WP_Error Size of the file, or an error.
	 */
	private static function decode( string $data, string $path ) {
		$content = base64_decode( preg_replace( '/^data:[^,]{0,200};base64,/', '', $data ), true );
		if ( false === $content ) {
			return new WP_Error( 'invalid_input', __( 'The `data` must be in Base64.' ) );
		}
		$size = self::check_size( strlen( $content ), wp_max_upload_size() );
		if ( ! is_wp_error( $size ) && false === file_put_contents( $path, $content ) ) {
			return new WP_Error( 'file_not_saved', __( 'The file could not be saved on the server.' ) );
		}
		return $size;
	}

	/**
	 * Checks the size of a file.
	 *
	 * @since 7.3.0
	 *
	 * @param int $size Size in bytes.
	 * @param int $max  Highest size.
	 * @return int|WP_Error The size, or an error.
	 */
	private static function check_size( int $size, int $max ) {
		if ( 0 === $size ) {
			return new WP_Error( 'empty_file', __( 'The file is empty.' ) );
		}
		/* translators: %s: Size, such as "2 MB". */
		return $size > $max ? new WP_Error( 'file_too_large', sprintf( __( 'The file is too large. This site accepts up to %s.' ), size_format( $max ) ) ) : $size;
	}

	/**
	 * Checks if posts can get a featured image.
	 *
	 * @since 7.3.0
	 *
	 * @param array        $input  Input with `featured_image_for`.
	 * @param string       $path   Where the input is.
	 * @param WP_Post|null $file   File, or null if it is not there yet.
	 * @param WP_Error     $errors Gets the errors.
	 */
	private static function check_featured_images( array $input, string $path, ?WP_Post $file, WP_Error $errors ): void {
		$ids = $input['featured_image_for'] ?? array();
		if ( $ids && $file && ! wp_attachment_is_image( $file ) ) {
			$errors->add( 'invalid_input', "{$path}featured_image_for: " . __( 'This file is not an image.' ) );
		}
		foreach ( $ids as $index => $id ) {
			if ( ! get_post( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				$errors->add( 'content_not_found', "{$path}featured_image_for[{$index}]: " . __( 'There is no item with this ID that you can edit.' ) );
			} elseif ( ! post_type_supports( get_post_type( $id ), 'thumbnail' ) || ! current_theme_supports( 'post-thumbnails', get_post_type( $id ) ) ) {
				$errors->add( 'invalid_input', "{$path}featured_image_for[{$index}]: " . __( 'This item can not have a featured image.' ) );
			}
		}
	}

	/**
	 * Makes a file the featured image of posts.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $id    ID of the file.
	 * @param array $input Input with `featured_image_for`.
	 * @return array<int, int> The old featured image by the ID of the post, or 0.
	 */
	private static function set_featured_images( int $id, array $input ): array {
		$before = array();
		foreach ( $input['featured_image_for'] ?? array() as $post_id ) {
			$before[ $post_id ] = (int) get_post_thumbnail_id( $post_id );
			set_post_thumbnail( $post_id, $id );
		}
		return $before;
	}

	/**
	 * Gives posts their old featured images back.
	 *
	 * @since 7.3.0
	 *
	 * @param array<int, int> $before What `set_featured_images()` returned.
	 */
	private static function restore_featured_images( array $before ): void {
		foreach ( $before as $post_id => $id ) {
			if ( $id ) {
				set_post_thumbnail( $post_id, $id );
			} else {
				delete_post_thumbnail( $post_id );
			}
		}
	}

	/**
	 * Returns the current values of the texts that a change has.
	 *
	 * @since 7.3.0
	 *
	 * @param array $item Change.
	 * @return array The same change, with the values from before.
	 */
	private static function get_texts( array $item ): array {
		$file   = get_post( $item['id'] );
		$values = array(
			'id'          => $file->ID,
			'alt_text'    => (string) get_post_meta( $file->ID, '_wp_attachment_image_alt', true ),
			'title'       => $file->post_title,
			'caption'     => $file->post_excerpt,
			'description' => $file->post_content,
		);
		return array_intersect_key( $values, $item );
	}

	/**
	 * Saves the texts of a file.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $id   ID of the file.
	 * @param array $item Texts.
	 * @return int|WP_Error ID, or an error.
	 */
	private static function save_texts( int $id, array $item ) {
		if ( isset( $item['alt_text'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $item['alt_text'] ) ) );
		}
		$fields = array(
			'title'       => 'post_title',
			'caption'     => 'post_excerpt',
			'description' => 'post_content',
		);
		$post   = array();
		foreach ( array_intersect_key( $fields, $item ) as $key => $field ) {
			$post[ $field ] = $item[ $key ];
		}
		return $post ? wp_update_post( wp_slash( array( 'ID' => $id ) + $post ), true ) : $id;
	}

	/**
	 * Adds the HTTP status to an error.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Error $error Error.
	 * @return WP_Error The same error.
	 */
	private static function add_status( WP_Error $error ): WP_Error {
		$error->add_data( array( 'status' => 400 ) );
		return $error;
	}
}
