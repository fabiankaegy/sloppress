<?php
/**
 * The screen Posts → From a document: the documents on the left, and the draft as it will look on the right.
 */

declare( strict_types = 1 );

/** How long a document is remembered for its preview, in seconds. Its pictures come one after another. */
const DOCUMENT_DRAFTS_PREVIEW_TIME = 5 * MINUTE_IN_SECONDS;

add_action( 'init', static fn() => wp_register_script_module( 'document-drafts/button', plugins_url( 'button.js', __FILE__ ), array(), (string) filemtime( __DIR__ . '/button.js' ) ) );
add_action( 'admin_menu', 'document_drafts_add_screen' );
add_action( 'admin_init', 'document_drafts_register_functions' );
add_action( 'wp_entity_actions_api_init', 'document_drafts_add_button' );
add_action( 'wp_ajax_document_drafts_file', 'document_drafts_answer_file' );
add_action( 'template_redirect', 'document_drafts_show_preview', 0 );

/** Adds the screen. */
function document_drafts_add_screen(): void {
	wp_register_script( 'document-drafts', plugins_url( 'screen.js', __FILE__ ), array( 'wp-admin-app', 'wp-admin-app-ui', 'wp-element', 'wp-i18n' ), (string) filemtime( __DIR__ . '/screen.js' ), true );
	wp_register_style( 'document-drafts', plugins_url( 'screen.css', __FILE__ ), array(), (string) filemtime( __DIR__ . '/screen.css' ) );
	wp_register_admin_app_page(
		'document-drafts',
		array(
			'parent'     => 'edit.php',
			'title'      => __( 'From a document', 'document-drafts' ),
			'capability' => 'edit_posts',
			'data'       => 'document_drafts_get_screen',
			'script'     => 'document-drafts',
		)
	);
}

/** Adds the button next to "Add post". */
function document_drafts_add_button(): void {
	foreach ( document_drafts_get_post_types() as $type => $label ) {
		wp_register_entity_actions(
			'document-drafts',
			'postType',
			$type,
			array(
				array(
					'id'        => "document-drafts/open-{$type}",
					'label'     => __( 'From a document', 'document-drafts' ),
					'context'   => 'page-header',
					'isPrimary' => true,
				),
			),
			'document-drafts/button'
		);
	}
}

/**
 * Returns the post types that a draft can have.
 *
 * @return array<string, string> Names, by the post type.
 */
function document_drafts_get_post_types(): array {
	$types = array();
	foreach ( array( 'post', 'page' ) as $type ) {
		$object = get_post_type_object( $type );
		if ( $object && current_user_can( $object->cap->create_posts ) ) {
			$types[ $type ] = $object->labels->singular_name;
		}
	}
	return $types;
}

/** Checks if the current user can read what is shared with the connection. */
function document_drafts_can_read(): bool {
	return current_user_can( wp_get_connector_abilities()['core/document-get']['capability'] );
}

/**
 * Returns what the screen shows.
 *
 * @return array Data.
 */
function document_drafts_get_screen(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$type   = isset( $_GET['type'] ) && 'page' === $_GET['type'] ? 'page' : 'post';
	// phpcs:enable
	$service = wp_get_connector_of_use( 'document-drafts/import' );
	$answer  = $service['id'] && document_drafts_can_read()
		? wp_ask_connector( 'document-drafts/import', 'core/document-query', array_filter( compact( 'search' ) ) )
		: array( 'items' => array() );

	return array(
		'search'     => $search,
		'postType'   => $type,
		'postTypes'  => (object) document_drafts_get_post_types(),
		'service'    => $service['id'] ? wp_get_connector( $service['id'] )['name'] : null,
		'mustChoose' => 'choose' === $service['problem'],
		'canRead'    => document_drafts_can_read(),
		'connectUrl' => current_user_can( 'manage_options' ) ? admin_url( 'options-connectors.php' ) : null,
		'error'      => is_wp_error( $answer ) ? $answer->get_error_message() : null,
		'documents'  => is_wp_error( $answer ) ? array() : document_drafts_prepare_items( $answer ),
		'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
		'previewUrl' => add_query_arg( 'document-drafts-preview', '1', home_url( '/' ) ),
		'nonce'      => wp_create_nonce( 'document-drafts' ),
	);
}

/**
 * Adds to each document whether it has a post already.
 *
 * @param array $answer Answer of `core/document-query`.
 * @return array[] Documents for the list.
 */
function document_drafts_prepare_items( array $answer ): array {
	$posts = document_drafts_get_posts( $answer['connector'] ?? '', array_column( $answer['items'], 'id' ) );
	return array_map(
		static function ( array $item ) use ( $posts ): array {
			$post_id = $posts[ $item['id'] ] ?? 0;
			$time    = strtotime( $item['updated'] ?? '' );
			return array(
				'id'      => $item['id'],
				'title'   => '' === $item['title'] ? __( '(no title)' ) : $item['title'],
				'folder'  => $item['folder']['name'] ?? '',
				'status'  => $item['status'] ?? '',
				/* translators: %s: Human-readable time difference. */
				'updated' => $time ? sprintf( __( '%s ago' ), human_time_diff( $time ) ) : '',
				'editUrl' => $post_id && current_user_can( 'edit_post', $post_id ) ? get_edit_post_link( $post_id, 'raw' ) : null,
				'hasPost' => (bool) $post_id,
				// Its editor says what is different.
				'hasNews' => $post_id && $time > strtotime( get_post_meta( $post_id, DOCUMENT_DRAFTS_KEY, true )['updated'] ?? '' ),
			);
		},
		$answer['items']
	);
}

/** Registers what the screen can ask for. */
function document_drafts_register_functions(): void {
	$can_read = static fn( $id, $type ): bool => document_drafts_can_read() && isset( document_drafts_get_post_types()[ $type ] );
	wp_register_admin_app_function(
		'document-drafts/read',
		array(
			'callback'            => static function ( $id, $type ) {
				$document = document_drafts_get_document( (string) $id, true );
				return is_wp_error( $document ) ? $document : document_drafts_describe( $document, $type );
			},
			'permission_callback' => $can_read,
			'is_readonly'         => true,
		)
	);
	wp_register_admin_app_function(
		'document-drafts/create',
		array(
			'callback'            => static function ( $id, $type ) {
				$document = document_drafts_get_document( (string) $id, true );
				return is_wp_error( $document ) ? $document : document_drafts_create( $document, $type );
			},
			'permission_callback' => $can_read,
			// The list is asked for again when all are done.
			'is_readonly'         => true,
		)
	);
}

/**
 * Returns a document of the service.
 *
 * @param string $id       Its ID.
 * @param bool   $is_fresh Whether to ask the service. Otherwise, the one that this person has just opened is enough.
 * @return array|WP_Error The document.
 */
function document_drafts_get_document( string $id, bool $is_fresh ) {
	$key      = 'document_drafts_' . get_current_user_id() . '_' . md5( $id );
	$document = $is_fresh ? false : get_transient( $key );
	if ( ! $document ) {
		$document = wp_ask_connector( 'document-drafts/import', 'core/document-get', array( 'id' => $id ) );
		if ( ! is_wp_error( $document ) ) {
			set_transient( $key, $document, DOCUMENT_DRAFTS_PREVIEW_TIME );
		}
	}
	return $document;
}

/**
 * Returns what someone should know before there is a draft.
 *
 * @param array  $document The document.
 * @param string $type     Post type.
 * @return array Data.
 */
function document_drafts_describe( array $document, string $type ): array {
	$converted = document_drafts_convert( $document, $document['connector'], static fn() => array() );
	$fields    = array_map( static fn( $field ) => array_diff_key( $field, array( 'post' => true ) ), document_drafts_get_fields( $document, $type ) );
	$existing  = document_drafts_get_posts( $document['connector'], array( $document['id'] ) )[ $document['id'] ] ?? 0;
	return array(
		'title'    => $document['title'],
		'url'      => $document['url'],
		'notes'    => $converted['notes'],
		'comments' => array_map(
			static fn( $comment ) => array(
				'author' => $comment['author'] ?? '',
				'text'   => $comment['text'],
				'quote'  => $comment['quote'] ?? '',
			),
			$document['comments'] ?? array()
		),
		'fields'   => $fields,
		'hasPost'  => (bool) $existing,
		'editUrl'  => $existing && current_user_can( 'edit_post', $existing ) ? get_edit_post_link( $existing, 'raw' ) : null,
	);
}

/**
 * Creates a draft for the screen.
 *
 * @param array  $document The document.
 * @param string $type     Post type.
 * @return array|WP_Error Where to edit it, and what is missing.
 */
function document_drafts_create( array $document, string $type ) {
	$result = document_drafts_import( $document, $document['connector'], $type );
	return is_wp_error( $result ) ? $result : array(
		'editUrl' => get_edit_post_link( $result['id'], 'raw' ),
		'leftOut' => $result['left_out'],
	);
}

/** Answers for an uploaded file. The file is not stored: the browser sends it again to create the draft. */
function document_drafts_answer_file(): void {
	check_ajax_referer( 'document-drafts' );
	$type = sanitize_key( $_POST['type'] ?? '' );
	if ( ! isset( document_drafts_get_post_types()[ $type ] ) ) {
		wp_send_json_error( __( 'Sorry, you are not allowed to do that.' ), 403 );
	}
	$document = document_drafts_get_uploaded();
	if ( ! is_wp_error( $document ) ) {
		$document = isset( $_POST['create'] ) ? document_drafts_create( $document, $type ) : document_drafts_describe( $document, $type );
	}
	if ( is_wp_error( $document ) ) {
		wp_send_json_error( $document->get_error_message(), 400 );
	}
	wp_send_json_success( $document );
}

/**
 * Reads the file of the request.
 *
 * @return array|WP_Error The document.
 */
function document_drafts_get_uploaded() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Whoever calls this has checked it. The name is only compared.
	$file = $_FILES['document'] ?? null;
	if ( ! is_array( $file ) || ! is_string( $file['tmp_name'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		/* translators: %s: Size, such as "2 MB". */
		return new WP_Error( 'no_file', sprintf( __( 'The file did not arrive. This site accepts up to %s.', 'document-drafts' ), size_format( wp_max_upload_size() ) ) );
	}
	return Document_Drafts_File::read( $file['tmp_name'], $file['name'] );
}

/** Shows the draft as it will look, or one of its pictures. */
function document_drafts_show_preview(): void {
	if ( ! isset( $_GET['document-drafts-preview'] ) ) {
		return;
	}
	if ( ! wp_verify_nonce( $_REQUEST['_wpnonce'] ?? '', 'document-drafts' ) || ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.' ), '', array( 'response' => 403 ) );
	}
	$id = isset( $_GET['document'] ) && is_string( $_GET['document'] ) ? wp_unslash( $_GET['document'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only for the service.
	if ( null !== $id && ! document_drafts_can_read() ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.' ), '', array( 'response' => 403 ) );
	}
	$document = null === $id ? document_drafts_get_uploaded() : document_drafts_get_document( $id, false );
	if ( is_wp_error( $document ) ) {
		wp_die( esc_html( $document->get_error_message() ), '', array( 'response' => 400 ) );
	}
	if ( isset( $_GET['file'] ) && is_string( $_GET['file'] ) ) {
		document_drafts_show_picture( $document, wp_unslash( $_GET['file'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared.
	}

	$get_image = static function ( array $file, string $alt ) use ( $id ): array {
		$url = null === $id
			? document_drafts_get_small_picture( $file['data'] )
			: add_query_arg(
				array(
					'document-drafts-preview' => 1,
					'document'                => rawurlencode( $id ),
					'file'                    => rawurlencode( $file['id'] ),
					'_wpnonce'                => wp_create_nonce( 'document-drafts' ),
				),
				home_url( '/' )
			);
		return compact( 'url', 'alt' );
	};
	$converted = document_drafts_convert( $document, $document['connector'], $get_image );
	$blocks    = $converted['blocks'];
	if ( $converted['footnotes'] ) {
		$blocks[] = array(
			'name'        => 'core/list',
			'attributes'  => array( 'ordered' => true ),
			'innerBlocks' => array_map(
				static fn( $footnote ) => array(
					'name'       => 'core/list-item',
					'attributes' => array( 'content' => $footnote['content'] ),
				),
				$converted['footnotes']
			),
		);
	}
	array_unshift(
		$blocks,
		array(
			'name'       => 'core/heading',
			'attributes' => array(
				'level'   => 1,
				'content' => esc_html( $document['title'] ),
			),
		)
	);
	$markup = WP_Block_Markup::create(
		array(
			array(
				'name'        => 'core/group',
				'attributes'  => array(
					'layout' => array( 'type' => 'constrained' ),
					'style'  => array(
						'spacing' => array(
							'padding' => array_fill_keys( array( 'top', 'right', 'bottom', 'left' ), 'var:preset|spacing|50' ),
						),
					),
				),
				'innerBlocks' => $blocks,
			),
		)
	);
	if ( is_wp_error( $markup ) ) {
		wp_die( esc_html( $markup->get_error_message() ), '', array( 'response' => 400 ) );
	}

	add_filter( 'show_admin_bar', '__return_false' );
	// Another document shows at once. With a transition, the browser lays both texts over each other.
	remove_action( 'wp_head', 'wp_print_page_transitions', 7 );
	// Blocks add their styles while they render, so this is before the head. The converter only lets known elements and
	// attributes through, and no script runs on this page.
	$html = do_blocks( $markup );
	nocache_headers();
	// The frame runs no scripts, and browsers log an error for each one that is there.
	ob_start( static fn( $page ) => preg_replace( '#<script\b.*?</script\s*>|<link\s[^>]*\bmodulepreload\b[^>]*>#is', '', $page ) ?? $page );
	header( "Content-Security-Policy: script-src 'none'; frame-ancestors 'self'" );
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'document-drafts-preview' ); ?>>
	<div class="wp-site-blocks"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- See above. ?></div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
	exit;
}

/**
 * Loads a picture from the service and shows it, because its address must not leave the server.
 *
 * @param array  $document The document.
 * @param string $file_id  ID of the picture.
 * @return never
 */
function document_drafts_show_picture( array $document, string $file_id ): void {
	$url      = array_column( $document['files'], 'url', 'id' )[ $file_id ] ?? null;
	$response = $url ? WP_Public_Request::get(
		$url,
		array(
			'timeout'             => 10,
			'redirection'         => 3,
			'limit_response_size' => wp_max_upload_size(),
		)
	) : null;
	$body     = is_array( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ? wp_remote_retrieve_body( $response ) : '';
	$size     = '' === $body ? false : getimagesizefromstring( $body );
	if ( ! $size || ! str_starts_with( $size['mime'], 'image/' ) ) {
		status_header( 404 );
		exit;
	}
	header( 'Content-Type: ' . $size['mime'] );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: private, max-age=' . DOCUMENT_DRAFTS_PREVIEW_TIME );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- It is a picture.
	exit;
}

/**
 * Returns a picture of a file for the preview, as a part of the page.
 *
 * @param string $data The picture.
 * @return string Address with the data.
 */
function document_drafts_get_small_picture( string $data ): string {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$path = wp_tempnam( 'document-drafts' );
	file_put_contents( $path, $data );
	$editor = wp_get_image_editor( $path );
	$url    = '';
	if ( ! is_wp_error( $editor ) ) {
		$editor->resize( 1000, 1000 );
		$editor->set_quality( 70 );
		$small = $editor->save( $path . '.jpg', 'image/jpeg' );
		if ( ! is_wp_error( $small ) ) {
			$url = 'data:image/jpeg;base64,' . base64_encode( file_get_contents( $small['path'] ) );
			wp_delete_file( $small['path'] );
		}
	}
	wp_delete_file( $path );
	return $url;
}
