<?php
/**
 * Plugin Name: Harbor Files
 * Description: Documents from Harbor, where files are in folders. The service does not exist.
 *
 * An example of a connector: a service with an account of its own for the site, whose key is a file. The key signs a request
 * for a token, which works for an hour. The API of the files and the one of the texts have different addresses.
 */

add_action(
	'wp_connectors_init',
	function ( WP_Connector_Registry $registry ) {
		$registry->register(
			'harbor-files',
			array(
				'name'           => 'Harbor Files',
				'description'    => 'Documents in a shared folder in Harbor.',
				'type'           => 'service',
				'api'            => array( 'https://files.harbor.example/v3/', 'https://texts.harbor.example/v1/' ),
				'authentication' => array(
					'method'          => 'api_key',
					'label'           => 'Key file of the service account',
					'is_file'         => true,
					'help'            => 'In Harbor, create a service account and download its key file. Then share a folder with the address of the account, as with a person.',
					'credentials_url' => 'https://harbor.example/service-accounts',
					'token'           => 'harbor_files_get_token',
				),
				'test'           => 'harbor_files_test',
				'provides'       => array(
					'core/document-query'        => 'harbor_files_query',
					'core/document-folder-query' => 'harbor_files_query_folders',
					'core/document-get'          => 'harbor_files_get',
				),
			)
		);
	}
);

/** Signs a request with the key file, and gets a token for it (RFC 7523). */
function harbor_files_get_token( $key, $id ) {
	$file    = json_decode( $key, true );
	$private = is_array( $file ) && isset( $file['client_email'], $file['private_key'] ) ? openssl_pkey_get_private( $file['private_key'] ) : false;
	if ( ! $private ) {
		return new WP_Error( 'connector_refused', 'This is not a key file of a service account.' );
	}
	$encode = static fn( $text ) => rtrim( strtr( base64_encode( $text ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The format of a JWT.
	$text   = $encode( '{"alg":"RS256","typ":"JWT"}' ) . '.' . $encode(
		wp_json_encode(
			array(
				'iss'   => $file['client_email'],
				'scope' => 'files.readonly texts.readonly',
				// Never an address from the file.
				'aud'   => 'https://login.harbor.example/token',
				'iat'   => time(),
				'exp'   => time() + HOUR_IN_SECONDS,
			)
		)
	);
	openssl_sign( $text, $signature, $private, OPENSSL_ALGO_SHA256 );
	$response = wp_safe_remote_post(
		'https://login.harbor.example/token',
		array(
			'redirection' => 0,
			'body'        => array(
				'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
				'assertion'  => $text . '.' . $encode( $signature ),
			),
		)
	);
	if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) >= 500 ) {
		return new WP_Error( 'connector_failed', 'Harbor did not answer.' );
	}
	$answer = json_decode( wp_remote_retrieve_body( $response ), true );
	return isset( $answer['access_token'] )
		? array(
			'token'      => $answer['access_token'],
			'expires_in' => $answer['expires_in'],
		)
		: new WP_Error( 'connector_refused', 'Harbor does not know this service account.' );
}

function harbor_files_test( $id ) {
	$about = wp_connector_request( $id, 'about' );
	return is_wp_error( $about ) ? $about : $about['user']['emailAddress'];
}

function harbor_files_query( $input, $id ) {
	$quote = static fn( $text ) => "'" . addcslashes( $text, "'\\" ) . "'";
	$query = array( "type = 'text'" );
	if ( ! empty( $input['search'] ) ) {
		$query[] = 'fullText contains ' . $quote( $input['search'] );
	}
	if ( ! empty( $input['folder'] ) ) {
		$query[] = $quote( $input['folder'] ) . ' in parents';
	}
	if ( ! empty( $input['changed_since'] ) ) {
		$query[] = 'modifiedTime >= ' . $quote( $input['changed_since'] );
	}
	$found = wp_connector_request(
		$id,
		'files',
		array(
			'query' => array_filter(
				array(
					'q'         => implode( ' and ', $query ),
					'orderBy'   => 'modifiedTime desc',
					'pageSize'  => $input['limit'],
					'pageToken' => $input['cursor'] ?? null,
				)
			),
		)
	);
	if ( is_wp_error( $found ) ) {
		return $found;
	}
	return array(
		'items' => array_map(
			static fn( $file ) => array(
				'id'      => $file['id'],
				'title'   => $file['name'],
				'url'     => $file['webViewLink'],
				'updated' => $file['modifiedTime'],
				'folder'  => $file['parent'],
				'status'  => null,
			),
			$found['files']
		),
		'next'  => $found['nextPageToken'] ?? null,
	);
}

function harbor_files_query_folders( $input, $id ) {
	$found = wp_connector_request(
		$id,
		'files',
		array(
			'query' => array_filter(
				array(
					'q'         => "type = 'folder'",
					'pageSize'  => $input['limit'],
					'pageToken' => $input['cursor'] ?? null,
				)
			),
		)
	);
	return is_wp_error( $found ) ? $found : array(
		'items' => array_map(
			static fn( $file ) => array(
				'id'     => $file['id'],
				'name'   => $file['name'],
				'parent' => $file['parent']['id'] ?? null,
			),
			$found['files']
		),
		'next'  => $found['nextPageToken'] ?? null,
	);
}

function harbor_files_get( $input, $id ) {
	$path = rawurlencode( $input['id'] );
	$file = wp_connector_request( $id, "files/$path" );
	if ( is_wp_error( $file ) ) {
		return $file;
	}
	$text = wp_connector_request( $id, "https://texts.harbor.example/v1/documents/$path", array( 'query' => array( 'suggestions' => 'PREVIEW_WITHOUT_SUGGESTIONS' ) ) );
	if ( is_wp_error( $text ) ) {
		return $text;
	}
	$comments = wp_connector_request( $id, "files/$path/comments" );

	$document = array(
		'id'          => $file['id'],
		'title'       => $file['name'],
		'url'         => $file['webViewLink'],
		'created'     => $file['createdTime'],
		'updated'     => $file['modifiedTime'],
		'version'     => $file['headRevisionId'],
		'files'       => array(),
		'missing'     => array(),
		'suggestions' => $text['openSuggestions'],
		// The document is still good when only the comments did not come.
		'comments'    => is_wp_error( $comments ) ? null : array_map(
			static fn( $comment ) => array(
				'id'      => $comment['id'],
				'author'  => $comment['author']['displayName'],
				'text'    => $comment['content'],
				'created' => $comment['createdTime'],
				'quote'   => $comment['quotedFileContent']['value'] ?? null,
			),
			array_values( array_filter( $comments['comments'], static fn( $comment ) => empty( $comment['resolved'] ) ) )
		),
		'footnotes'   => array_map( static fn( $footnote ) => '<p>' . harbor_files_get_text( $footnote ) . '</p>', $text['footnotes'] ),
	);

	$html = '';
	$list = array();
	foreach ( $text['body'] as $part ) {
		$bullet = $part['bullet'] ?? null;
		// A list is only a number for each paragraph that says how deep it is.
		$depth = $bullet ? $bullet['nestingLevel'] + 1 : 0;
		while ( count( $list ) > $depth ) {
			$html .= '</li></' . array_pop( $list ) . '>';
		}
		if ( $bullet && count( $list ) === $depth ) {
			$html .= '</li>';
		}
		while ( count( $list ) < $depth ) {
			$list[] = $bullet['isOrdered'] ? 'ol' : 'ul';
			$html  .= '<' . end( $list ) . '>';
		}

		if ( isset( $part['table'] ) ) {
			$html .= '<table>';
			foreach ( $part['table'] as $row ) {
				$html .= '<tr>';
				foreach ( $row as $cell ) {
					$html .= '<td colspan="' . (int) ( $cell['columnSpan'] ?? 1 ) . '">' . harbor_files_get_text( $cell['elements'] ) . '</td>';
				}
				$html .= '</tr>';
			}
			$html .= '</table>';
		} elseif ( isset( $part['drawing'] ) ) {
			$document['missing'][] = array(
				'what' => 'drawing',
				'url'  => $document['url'],
			);
		} elseif ( isset( $part['image'] ) ) {
			$document['files'][] = array(
				'id'      => $part['image']['objectId'],
				'url'     => $part['image']['contentUri'],
				'name'    => null,
				'type'    => null,
				'expires' => gmdate( 'Y-m-d\TH:i:s\Z', time() + 30 * MINUTE_IN_SECONDS ),
			);

			$html .= '<figure><img data-file="' . esc_attr( $part['image']['objectId'] ) . '" alt="' . esc_attr( $part['image']['description'] ) . '"></figure>';
		} else {
			$content = harbor_files_get_text( $part['elements'] );
			$element = array(
				'HEADING_1' => 'h2',
				'HEADING_2' => 'h3',
				'HEADING_3' => 'h4',
			)[ $part['namedStyleType'] ] ?? 'p';
			// People make space with empty paragraphs.
			$html .= $bullet ? "<li>$content" : ( '' === trim( $content ) || 'TITLE' === $part['namedStyleType'] ? '' : "<$element>$content</$element>" );
		}
	}
	while ( $list ) {
		$html .= '</li></' . array_pop( $list ) . '>';
	}
	$document['content'] = $html;
	return $document;
}

function harbor_files_get_text( $elements ) {
	$html = '';
	foreach ( $elements as $element ) {
		if ( isset( $element['footnoteId'] ) ) {
			$html .= '<sup data-footnote="' . esc_attr( $element['footnoteId'] ) . '">' . esc_html( $element['footnoteNumber'] ) . '</sup>';
			continue;
		}
		$text  = esc_html( $element['content'] );
		$style = $element['textStyle'] ?? array();
		$text  = empty( $style['bold'] ) ? $text : "<strong>$text</strong>";
		$text  = empty( $style['italic'] ) ? $text : "<em>$text</em>";
		$html .= empty( $style['link'] ) ? $text : '<a href="' . esc_url( $style['link'] ) . "\">$text</a>";
	}
	return $html;
}
