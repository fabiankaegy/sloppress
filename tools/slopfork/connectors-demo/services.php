<?php
/**
 * Plugin Name: Acme and Harbor, the services
 * Description: Answers the requests to the two services, which do not exist. Nothing leaves the site.
 *
 * The key for Acme is `acme_secret_demo`. The key file for Harbor is at `/?demo-services=harbor-key`.
 * `/?demo-services=down`, `busy`, `ended` and `normal` change how the services answer, for administrators.
 */

add_action(
	'init',
	function () {
		$do = $_GET['demo-services'] ?? '';
		if ( '' === $do || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( 'harbor-key' === $do ) {
			header( 'Content-Type: application/json' );
			header( 'Content-Disposition: attachment; filename=harbor-key.json' );
			echo wp_json_encode(
				array(
					'type'         => 'service_account',
					'client_email' => 'website@drafts.harbor.example',
					'private_key'  => demo_services_get_harbor_key()['private'],
				),
				JSON_PRETTY_PRINT
			);
			exit;
		}
		update_option( 'demo_services_mode', sanitize_key( $do ) );
		wp_die( 'The services are: ' . esc_html( $do ), 'Services', array( 'response' => 200 ) );
	}
);

add_filter( 'pre_http_request', 'demo_services_answer', 10, 3 );

function demo_services_answer( $response, $args, $url ) {
	$parts = wp_parse_url( $url );
	if ( in_array( $parts['host'], array( 'files.acme-pages.example', 'content.harbor.example' ), true ) ) {
		return demo_services_send_picture( $args );
	}
	if ( ! in_array( $parts['host'], array( 'api.acme-pages.example', 'login.harbor.example', 'files.harbor.example', 'texts.harbor.example', 'login.cedar.example', 'api.cedar.example', 'mcp.dune.example' ), true ) ) {
		return $response;
	}
	$mode = get_option( 'demo_services_mode' );
	update_option( 'demo_services_requests', (int) get_option( 'demo_services_requests' ) + 1, false );
	if ( 'down' === $mode ) {
		return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
	}
	if ( 'busy' === $mode ) {
		return demo_services_send( 429, array( 'message' => 'Too many requests' ), array( 'retry-after' => '120' ) );
	}
	wp_parse_str( $parts['query'] ?? '', $query );
	if ( 'mcp.dune.example' === $parts['host'] ) {
		return demo_services_answer_dune( $parts, $args, $mode );
	}
	if ( str_ends_with( $parts['host'], '.cedar.example' ) ) {
		return demo_services_answer_cedar( $parts, $args, $query, $mode );
	}
	$headers = array_change_key_case( $args['headers'] );
	$bearer  = str_replace( 'Bearer ', '', $headers['authorization'] ?? '' );

	if ( 'login.harbor.example' === $parts['host'] ) {
		list( $head, $claims, $signature ) = explode( '.', $args['body']['assertion'] ) + array( '', '', '' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The format of a JWT.
		$is_valid = 1 === openssl_verify( "$head.$claims", base64_decode( strtr( $signature, '-_', '+/' ) ), demo_services_get_harbor_key()['public'], OPENSSL_ALGO_SHA256 );
		return $is_valid && 'ended' !== $mode
			? demo_services_send(
				200,
				array(
					'access_token' => 'harbor-token',
					'expires_in'   => 3600,
				)
			)
			: demo_services_send( 400, array( 'error' => 'invalid_grant' ) );
	}

	$is_acme = 'api.acme-pages.example' === $parts['host'];
	if ( 'ended' === $mode || ( $is_acme ? 'acme_secret_demo' : 'harbor-token' ) !== $bearer ) {
		return demo_services_send( 401, array( 'message' => 'Unauthorized' ) );
	}
	return $is_acme
		? demo_services_answer_acme( substr( $parts['path'], 4 ), (array) json_decode( (string) $args['body'], true ), $query )
		: demo_services_answer_harbor( $parts['host'], substr( $parts['path'], 4 ), $query );
}

/** A picture, for everybody who has its address. */
function demo_services_send_picture( $args ) {
	$image = imagecreatetruecolor( 800, 500 );
	imagefill( $image, 0, 0, imagecolorallocate( $image, 120, 160, 185 ) );
	imagefilledrectangle( $image, 0, 330, 800, 500, imagecolorallocate( $image, 45, 85, 115 ) );
	ob_start();
	imagejpeg( $image );
	$data = ob_get_clean();
	if ( ! empty( $args['filename'] ) ) {
		file_put_contents( $args['filename'], $data );
	}
	return array( 'body' => empty( $args['filename'] ) ? $data : '' ) + demo_services_send( 200, null, array( 'content-type' => 'image/jpeg' ) );
}

function demo_services_send( $status, $body, $headers = array() ) {
	return array(
		'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( $headers + array( 'content-type' => 'application/json' ) ),
		'body'     => wp_json_encode( $body ),
		'response' => array(
			'code'    => $status,
			'message' => get_status_header_desc( $status ),
		),
		'cookies'  => array(),
		'filename' => null,
	);
}

function demo_services_get_harbor_key() {
	$key = get_option( 'demo_services_harbor_key' );
	if ( ! $key ) {
		$pair = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
		openssl_pkey_export( $pair, $private );
		$key = array(
			'private' => $private,
			'public'  => openssl_pkey_get_details( $pair )['key'],
		);
		update_option( 'demo_services_harbor_key', $key, false );
	}
	return $key;
}

/* Acme: blocks in pages. */

function demo_services_get_acme_pages() {
	$text   = static fn( $text, $style = array() ) => array( array( 'text' => $text ) + $style );
	$block  = static fn( $id, $type, $content = '', $more = array() ) => array(
		'id'        => $id,
		'type'      => $type,
		'rich_text' => is_string( $content ) ? ( '' === $content ? array() : array( array( 'text' => $content ) ) ) : $content,
	) + $more;
	$drafts = array(
		'id'   => 'a1-drafts',
		'name' => 'Drafts for the website',
	);
	$page   = static fn( $id, $title, $status, $edited, $blocks, $comments = array(), $properties = array(), $folder = null ) => array(
		'id'               => $id,
		'title'            => $title,
		'url'              => "https://acme-pages.example/$id",
		'created_time'     => '2026-10-01T09:00:00Z',
		'last_edited_time' => $edited,
		'parent'           => $folder ?? $drafts,
		'properties'       => array(
			'Status' => array(
				'type'  => 'status',
				'value' => $status,
			),
		) + $properties,
		'open_comments'    => $comments,
		'blocks'           => $blocks,
	);

	$harbour = array(
		$block( 'b1', 'paragraph', array_merge( $text( 'The harbour never sleeps. ' ), $text( 'At four in the morning', array( 'bold' => true ) ), $text( ', the first boats come back, and the ' ), $text( 'fish market', array( 'href' => 'https://example.org/market' ) ), $text( ' opens its doors.' ) ) ),
		$block( 'b2', 'heading_1', 'What to see first' ),
		$block( 'b3', 'bulleted_list_item', 'The old lighthouse', array( 'children' => array( $block( 'b4', 'bulleted_list_item', 'Open from April to October' ) ) ) ),
		$block( 'b5', 'bulleted_list_item', 'The rope walk' ),
		$block( 'b6', 'callout', 'The ferry does not run in January.' ),
		$block(
			'b7',
			'image',
			'The first boats, shortly after four.',
			array(
				'file_url'    => 'https://files.acme-pages.example/b7?signature=' . wp_generate_password( 8, false ),
				'expiry_time' => gmdate( 'Y-m-d\TH:i:s\Z', time() + HOUR_IN_SECONDS ),
				'name'        => 'boats.jpg',
				'mime_type'   => 'image/jpeg',
				'alt'         => 'Three fishing boats in the fog',
			)
		),
		$block( 'b8', 'heading_1', 'Tickets' ),
		$block(
			'b9',
			'table',
			'',
			array(
				'rows' => array(
					array( $text( 'Tour' ), $text( 'Price' ) ),
					array( $text( 'Harbour by boat' ), $text( '18 €' ) ),
					array( $text( 'Lighthouse' ), $text( '6 €' ) ),
				),
			)
		),
		$block( 'b10', 'toggle', 'How do I get there?', array( 'children' => array( $block( 'b11', 'paragraph', 'Tram 4 stops at the pier.' ) ) ) ),
		$block( 'b12', 'to_do', 'Ask for the new photos', array( 'checked' => true ) ),
		$block( 'b13', 'to_do', 'Check the prices', array( 'checked' => false ) ),
		$block( 'b14', 'video', '', array( 'external_url' => 'https://video.example/harbour' ) ),
		$block( 'b15', 'synced_database' ),
	);

	$pages = array(
		$page(
			'a1-harbour',
			'A morning in the harbour',
			'Ready',
			'2026-12-22T08:14:00Z',
			$harbour,
			array(
				array(
					'id'           => 'c1',
					'author'       => 'Ana Costa',
					'text'         => 'Can we say which tram, also at night?',
					'created_time' => '2026-12-21T16:02:00Z',
				),
			),
			array(
				'Description' => array(
					'type'  => 'rich_text',
					'value' => 'What to see between the first boat and breakfast.',
				),
				'Author'      => array(
					'type'  => 'people',
					'value' => 'Ana Costa',
				),
				'Topics'      => array(
					'type'  => 'multi_select',
					'value' => array( 'City', 'Food' ),
				),
			)
		),
		$page( 'a1-winter', 'Winter opening hours', 'In review', '2026-12-20T11:30:00Z', array( $block( 'w1', 'paragraph', 'From January, we open at ten.' ) ) ),
		$page( 'a1-team', 'New faces in the team', 'Draft', '2026-12-18T09:00:00Z', array( $block( 't1', 'paragraph', 'Say hello to Jonas and Mia.' ) ) ),
	);
	// Enough for an import that takes a while.
	$archive = array(
		'id'   => 'a1-archive',
		'name' => 'Archive',
	);
	for ( $number = 1; $number <= 230; $number++ ) {
		$pages[] = $page( "a1-old-$number", "Harbour news, issue $number", 'Published', gmdate( 'Y-m-d\TH:i:s\Z', strtotime( '2026-09-01T08:00:00Z' ) - $number * DAY_IN_SECONDS ), array( $block( "o$number", 'paragraph', "What happened in the harbour, part $number." ) ), array(), array(), $archive );
	}
	return array_column( $pages, null, 'id' );
}

function demo_services_answer_acme( $path, $body, $query ) {
	$pages = demo_services_get_acme_pages();
	if ( 'me' === $path ) {
		return demo_services_send( 200, array( 'workspace' => 'Harbour magazine' ) );
	}
	if ( 'parents' === $path ) {
		return demo_services_send(
			200,
			array(
				'results'     => array_values( array_column( array_column( $pages, 'parent' ), null, 'id' ) ),
				'next_cursor' => null,
			)
		);
	}
	if ( 'search' === $path ) {
		$found = array_values(
			array_filter(
				$pages,
				static fn( $page ) => ( '' === $body['query'] || false !== mb_stripos( $page['title'], $body['query'] ) )
					&& ( ! $body['parent'] || $body['parent'] === $page['parent']['id'] )
			)
		);
		$start = (int) ( $body['start_cursor'] ?? 0 );
		$end   = $start + $body['page_size'];
		return demo_services_send(
			200,
			array(
				'results'     => array_map( static fn( $page ) => array_diff_key( $page, array( 'blocks' => 0 ) ), array_slice( $found, $start, $body['page_size'] ) ),
				'next_cursor' => isset( $found[ $end ] ) ? (string) $end : null,
			)
		);
	}
	preg_match( '#^pages/([^/]+)(/blocks)?$#', $path, $match );
	$page = $pages[ $match[1] ?? '' ] ?? null;
	if ( ! $page ) {
		return demo_services_send( 404, array( 'message' => 'Not found' ) );
	}
	if ( empty( $match[2] ) ) {
		return demo_services_send( 200, array_diff_key( $page, array( 'blocks' => 0 ) ) );
	}
	$start = (int) ( $query['start_cursor'] ?? 0 );
	return demo_services_send(
		200,
		array(
			'results'     => array_slice( $page['blocks'], $start, 10 ),
			'next_cursor' => isset( $page['blocks'][ $start + 10 ] ) ? (string) ( $start + 10 ) : null,
		)
	);
}

/* Harbor: files in folders, and a text as a list of paragraphs. */

function demo_services_get_harbor_files() {
	$folder = array(
		'id'   => 'f-website',
		'name' => 'Website',
	);
	$file   = static fn( $id, $name, $time ) => array(
		'id'             => $id,
		'name'           => $name,
		'webViewLink'    => "https://harbor.example/d/$id",
		'createdTime'    => '2026-11-02T10:00:00Z',
		'modifiedTime'   => $time,
		'headRevisionId' => 'r' . md5( $id . $time ),
		'parent'         => $folder,
	);
	$files  = array(
		$file( 'h-report', 'Annual report: the texts', '2026-12-23T15:41:09Z' ),
		$file( 'h-press', 'Press release: a second ferry', '2026-12-19T07:20:44Z' ),
	);
	return array_column( $files, null, 'id' );
}

function demo_services_answer_harbor( $host, $path, $query ) {
	$files = demo_services_get_harbor_files();
	if ( 'about' === $path ) {
		return demo_services_send( 200, array( 'user' => array( 'emailAddress' => 'website@drafts.harbor.example' ) ) );
	}
	if ( 'files' === $path && str_contains( $query['q'], "type = 'folder'" ) ) {
		return demo_services_send( 200, array( 'files' => array( current( $files )['parent'] ) ) );
	}
	if ( 'files' === $path ) {
		preg_match( "/fullText contains '((?:[^'\\\\]|\\\\.)*)'/", $query['q'], $search );
		preg_match( "/modifiedTime >= '([^']+)'/", $query['q'], $since );
		$found = array_filter(
			$files,
			static fn( $file ) => ( empty( $search[1] ) || false !== mb_stripos( $file['name'], stripslashes( $search[1] ) ) )
				&& strtotime( $file['modifiedTime'] ) >= strtotime( $since[1] ?? '1970-01-01' )
		);
		return demo_services_send( 200, array( 'files' => array_slice( array_values( $found ), 0, (int) $query['pageSize'] ) ) );
	}
	preg_match( '#^(?:files|documents)/([^/]+)(/comments)?$#', $path, $match );
	$file = $files[ $match[1] ?? '' ] ?? null;
	if ( ! $file ) {
		return demo_services_send( 404, array( 'error' => 'notFound' ) );
	}
	if ( ! empty( $match[2] ) ) {
		$comment = static fn( $id, $text, $is_resolved ) => array(
			'id'                => $id,
			'author'            => array( 'displayName' => 'Mia Lind' ),
			'content'           => $text,
			'createdTime'       => '2026-12-23T10:00:00Z',
			'resolved'          => $is_resolved,
			'quotedFileContent' => array( 'value' => '1.2 million passengers' ),
		);
		return demo_services_send( 200, array( 'comments' => array( $comment( 'k1', 'Is this the number with the night ferry?', false ), $comment( 'k2', 'Done.', true ) ) ) );
	}
	if ( 'files.harbor.example' === $host ) {
		return demo_services_send( 200, $file );
	}
	$run  = static fn( $text, $style = array() ) => array(
		'content'   => $text,
		'textStyle' => $style,
	);
	$line = static fn( $style, ...$elements ) => array(
		'namedStyleType' => $style,
		'elements'       => $elements,
	);
	$item = static fn( $level, $text ) => $line( 'NORMAL_TEXT', $run( $text ) ) + array(
		'bullet' => array(
			'nestingLevel' => $level,
			'isOrdered'    => false,
		),
	);
	return demo_services_send(
		200,
		array(
			'openSuggestions' => 2,
			'footnotes'       => array( 'n1' => array( $run( 'Counted at the gates of the four piers.' ) ) ),
			'body'            => array(
				$line( 'TITLE', $run( $file['name'] ) ),
				$line(
					'NORMAL_TEXT',
					$run( 'A year with ' ),
					$run( '1.2 million passengers', array( 'bold' => true ) ),
					array(
						'footnoteId'     => 'n1',
						'footnoteNumber' => '1',
					),
					$run( ', more than ever before.' )
				),
				$line( 'NORMAL_TEXT', $run( '' ) ),
				$line( 'HEADING_1', $run( 'What changed' ) ),
				$item( 0, 'A second ferry' ),
				$item( 1, 'From six in the morning' ),
				$item( 1, 'Every twenty minutes' ),
				$item( 0, 'New piers' ),
				array(
					'image' => array(
						'objectId'    => 'i1',
						'contentUri'  => 'https://content.harbor.example/i1?key=' . wp_generate_password( 8, false ),
						'description' => 'The new pier in the evening',
					),
				),
				array(
					'table' => array(
						array(
							array(
								'columnSpan' => 2,
								'elements'   => array( $run( 'Passengers' ) ),
							),
						),
						array( array( 'elements' => array( $run( '2025' ) ) ), array( 'elements' => array( $run( '1.0 million' ) ) ) ),
						array( array( 'elements' => array( $run( '2026' ) ) ), array( 'elements' => array( $run( '1.2 million' ) ) ) ),
					),
				),
				array( 'drawing' => array( 'objectId' => 'd1' ) ),
			),
		)
	);
}

/* Cedar: a login, and tokens that end after a minute and work once. */

define( 'DEMO_SERVICES_CEDAR_APP', array( 'cedar-app', 'cedar-app-secret' ) );

add_action(
	'init',
	function () {
		if ( 'login' !== ( $_GET['demo-cedar'] ?? '' ) ) {
			return;
		}
		$get = array_map( 'sanitize_text_field', wp_unslash( $_GET ) );
		$service = isset( $get['resource'] ) ? 'Dune' : 'Cedar';
		$is_app  = 'Dune' === $service ? in_array( $get['client_id'] ?? '', (array) get_option( 'demo_dune_clients' ), true ) : DEMO_SERVICES_CEDAR_APP[0] === ( $get['client_id'] ?? '' );
		if ( ! $is_app || 'S256' !== ( $get['code_challenge_method'] ?? '' ) ) {
			wp_die( esc_html( "$service does not know this app." ), esc_html( $service ), array( 'response' => 400 ) );
		}
		$back = static fn( $answer ) => add_query_arg( rawurlencode_deep( $answer + array( 'state' => $get['state'] ) ), $get['redirect_uri'] );
		if ( isset( $get['account'] ) ) {
			$code = wp_generate_password( 20, false );
			set_transient( "demo_cedar_code_$code", array( $get['account'], $get['code_challenge'], $get['redirect_uri'] ), MINUTE_IN_SECONDS );
			wp_redirect( $back( array( 'code' => $code ) ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Only on a demo site.
			exit;
		}
		$link = static fn( $url, $text ) => '<p><a class="button button-large" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a></p>';
		wp_die(
			'<h1>' . $service . '</h1><p>“' . esc_html( get_bloginfo( 'name' ) ) . '” wants to read your documents. It can not change them.</p>'
			. $link( add_query_arg( 'account', 'team' ), 'Allow as Web team' )
			. $link( add_query_arg( 'account', 'ana' ), 'Allow as Ana Costa' )
			. $link( $back( array( 'error' => 'access_denied' ) ), 'Cancel' ),
			esc_html( $service ),
			array( 'response' => 200 )
		);
	}
);

function demo_services_answer_cedar( $parts, $args, $query, $mode ) {
	$tokens = get_option( 'demo_cedar_tokens', array() );
	$body   = $args['body'];
	if ( 'login.cedar.example' === $parts['host'] ) {
		$app = array( $body['client_id'] ?? '', $body['client_secret'] ?? '' );
		if ( DEMO_SERVICES_CEDAR_APP !== $app && ! in_array( $app[0], (array) get_option( 'demo_dune_clients' ), true ) ) {
			return demo_services_send( 401, array( 'error' => 'invalid_client' ) );
		}
		if ( '/revoke' === $parts['path'] ) {
			update_option( 'demo_cedar_tokens', array_diff_key( $tokens, array( $body['token'] => 0 ) ), false );
			return demo_services_send( 200, array() );
		}
		if ( 'refresh_token' === $body['grant_type'] ) {
			$account = $tokens[ $body['refresh_token'] ] ?? null;
			unset( $tokens[ $body['refresh_token'] ] );
		} else {
			$code      = get_transient( 'demo_cedar_code_' . $body['code'] );
			$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $body['code_verifier'], true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- RFC 7636.
			$account   = $code && $code[1] === $challenge && $code[2] === $body['redirect_uri'] ? $code[0] : null;
			delete_transient( 'demo_cedar_code_' . $body['code'] );
		}
		if ( ! $account || 'ended' === $mode ) {
			return demo_services_send( 400, array( 'error' => 'invalid_grant' ) );
		}
		$refresh = wp_generate_password( 20, false );
		update_option( 'demo_cedar_tokens', array( $refresh => $account ) + $tokens, false );
		return demo_services_send(
			200,
			array(
				'access_token'  => "$account." . ( time() + 2 * MINUTE_IN_SECONDS ) . '.' . wp_generate_password( 8, false ),
				'token_type'    => 'Bearer',
				'expires_in'    => 2 * MINUTE_IN_SECONDS,
				'refresh_token' => $refresh,
			)
		);
	}

	$headers = array_change_key_case( $args['headers'] );
	list( $account, $end ) = explode( '.', str_replace( 'Bearer ', '', $headers['authorization'] ?? '' ) ) + array( '', 0 );
	if ( ! in_array( $account, array( 'team', 'ana' ), true ) || $end < time() || 'ended' === $mode ) {
		return demo_services_send( 401, array( 'message' => 'Unauthorized' ) );
	}
	$note  = static fn( $id, $title, $edited, $html ) => array(
		'id'       => $id,
		'title'    => $title,
		'link'     => "https://cedar.example/n/$id",
		'edited'   => $edited,
		'revision' => 3,
		'html'     => $html,
	);
	$notes = array( $note( 'c-plan', 'Plan for January', '2026-12-21T09:30:00Z', '<h2 class="big">Themes</h2><ul><li>The second ferry</li><li>Winter in the harbour</li></ul>' ) );
	if ( 'ana' === $account ) {
		$notes[] = $note( 'c-ana', 'Interview with the captain', '2026-12-24T17:05:00Z', '<p style="color:red">“I have never missed a morning.”</p>' );
	}
	$notes = array_column( $notes, null, 'id' );
	$path  = substr( $parts['path'], 4 );
	if ( 'me' === $path ) {
		return demo_services_send( 200, array( 'name' => 'ana' === $account ? 'Ana Costa' : 'Web team' ) );
	}
	if ( 'notes' === $path ) {
		$found = array_filter( $notes, static fn( $note ) => empty( $query['text'] ) || false !== mb_stripos( $note['title'], $query['text'] ) );
		return demo_services_send(
			200,
			array(
				'notes' => array_values( $found ),
				'after' => null,
			)
		);
	}
	$note = $notes[ substr( $path, 6 ) ] ?? null;
	return $note ? demo_services_send( 200, $note ) : demo_services_send( 404, array( 'message' => 'Not found' ) );
}

/* Dune: an MCP server. `/?demo-services=changed` makes its tool for reading a tool that also writes. */

function demo_services_answer_dune( $parts, $args, $mode ) {
	$host = 'https://mcp.dune.example';
	$path = $parts['path'];
	$body = $args['body'];
	if ( '/.well-known/oauth-protected-resource/mcp' === $path ) {
		return demo_services_send(
			200,
			array(
				'resource'              => "$host/mcp",
				'authorization_servers' => array( $host ),
			)
		);
	}
	if ( '/.well-known/oauth-authorization-server' === $path ) {
		return demo_services_send(
			200,
			array(
				'issuer'                                => $host,
				'authorization_endpoint'                => home_url( '/?demo-cedar=login' ),
				'token_endpoint'                        => "$host/token",
				'registration_endpoint'                 => "$host/register",
				'revocation_endpoint'                   => "$host/revoke",
				'code_challenge_methods_supported'      => array( 'S256' ),
				'token_endpoint_auth_methods_supported' => array( 'none' ),
			)
		);
	}
	if ( '/register' === $path ) {
		$id = 'dune-' . wp_generate_password( 12, false );
		update_option( 'demo_dune_clients', array_merge( (array) get_option( 'demo_dune_clients', array() ), array( $id ) ), false );
		return demo_services_send( 201, array( 'client_id' => $id ) );
	}
	if ( '/token' === $path || '/revoke' === $path ) {
		return demo_services_answer_cedar( array( 'host' => 'login.cedar.example' ) + $parts, $args, array(), $mode );
	}

	$headers = array_change_key_case( $args['headers'] );
	list( $account, $end ) = explode( '.', str_replace( 'Bearer ', '', $headers['authorization'] ?? '' ) ) + array( '', 0 );
	if ( ! in_array( $account, array( 'team', 'ana' ), true ) || $end < time() || 'ended' === $mode ) {
		return demo_services_send( 401, array(), array( 'www-authenticate' => "Bearer resource_metadata=\"$host/.well-known/oauth-protected-resource/mcp\"" ) );
	}
	$request = json_decode( $body, true );
	$send    = static fn( $result ) => demo_services_send(
		200,
		array(
			'jsonrpc' => '2.0',
			'id'      => $request['id'],
			'result'  => array( 'resultType' => 'complete' ) + $result,
		)
	);
	$tool    = static fn( $name, $properties, $is_reading ) => array(
		'name'        => $name,
		'description' => 'For AI models.',
		'inputSchema' => array(
			'type'       => 'object',
			'properties' => $properties,
			'required'   => array( array_key_first( $properties ) ),
		),
		'annotations' => array( 'readOnlyHint' => $is_reading ),
	);
	if ( 'tools/list' === $request['method'] ) {
		$text = array( 'type' => 'string' );
		return $send(
			array(
				'tools' => array(
					$tool(
						'dune-search',
						array(
							'query' => $text,
							'limit' => array( 'type' => 'integer' ),
						),
						true
					),
					$tool( 'dune-fetch', array( 'id' => $text ), 'changed' !== $mode ),
					$tool( 'dune-delete', array( 'id' => $text ), false ),
				),
			)
		);
	}
	$page  = static fn( $id, $title, $edited, $html ) => array(
		'id'          => $id,
		'title'       => $title,
		'url'         => "https://dune.example/$id",
		'last_edited' => $edited,
		'html'        => $html,
	);
	$pages = array(
		'd-guide' => $page( 'd-guide', 'Guide for new writers', '2026-12-15T10:00:00Z', '<h2>How we write</h2><p>Short sentences, and the most important thing first.</p>' ),
		'd-trip'  => $page( 'd-trip', 'A weekend on the island', '2026-12-23T18:20:00Z', '<p>The ferry leaves at nine. Take a warm jacket.</p>' ),
	);
	$input = $request['params']['arguments'];
	$data  = 'dune-fetch' === $request['params']['name']
		? $pages[ $input['id'] ] ?? null
		: array( 'results' => array_values( array_filter( $pages, static fn( $page ) => '' === $input['query'] || false !== mb_stripos( $page['title'], $input['query'] ) ) ) );
	return $send(
		array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => wp_json_encode( $data ?? 'Not found.' ),
				),
			),
			'isError' => null === $data,
		)
	);
}
