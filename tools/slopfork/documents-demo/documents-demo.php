<?php
/**
 * Plugin Name: Documents demo
 * Description: Documents of a pottery studio, as another service would give them. Everything in them is made up, and nothing leaves the site.
 */

/**
 * Returns all documents. Each file has its properties in a comment at the start, and the HTML after it.
 *
 * @return array[] Documents by ID, the newest first.
 */
function documents_demo_get_all(): array {
	$documents = array();
	foreach ( glob( __DIR__ . '/documents/*.html' ) as $file ) {
		list( $head, $content )     = explode( "-->\n", file_get_contents( $file ), 2 );
		$document                   = json_decode( str_replace( '<!--', '', $head ), true, 512, JSON_THROW_ON_ERROR );
		if ( isset( $document['later'] ) && get_option( 'documents_demo_later' ) ) {
			// Somebody worked on it again.
			$content             = strtr( $content, $document['later'] );
			$document['updated'] = gmdate( 'Y-m-d\TH:i:s\Z' );
		}
		unset( $document['later'] );
		$document['content']        = trim( preg_replace( '~>\s*\n\s*<~', '><', $content ) );
		$document['version']        = md5( $content );
		$document['footnotes']      = array_filter( $document['footnotes'] ?? array(), static fn( $id ) => str_contains( $content, "data-footnote=\"{$id}\"" ), ARRAY_FILTER_USE_KEY );
		$document['url']            = "https://docs.example.com/document/d/{$document['id']}/edit";
		foreach ( $document['files'] ?? array() as $index => $file ) {
			$document['files'][ $index ]['url'] = "https://www.example.com/studio-docs/{$file['name']}";
		}
		$documents[ $document['id'] ] = $document + array(
			'footnotes'   => array(),
			'files'       => array(),
			'properties'  => array(),
			'comments'    => array(),
			'suggestions' => 0,
			'missing'     => array(),
			'status'      => null,
		);
	}
	uasort( $documents, static fn( $a, $b ) => strcmp( $b['updated'], $a['updated'] ) );
	return $documents;
}

// `/?documents-demo=later` changes some of the documents, and `/?documents-demo=now` brings them back. For administrators.
add_action(
	'init',
	static function () {
		$do = $_GET['documents-demo'] ?? '';
		if ( in_array( $do, array( 'now', 'later' ), true ) && current_user_can( 'manage_options' ) ) {
			update_option( 'documents_demo_later', 'later' === $do );
			wp_die( 'later' === $do ? 'The documents have changed.' : 'The documents are as they were.', 'Documents', array( 'response' => 200 ) );
		}
	}
);

/** Answers `core/document-query`. */
function documents_demo_query( array $input ): array {
	$words = preg_split( '~\s+~', mb_strtolower( $input['search'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
	$items = array();
	foreach ( documents_demo_get_all() as $document ) {
		$text = mb_strtolower( "{$document['title']} {$document['folder']['name']} " . wp_strip_all_tags( $document['content'] ) );
		if ( array_filter( $words, static fn( $word ) => ! str_contains( $text, $word ) ) || ( isset( $input['folder'] ) && $input['folder'] !== $document['folder']['id'] ) ) {
			continue;
		}
		$items[] = array_intersect_key( $document, array_flip( array( 'id', 'title', 'url', 'updated', 'folder', 'status' ) ) );
	}
	return array(
		'items' => array_slice( $items, 0, $input['limit'] ?? 20 ),
		'next'  => null,
	);
}

/** Answers `core/document-get`. */
function documents_demo_get( array $input ) {
	$document = documents_demo_get_all()[ $input['id'] ] ?? null;
	return $document ? array_diff_key( $document, array_flip( array( 'folder', 'status' ) ) ) : new WP_Error( 'connector_not_found', 'There is no such document.', array( 'status' => 404 ) );
}

add_action( 'wp_connectors_init', 'documents_demo_register' );

function documents_demo_register( WP_Connector_Registry $registry ): void {
	$registry->register(
		'documents-demo',
		array(
			'name'           => 'Studio Docs',
			'description'    => 'Drafts and briefs that the team writes.',
			'type'           => 'service',
			'api'            => array( 'https://docs.example.com/' ),
			'authentication' => array( 'method' => 'api_key' ),
			'test'           => static fn() => 'Studio Nord',
			'provides'       => array(
				'core/document-query' => 'documents_demo_query',
				'core/document-get'   => 'documents_demo_get',
			),
		)
	);
}

// The pictures are at an address of the service, but nothing is sent there.
add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		if ( ! str_starts_with( $url, 'https://www.example.com/studio-docs/' ) ) {
			return $response;
		}
		$body = file_get_contents( get_theme_root() . '/twentytwentyfive/assets/images/' . basename( $url ) );
		if ( ! empty( $args['filename'] ) ) {
			file_put_contents( $args['filename'], $body );
			$body = '';
		}
		return array(
			'headers'  => array( 'content-type' => 'image/webp' ),
			'body'     => $body,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => $args['filename'] ?? null,
		);
	},
	10,
	3
);
