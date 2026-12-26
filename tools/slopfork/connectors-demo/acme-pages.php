<?php
/**
 * Plugin Name: Acme Pages
 * Description: Documents from Acme Pages, where pages are in other pages and are made of blocks. The service does not exist.
 *
 * An example of a connector: a service with a plain key and an own format.
 */

add_action(
	'wp_connectors_init',
	function ( WP_Connector_Registry $registry ) {
		$registry->register(
			'acme-pages',
			array(
				'name'           => 'Acme Pages',
				'description'    => 'Pages and drafts that your team writes in Acme.',
				'type'           => 'service',
				'api'            => array( 'https://api.acme-pages.example/v1/' ),
				'authentication' => array(
					'method'          => 'api_key',
					'label'           => 'Secret of the connection',
					'help'            => 'In Acme, create a connection that can only read, and copy its secret. Then share a page with it: it can also read all pages below that one.',
					'credentials_url' => 'https://acme-pages.example/connections',
					'constant_name'   => 'ACME_PAGES_KEY',
				),
				'test'           => 'acme_pages_test',
				'provides'       => array(
					'core/document-query'        => 'acme_pages_query',
					'core/document-folder-query' => 'acme_pages_query_folders',
					'core/document-get'          => 'acme_pages_get',
				),
			)
		);
	}
);

function acme_pages_test( $id ) {
	$me = wp_connector_request( $id, 'me' );
	return is_wp_error( $me ) ? $me : $me['workspace'];
}

function acme_pages_query( $input, $id ) {
	$found = wp_connector_request(
		$id,
		'search',
		array(
			'method' => 'POST',
			'body'   => array(
				'query'        => $input['search'] ?? '',
				'parent'       => $input['folder'] ?? null,
				'page_size'    => $input['limit'],
				'start_cursor' => $input['cursor'] ?? null,
			),
		)
	);
	if ( is_wp_error( $found ) ) {
		return $found;
	}
	// The service can not filter by the time, but the newest ones come first.
	$since = isset( $input['changed_since'] ) ? strtotime( $input['changed_since'] ) : 0;
	$pages = array_filter( $found['results'], static fn( $page ) => strtotime( $page['last_edited_time'] ) >= $since );
	return array(
		'items' => array_map(
			static fn( $page ) => array(
				'id'      => $page['id'],
				'title'   => $page['title'],
				'url'     => $page['url'],
				'updated' => $page['last_edited_time'],
				'folder'  => $page['parent'],
				'status'  => $page['properties']['Status']['value'] ?? null,
			),
			$pages
		),
		'next'  => count( $pages ) < count( $found['results'] ) ? null : $found['next_cursor'],
	);
}

/** A page is a folder when there are pages in it. */
function acme_pages_query_folders( $input, $id ) {
	$found = wp_connector_request(
		$id,
		'parents',
		array(
			'query' => array_filter(
				array(
					'page_size'    => $input['limit'],
					'start_cursor' => $input['cursor'] ?? null,
				)
			),
		)
	);
	return is_wp_error( $found ) ? $found : array(
		'items' => $found['results'],
		'next'  => $found['next_cursor'],
	);
}

function acme_pages_get( $input, $id ) {
	$page = wp_connector_request( $id, 'pages/' . rawurlencode( $input['id'] ) );
	if ( is_wp_error( $page ) ) {
		return $page;
	}

	// The blocks come in pages.
	$blocks = array();
	$cursor = null;
	do {
		$part = wp_connector_request( $id, 'pages/' . rawurlencode( $input['id'] ) . '/blocks', array( 'query' => array_filter( array( 'start_cursor' => $cursor ) ) ) );
		if ( is_wp_error( $part ) ) {
			return $part;
		}
		$blocks = array_merge( $blocks, $part['results'] );
		$cursor = $part['next_cursor'];
	} while ( $cursor );

	$document = array(
		'id'         => $page['id'],
		'title'      => $page['title'],
		'url'        => $page['url'],
		'created'    => $page['created_time'],
		'updated'    => $page['last_edited_time'],
		// The time of the service is rounded to minutes.
		'version'    => md5( wp_json_encode( array_map( 'acme_pages_without_addresses', $blocks ) ) ),
		'files'      => array(),
		'missing'    => array(),
		'properties' => array(),
		'comments'   => array_map(
			static fn( $comment ) => array(
				'id'      => $comment['id'],
				'author'  => $comment['author'],
				'text'    => $comment['text'],
				'created' => $comment['created_time'],
				'quote'   => null,
			),
			$page['open_comments']
		),
	);
	$types    = array(
		'rich_text'    => 'text',
		'status'       => 'choice',
		'people'       => 'person',
		'multi_select' => 'list',
	);
	foreach ( $page['properties'] as $name => $property ) {
		$document['properties'][] = array(
			'name'  => $name,
			'type'  => $types[ $property['type'] ] ?? 'text',
			'value' => $property['value'],
		);
	}
	$document['content'] = acme_pages_get_html( $blocks, $document );
	return $document;
}

/** The address of a picture is another one each time, so it does not count for the version. */
function acme_pages_without_addresses( $block ) {
	unset( $block['file_url'], $block['expiry_time'] );
	$block['children'] = array_map( 'acme_pages_without_addresses', $block['children'] ?? array() );
	return $block;
}

/** Translates the blocks of the service. */
function acme_pages_get_html( $blocks, &$document ) {
	$html = '';
	$list = '';
	foreach ( $blocks as $block ) {
		$type  = $block['type'];
		$text  = acme_pages_get_text( $block['rich_text'] ?? array() );
		$inner = acme_pages_get_html( $block['children'] ?? array(), $document );

		// Items of a list are next to each other, without anything around them.
		$needs = array(
			'bulleted_list_item' => 'ul',
			'to_do'              => 'ul',
			'numbered_list_item' => 'ol',
		)[ $type ] ?? '';
		if ( $needs !== $list ) {
			$html .= ( $list ? "</$list>" : '' ) . ( $needs ? "<$needs>" : '' );
			$list  = $needs;
		}

		switch ( $type ) {
			case 'paragraph':
				$html .= '' === $text ? '' : "<p>$text</p>$inner";
				break;
			case 'heading_1':
			case 'heading_2':
			case 'heading_3':
				// The title of the page is the first level.
				$level = 1 + (int) substr( $type, -1 );
				$html .= "<h$level>$text</h$level>";
				break;
			case 'bulleted_list_item':
			case 'numbered_list_item':
				$html .= "<li>$text$inner</li>";
				break;
			case 'to_do':
				$html .= '<li data-checked="' . ( $block['checked'] ? 'true' : 'false' ) . "\">$text$inner</li>";
				break;
			case 'quote':
				$html .= "<blockquote><p>$text</p>$inner</blockquote>";
				break;
			case 'callout':
				$html .= "<aside><p>$text</p>$inner</aside>";
				break;
			case 'toggle':
				$html .= "<details><summary>$text</summary>$inner</details>";
				break;
			case 'code':
				$html .= '<pre><code data-language="' . esc_attr( $block['language'] ) . "\">$text</code></pre>";
				break;
			case 'divider':
				$html .= '<hr>';
				break;
			case 'image':
				$document['files'][] = array(
					'id'      => $block['id'],
					'url'     => $block['file_url'],
					'name'    => $block['name'],
					'type'    => $block['mime_type'],
					'expires' => $block['expiry_time'],
				);

				$html .= '<figure><img data-file="' . esc_attr( $block['id'] ) . '" alt="' . esc_attr( $block['alt'] ) . '">' . ( '' === $text ? '' : "<figcaption>$text</figcaption>" ) . '</figure>';
				break;
			case 'table':
				$html .= '<table><thead>';
				foreach ( $block['rows'] as $index => $row ) {
					$cell  = 0 === $index ? 'th' : 'td';
					$html .= '<tr>' . implode( '', array_map( static fn( $text ) => "<$cell>" . acme_pages_get_text( $text ) . "</$cell>", $row ) ) . '</tr>' . ( 0 === $index ? '</thead><tbody>' : '' );
				}
				$html .= '</tbody></table>';
				break;
			case 'video':
				$html .= '<figure data-embed="' . esc_url( $block['external_url'] ) . '"></figure>';
				break;
			default:
				$document['missing'][] = array(
					'what' => str_replace( '_', ' ', $type ),
					'url'  => $document['url'] . '#' . $block['id'],
				);
		}
	}
	return $html . ( $list ? "</$list>" : '' );
}

function acme_pages_get_text( $parts ) {
	$html = '';
	foreach ( $parts as $part ) {
		$text = esc_html( $part['text'] );
		foreach ( array(
			'bold'          => 'strong',
			'italic'        => 'em',
			'strikethrough' => 's',
			'code'          => 'code',
		) as $name => $element ) {
			$text = empty( $part[ $name ] ) ? $text : "<$element>$text</$element>";
		}
		$html .= empty( $part['href'] ) ? $text : '<a href="' . esc_url( $part['href'] ) . "\">$text</a>";
	}
	return $html;
}
