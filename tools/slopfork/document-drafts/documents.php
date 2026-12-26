<?php
/**
 * The import: a document in the format of `core/document-get` becomes a draft, wherever it is from.
 */

declare( strict_types = 1 );

/**
 * Creates a draft from a document.
 *
 * Its pictures go to the media library. The caller has to check that they can create
 * such posts.
 *
 * @param array  $document  The document, in the format of `core/document-get`.
 * @param string $connector Name of the connector that it is from.
 * @param string $post_type Optional. Post type of the draft. Default 'post'.
 * @return array|WP_Error {
 *     What was created, or an error if nothing was saved.
 *
 *     @type int      $id       ID of the draft.
 *     @type string[] $notes    What someone should know, as sentences: open comments, or what is simpler now.
 *     @type string[] $left_out Parts of the text that are not in the draft. Should always be empty.
 * }
 */
function document_drafts_import( array $document, string $connector, string $post_type = 'post' ) {
	$added     = array();
	$converted = document_drafts_convert(
		$document,
		$connector,
		static function ( array $file, string $alt ) use ( $document, $connector, &$added ) {
			return document_drafts_import_image( $file, $alt, "{$connector}/{$document['id']}/{$file['id']}", $added );
		}
	);

	$blocks    = $converted['blocks'];
	$footnotes = $converted['footnotes'];
	$document += array( 'properties' => array() );
	$meta      = array(
		DOCUMENT_DRAFTS_ID_KEY => "{$connector}/{$document['id']}",
		DOCUMENT_DRAFTS_KEY    => document_drafts_get_base( $document, $converted['note_ids'] ),
	);
	if ( $footnotes ) {
		$blocks[] = array( 'name' => 'core/footnotes' );
		foreach ( $footnotes as &$footnote ) {
			$footnote['content'] = wp_kses_post( $footnote['content'] );
		}
		unset( $footnote );
		$meta['footnotes'] = wp_json_encode( $footnotes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	$fields = array();
	foreach ( document_drafts_get_fields( $document, $post_type ) as $field ) {
		$fields = array_replace_recursive( $fields, $field['post'] );
	}

	$content = WP_Block_Markup::create( $blocks );
	$post_id = is_wp_error( $content ) ? $content : wp_insert_post(
		wp_slash(
			$fields + array(
				'post_type'    => $post_type,
				'post_status'  => 'draft',
				'post_title'   => $document['title'],
				'post_content' => $content,
				'meta_input'   => $meta,
			)
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		foreach ( $added as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
		return $post_id;
	}
	foreach ( $added as $attachment_id ) {
		wp_update_post(
			array(
				'ID'          => $attachment_id,
				'post_parent' => $post_id,
			)
		);
	}

	return array(
		'id'       => $post_id,
		'notes'    => $converted['notes'],
		// What is in the database, because filters can take something away.
		'left_out' => Document_Drafts_Text::find_left_out( Document_Drafts_Text::get_text_of_document( $document ), Document_Drafts_Text::get_text_of_post( get_post( $post_id ) ) ),
	);
}

/**
 * Returns what to remember of a document, to find out later what changed.
 *
 * @param array    $document The document.
 * @param string[] $note_ids IDs of the footnotes in the post, by the one in the document.
 * @return array Value of the meta.
 */
function document_drafts_get_base( array $document, array $note_ids ): array {
	return array(
		'url'       => esc_url_raw( $document['url'], array( 'http', 'https' ) ),
		'title'     => $document['title'],
		'version'   => $document['version'] ?? null,
		'updated'   => $document['updated'] ?? null,
		'imported'  => time(),
		'content'   => wp_kses_post( $document['content'] ),
		'footnotes' => array_map( 'wp_kses_post', (array) ( $document['footnotes'] ?? array() ) ),
		'note_ids'  => $note_ids,
	);
}

/**
 * Compares a post with the document that it was made from, as that was when it was imported.
 *
 * @param WP_Post $post The post.
 * @return array{ left_out: string[], not_in_document: string[] }|null Parts of the text that are not in the post, and numbers
 *                                                                     and quotes that are only there. Null without a document.
 */
function document_drafts_compare( WP_Post $post ): ?array {
	$document = get_post_meta( $post->ID, DOCUMENT_DRAFTS_KEY, true );
	if ( ! is_array( $document ) ) {
		return null;
	}
	$text_of_document = Document_Drafts_Text::get_text_of_document( $document );
	$text_of_post     = Document_Drafts_Text::get_text_of_post( $post );
	return array(
		'left_out'        => Document_Drafts_Text::find_left_out( $text_of_document, $text_of_post ),
		'not_in_document' => Document_Drafts_Text::find_new_facts( "{$document['title']} {$text_of_document}", $text_of_post ),
	);
}

/**
 * Finds the posts that were made from documents.
 *
 * @param string   $connector Name of the connector.
 * @param string[] $ids       IDs of the documents.
 * @return array<string, int> ID of the newest post that is not in the trash, by the ID of its document.
 */
function document_drafts_get_posts( string $connector, array $ids ): array {
	if ( ! $ids ) {
		return array();
	}
	$posts = get_posts(
		array(
			'post_type'              => 'any',
			'post_status'            => 'any',
			'numberposts'            => -1,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'suppress_filters'       => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => DOCUMENT_DRAFTS_ID_KEY,
					'value'   => array_map( static fn( $id ): string => "{$connector}/{$id}", $ids ),
					'compare' => 'IN',
				),
			),
		)
	);
	$found = array();
	foreach ( $posts as $post ) {
		$found[ substr( (string) get_post_meta( $post->ID, DOCUMENT_DRAFTS_ID_KEY, true ), strlen( $connector ) + 1 ) ] = $post->ID;
	}
	return $found;
}

/**
 * Converts a document to blocks, and collects what someone should know about that.
 *
 * @param array    $document  The document, in the format of `core/document-get`.
 * @param string   $connector Name of the connector that it is from.
 * @param callable $get_image Gets a file of the document and its alternative text. Returns the attributes of an image block,
 *                            or an error if the picture is not there.
 * @param string[] $note_ids  Optional. IDs that footnotes have in the post already. Default none.
 * @return array {
 *     The result.
 *
 *     @type array[]  $blocks    List of blocks, in the format of `WP_Block_Markup::create()`.
 *     @type array[]  $footnotes List of footnotes, in the format of the `footnotes` meta.
 *     @type string[] $note_ids  IDs of the footnotes in the post, by the one in the document.
 *     @type string[] $notes     What someone should know, as sentences.
 * }
 */
function document_drafts_convert( array $document, string $connector, callable $get_image, array $note_ids = array() ): array {
	$links    = array();
	$problems = array();
	$files    = array_column( $document['files'] ?? array(), null, 'id' );
	$get_file = static function ( string $id, string $alt ) use ( $files, $get_image, &$problems ): array {
		$attributes = isset( $files[ $id ] ) ? $get_image( $files[ $id ], $alt ) : new WP_Error( 'no_file', __( 'The service did not send it.', 'document-drafts' ) );
		if ( is_wp_error( $attributes ) ) {
			$problems[] = $attributes->get_error_message();
			// Still there, so that someone can see where it belongs.
			$attributes = array_filter( compact( 'alt' ) );
		}
		return $attributes;
	};
	$get_link = static function ( string $url ) use ( $document, $connector, &$links ): string {
		$post_id = document_drafts_get_post_of_link( $url, $connector );
		if ( $post_id && current_user_can( 'read_post', $post_id ) ) {
			return (string) get_permalink( $post_id );
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( $host && wp_parse_url( $document['url'], PHP_URL_HOST ) === $host ) {
			$links[ $url ] = true;
		}
		return $url;
	};

	$result = ( new Document_Drafts_Converter( $document, $get_file, $get_link, $note_ids ) )->convert( $document['content'] );

	$notes = array();
	$count = is_array( $document['comments'] ?? null ) ? count( $document['comments'] ) : 0;
	if ( $count ) {
		/* translators: %s: Number of comments. */
		$notes[] = sprintf( _n( '%s comment in the document is still open.', '%s comments in the document are still open.', $count, 'document-drafts' ), number_format_i18n( $count ) );
	}
	$count = (int) ( $document['suggestions'] ?? 0 );
	if ( $count ) {
		/* translators: %s: Number of suggested changes. */
		$notes[] = sprintf( _n( '%s suggested change is still open. The draft has the text without it.', '%s suggested changes are still open. The draft has the text without them.', $count, 'document-drafts' ), number_format_i18n( $count ) );
	}
	foreach ( $document['missing'] ?? array() as $missing ) {
		/* translators: %s: What is missing, such as "2 drawings". */
		$notes[] = sprintf( __( 'Not in the draft: %s.', 'document-drafts' ), rtrim( $missing['what'], '.' ) );
	}
	if ( $problems ) {
		/* translators: 1: Number of pictures. 2: Reason for the first one. */
		$notes[] = sprintf( _n( '%1$s picture could not be loaded: %2$s', '%1$s pictures could not be loaded: %2$s', count( $problems ), 'document-drafts' ), number_format_i18n( count( $problems ) ), $problems[0] );
	}
	if ( $links ) {
		/* translators: %s: Number of links. */
		$notes[] = sprintf( _n( '%s link leads to another document. Visitors may not be able to open it.', '%s links lead to other documents. Visitors may not be able to open them.', count( $links ), 'document-drafts' ), number_format_i18n( count( $links ) ) );
	}
	$changes = $result['changes'];
	if ( isset( $changes['columns'] ) ) {
		$notes[] = __( 'Columns are below each other now.', 'document-drafts' );
	}
	if ( isset( $changes['todos'] ) ) {
		$notes[] = __( 'To-dos are a list now, without what is done.', 'document-drafts' );
	}
	if ( isset( $changes['moved_images'] ) ) {
		$notes[] = __( 'Pictures from a table are below it now.', 'document-drafts' );
	}

	return array(
		'blocks'    => $result['blocks'],
		'footnotes' => $result['footnotes'],
		'note_ids'  => $result['note_ids'],
		'notes'     => $notes,
	);
}

/**
 * Adds a picture of a document to the media library, unless it is there already.
 *
 * @param array  $file  The file, with its `url`.
 * @param string $alt   Alternative text.
 * @param string $key   The connector, the document and the file.
 * @param int[]  $added Gets the ID of a new file.
 * @return array|WP_Error Attributes of the image block, or an error.
 */
function document_drafts_import_image( array $file, string $alt, string $key, array &$added ) {
	$existing = document_drafts_find_image( $alt, $key );
	if ( $existing ) {
		return $existing;
	}
	if ( empty( $file['url'] ) && ! isset( $file['data'] ) ) {
		return new WP_Error( 'no_file', __( 'The service did not send it.', 'document-drafts' ) );
	}

	// A picture from an uploaded file is there already.
	$source = isset( $file['data'] ) ? array( 'data' => base64_encode( $file['data'] ) ) : array( 'url' => $file['url'] );
	$input  = $source + ( '' === $alt ? array() : array( 'alt_text' => $alt ) );
	if ( ! empty( $file['name'] ) ) {
		$input['file_name'] = $file['name'];
	}
	$result = wp_get_ability( 'core/media-upload' )->execute( $input );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$added[] = $result['id'];
	if ( ! isset( $result['block'] ) ) {
		return new WP_Error( 'no_image', __( 'It is not an image.', 'document-drafts' ) );
	}
	update_post_meta( $result['id'], DOCUMENT_DRAFTS_FILE_KEY, wp_slash( $key ) );
	return $result['block']['attributes'];
}

/**
 * Returns the image block of a picture that is in the media library already.
 *
 * @param string $alt Alternative text.
 * @param string $key The connector, the document and the file.
 * @return array|null Attributes, or null if it is not there.
 */
function document_drafts_find_image( string $alt, string $key ): ?array {
	$ids = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'numberposts' => 1,
			'fields'      => 'ids',
			'meta_key'    => DOCUMENT_DRAFTS_FILE_KEY,
			'meta_value'  => $key,
		)
	);
	return $ids ? array_filter(
		array(
			'id'       => $ids[0],
			'url'      => (string) wp_get_attachment_image_url( $ids[0], 'large' ),
			'alt'      => $alt,
			'sizeSlug' => 'large',
		)
	) : null;
}

/**
 * Finds the post that was made from the document that a link leads to.
 *
 * Every service has the ID of a document somewhere in its address, but not in the same place.
 *
 * @param string $url       Address.
 * @param string $connector Name of the connector.
 * @return int ID of the post, or 0.
 */
function document_drafts_get_post_of_link( string $url, string $connector ): int {
	preg_match_all( '~[\w-]{16,}~', (string) wp_parse_url( $url, PHP_URL_PATH ), $matches );
	$ids = $matches[0];
	foreach ( $matches[0] as $part ) {
		// Some have the title in front of it, and leave out the dashes of a UUID.
		if ( preg_match( '~(?:^|-)([0-9a-f]{8})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{12})$~', $part, $uuid ) ) {
			$ids[] = implode( '-', array_slice( $uuid, 1 ) );
			$ids[] = implode( '', array_slice( $uuid, 1 ) );
		}
	}
	return (int) current( document_drafts_get_posts( $connector, $ids ) );
}
