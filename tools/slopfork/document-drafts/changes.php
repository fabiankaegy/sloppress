<?php
/**
 * What happens when a document changes after it became a post.
 *
 * There are three versions: the document as it was imported, the document now, and the post now. The difference between the
 * first two is what someone can take over. The browser looks for the blocks in the post, because that can have changes that
 * are not saved. Nothing changes a post on its own.
 */

declare( strict_types = 1 );

add_action( 'rest_api_init', 'document_drafts_register_routes' );
add_action( 'init', 'document_drafts_register_decided', 20 );
add_action( 'enqueue_block_editor_assets', 'document_drafts_enqueue_editor' );

/** Registers the routes for the editor. */
function document_drafts_register_routes(): void {
	$route = array(
		'args'                => array( 'post' => array( 'type' => 'integer' ) ),
		'permission_callback' => static fn( WP_REST_Request $request ): bool => current_user_can( 'edit_post', $request['post'] ) && is_array( get_post_meta( $request['post'], DOCUMENT_DRAFTS_KEY, true ) ),
	);
	register_rest_route(
		'document-drafts/v1',
		'/posts/(?P<post>\d+)/changes',
		array(
			$route + array(
				'methods'  => 'GET',
				'callback' => static fn( WP_REST_Request $request ) => document_drafts_get_changes_of_post( get_post( $request['post'] ) ),
			),
			$route + array(
				// A newer version of a file.
				'methods'  => 'POST',
				'callback' => static function ( WP_REST_Request $request ) {
					$document = document_drafts_get_uploaded();
					return is_wp_error( $document ) ? $document : document_drafts_get_changes( get_post( $request['post'] ), $document );
				},
			),
		)
	);
}

/**
 * Registers the field that the editor saves together with the changes. So someone who leaves without saving is asked again.
 */
function document_drafts_register_decided(): void {
	foreach ( array( 'post', 'page' ) as $type ) {
		register_post_meta(
			$type,
			DOCUMENT_DRAFTS_DECIDED_KEY,
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => static fn( $allowed, $key, $post_id ): bool => current_user_can( 'edit_post', $post_id ),
			)
		);
	}
	$decide = static function ( $meta_id, $post_id, $key, $value ): void {
		$next = DOCUMENT_DRAFTS_DECIDED_KEY === $key ? get_post_meta( $post_id, DOCUMENT_DRAFTS_NEXT_KEY, true ) : null;
		if ( is_array( $next ) && $value === $next['version'] ) {
			update_post_meta( $post_id, DOCUMENT_DRAFTS_KEY, wp_slash( $next ) );
			delete_post_meta( $post_id, DOCUMENT_DRAFTS_NEXT_KEY );
		}
	};
	add_action( 'added_post_meta', $decide, 10, 4 );
	add_action( 'updated_post_meta', $decide, 10, 4 );
}

/**
 * Asks the service for the document of a post, and compares it.
 *
 * @param WP_Post $post The post.
 * @return array|WP_Error See document_drafts_get_changes().
 */
function document_drafts_get_changes_of_post( WP_Post $post ) {
	list( $connector, $id ) = explode( '/', (string) get_post_meta( $post->ID, DOCUMENT_DRAFTS_ID_KEY, true ), 2 ) + array( '', '' );
	$base                   = get_post_meta( $post->ID, DOCUMENT_DRAFTS_KEY, true );
	$unchanged              = document_drafts_describe_source( $base, 'file' === $connector ) + array( 'changes' => array() );
	if ( 'file' === $connector || ! document_drafts_can_read() ) {
		return $unchanged;
	}
	$document = wp_ask_connector( 'document-drafts/import', 'core/document-get', array( 'id' => $id ) );
	if ( is_wp_error( $document ) ) {
		return $document;
	}
	if ( $document['connector'] !== $connector ) {
		return new WP_Error( 'another_service', __( 'The document is from a service that is not connected anymore.', 'document-drafts' ), array( 'status' => 409 ) );
	}
	return null !== $base['version'] && $document['version'] === $base['version'] ? $unchanged : document_drafts_get_changes( $post, $document );
}

/**
 * Says where a post is from.
 *
 * @param array $base    The document as it was imported.
 * @param bool  $is_file Whether it was a file.
 * @return array Data for the editor.
 */
function document_drafts_describe_source( array $base, bool $is_file ): array {
	return array(
		'title'  => $base['title'],
		'url'    => $base['url'],
		'isFile' => $is_file,
		'date'   => wp_date( get_option( 'date_format' ), $base['imported'] ),
	);
}

/**
 * Compares a newer version of a document with the one that a post was made from.
 *
 * @param WP_Post $post     The post.
 * @param array   $document The newer version.
 * @return array {
 *     Data for the editor and for agents.
 *
 *     @type string  $title     Title of the document.
 *     @type string  $url       Its address.
 *     @type string  $date      When the post got its content the last time.
 *     @type string  $version   What to save in DOCUMENT_DRAFTS_DECIDED_KEY.
 *     @type array[] $changes   {
 *         The changes, in the order of the document.
 *
 *         @type string  $type       'changed', 'new', 'gone', 'title' or 'footnote'.
 *         @type string  $before     Markup of the block in the last version, or the text. Empty for a new one.
 *         @type string  $after      The same in the newer version. Empty for one that is gone.
 *         @type string  $follows    For a new one: the markup of the block before it in the last version. Empty for the start.
 *         @type array[] $difference The words, see Document_Drafts_Text::get_difference().
 *     }
 *     @type array[] $footnotes Footnotes of the newer version, in the format of the meta.
 * }
 */
function document_drafts_get_changes( WP_Post $post, array $document ): array {
	list( $connector, $id ) = explode( '/', (string) get_post_meta( $post->ID, DOCUMENT_DRAFTS_ID_KEY, true ), 2 );
	$base                   = get_post_meta( $post->ID, DOCUMENT_DRAFTS_KEY, true );
	$added                  = array();
	$get_image              = static fn( bool $may_add ) => static function ( array $file, string $alt ) use ( $connector, $id, $may_add, &$added ) {
		$key = "{$connector}/{$id}/{$file['id']}";
		if ( $may_add ) {
			return current_user_can( 'upload_files' ) ? document_drafts_import_image( $file, $alt, $key, $added ) : new WP_Error( 'not_allowed', __( 'Sorry, you are not allowed to upload files.' ) );
		}
		return document_drafts_find_image( $alt, $key ) ?? new WP_Error( 'no_image' );
	};

	// The last version only has the text. Its pictures are in the library, by their ID in the document.
	preg_match_all( '~data-file="([^"]+)"~', $base['content'], $matches );
	$last  = document_drafts_convert( array( 'files' => array_map( static fn( $file_id ) => array( 'id' => html_entity_decode( $file_id ) ), $matches[1] ) ) + $base, $connector, $get_image( false ), $base['note_ids'] );
	$next  = document_drafts_convert( array( 'last_title' => $base['title'] ) + $document, $connector, $get_image( true ), $base['note_ids'] );
	$lines = array_map(
		// One block for each, so that a change in one is not a change in the others. A footnote that only has another
		// number has not changed. The editor numbers them again.
		static fn( array $converted ): array => array_map( static fn( array $block ): string => (string) preg_replace( '~(<sup data-fn=.*?>)\d+(</a></sup>)~', '$1*$2', WP_Block_Markup::create( array( $block ) ) ), $converted['blocks'] ),
		array( $last, $next )
	);

	$notes   = array_column( $last['footnotes'], 'content', 'id' );
	$changes = array();
	$add     = static function ( string $type, string $before, string $after, string $follows = '' ) use ( &$changes, $notes, $next ): void {
		$difference = Document_Drafts_Text::get_difference( $before, $after );
		foreach ( $next['footnotes'] as $footnote ) {
			if ( ! isset( $notes[ $footnote['id'] ] ) && str_contains( $after, $footnote['id'] ) ) {
				$difference[] = array(
					'type' => 'new',
					/* translators: %s: Text of a footnote. */
					'text' => sprintf( __( '(Footnote: %s)', 'document-drafts' ), Document_Drafts_Text::get_plain_text( $footnote['content'] ) ),
				);
			}
		}
		$changes[]  = compact( 'type', 'before', 'after', 'follows', 'difference' );
	};
	if ( $document['title'] !== $base['title'] ) {
		$add( 'title', esc_html( $base['title'] ), esc_html( $document['title'] ) );
	}

	require_once ABSPATH . WPINC . '/wp-diff.php';
	$follows = '';
	foreach ( ( new Text_Diff( 'auto', $lines ) )->getDiff() as $part ) {
		if ( $part instanceof Text_Diff_Op_copy ) {
			$follows = end( $part->orig );
			continue;
		}
		$old = array_values( $part->orig ? $part->orig : array() );
		$new = array_values( $part->final ? $part->final : array() );
		foreach ( $old as $before ) {
			// The first one that is like it. What is before that is new.
			$index = array_find_key( $new, static fn( string $after ): bool => document_drafts_is_similar( $before, $after ) );
			if ( null === $index ) {
				$add( 'gone', $before, '' );
				continue;
			}
			foreach ( array_splice( $new, 0, $index ) as $after ) {
				$add( 'new', '', $after, $follows );
				$follows = $after;
			}
			$add( 'changed', $before, array_shift( $new ) );
			$follows = $before;
		}
		foreach ( $new as $after ) {
			$add( 'new', '', $after, $follows );
			$follows = $after;
		}
	}

	foreach ( $next['footnotes'] as $footnote ) {
		if ( isset( $notes[ $footnote['id'] ] ) && $notes[ $footnote['id'] ] !== $footnote['content'] ) {
			$add( 'footnote', $notes[ $footnote['id'] ], $footnote['content'] );
		}
	}

	$version         = (string) ( $document['version'] ?? md5( (string) wp_json_encode( array( $document['title'], $document['content'], $document['footnotes'] ) ) ) );
	$next_base       = array( 'version' => $version ) + document_drafts_get_base( $document, $next['note_ids'] + $base['note_ids'] );
	$has_differences = (bool) $changes;
	// Only the time or a comment is different, so there is nothing to decide.
	update_post_meta( $post->ID, $has_differences ? DOCUMENT_DRAFTS_NEXT_KEY : DOCUMENT_DRAFTS_KEY, wp_slash( $next_base ) );

	return document_drafts_describe_source( $base, 'file' === $connector ) + array(
		'version'   => $version,
		'changes'   => $changes,
		'footnotes' => $next['footnotes'],
	);
}

/**
 * Checks if a block can be another version of one: it is of the same kind, and has some of its words.
 *
 * @param string $before Markup of the block.
 * @param string $after  Markup of the other one.
 * @return bool Whether it can.
 */
function document_drafts_is_similar( string $before, string $after ): bool {
	if ( explode( ' ', $before )[1] !== explode( ' ', $after )[1] ) {
		return false;
	}
	$count = 0;
	$same  = 0;
	foreach ( Document_Drafts_Text::get_difference( $before, $after ) as $part ) {
		$words  = substr_count( $part['text'], ' ' ) + 1;
		$count += $words;
		$same  += 'same' === $part['type'] ? $words : 0;
	}
	// A picture has no words.
	return 0 === $count || $same / $count > 0.3;
}

/** Loads the panel of the editor, for posts that were made from a document. */
function document_drafts_enqueue_editor(): void {
	$post = get_post();
	if ( ! $post || ! is_array( get_post_meta( $post->ID, DOCUMENT_DRAFTS_KEY, true ) ) ) {
		return;
	}
	wp_enqueue_script( 'document-drafts-editor', plugins_url( 'editor.js', __FILE__ ), array( 'wp-api-fetch', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-notices', 'wp-plugins' ), (string) filemtime( __DIR__ . '/editor.js' ), true );
	wp_enqueue_style( 'document-drafts-editor', plugins_url( 'editor.css', __FILE__ ), array(), (string) filemtime( __DIR__ . '/editor.css' ) );
}
