<?php
/**
 * Plugin Name: Elm and Fern, the services
 * Description: Answers the requests to the two services with tasks, which do not exist. Needs services.php.
 *
 * The token for Elm is `elm_token_demo`. The app for Fern is the one of Cedar. `/?demo-tasks=1` shows both services as their own
 * people see them, and there somebody can move a task on.
 */

/** The states of both services: Elm has columns with free names, and Fern has a type for each. */
const DEMO_TASKS_STATES = array(
	'elm'  => array(
		array( 'c1', 'To do', 'unstarted' ),
		array( 'c2', 'With Jonas', 'started' ),
		array( 'c3', 'Client looks at it', 'started' ),
		array( 'c4', 'Online', 'completed' ),
	),
	'fern' => array(
		array( 's0', 'Backlog', 'backlog' ),
		array( 's1', 'Todo', 'unstarted' ),
		array( 's2', 'In progress', 'started' ),
		array( 's3', 'Done', 'completed' ),
		array( 's4', 'Canceled', 'canceled' ),
	),
);

const DEMO_TASKS_LISTS = array(
	'elm'  => array(
		'b-web'    => 'Website',
		'b-photos' => 'Photos and video',
	),
	'fern' => array(
		't-web' => 'Web team',
		't-dev' => 'Development',
	),
);

const DEMO_TASKS_PEOPLE = array(
	'p-ana'   => 'Ana Costa',
	'p-jonas' => 'Jonas Weber',
	'p-mia'   => 'Mia Lind',
);

function demo_tasks_get( $service ) {
	$tasks = get_option( 'demo_tasks' );
	if ( ! is_array( $tasks ) ) {
		$new   = static fn( $service, $list, $title, $state, $person, $due, $days ) => array(
			'service'  => $service,
			'list'     => $list,
			'title'    => $title,
			'text'     => '',
			'state'    => $state,
			'person'   => $person,
			'due'      => $due,
			'updated'  => gmdate( 'Y-m-d\TH:i:s\Z', time() - $days * DAY_IN_SECONDS ),
			'comments' => array(),
		);
		$tasks = array(
			'e1' => $new( 'elm', 'b-web', 'New prices for the summer', 'c2', 'p-jonas', '2027-01-15', 1 ),
			'e2' => $new( 'elm', 'b-photos', 'Photos of the new pier', 'c1', null, null, 3 ),
			'f1' => $new( 'fern', 't-web', 'Form for the newsletter', 's2', 'p-mia', '2027-01-08', 2 ),
		);
		update_option( 'demo_tasks', $tasks, false );
	}
	return array_filter( $tasks, static fn( $task ) => $task['service'] === $service );
}

function demo_tasks_save( $id, $task ) {
	$task['updated'] = gmdate( 'Y-m-d\TH:i:s\Z' );
	update_option( 'demo_tasks', array( $id => $task ) + (array) get_option( 'demo_tasks' ), false );
	return $task;
}

function demo_tasks_add( $service, $task ) {
	$id = $service[0] . ( count( (array) get_option( 'demo_tasks' ) ) + 1 );
	demo_tasks_save(
		$id,
		$task + array(
			'service'  => $service,
			'text'     => '',
			'person'   => null,
			'due'      => null,
			'state'    => 'elm' === $service ? 'c1' : 's1',
			'comments' => array(),
		)
	);
	return $id;
}

add_filter(
	'pre_http_request',
	function ( $response, $args, $url ) {
		$parts = wp_parse_url( $url );
		if ( ! in_array( $parts['host'], array( 'api.elm.example', 'api.fern.example' ), true ) ) {
			return $response;
		}
		$mode = get_option( 'demo_services_mode' );
		$body = (array) json_decode( (string) $args['body'], true );
		if ( 'down' === $mode ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}
		if ( 'busy' === $mode ) {
			return demo_services_send( 429, array(), array( 'retry-after' => '60' ) );
		}
		wp_parse_str( $parts['query'] ?? '', $query );
		$headers = array_change_key_case( $args['headers'] );
		if ( 'api.elm.example' === $parts['host'] ) {
			return 'elm_token_demo' === ( $headers['x-elm-token'] ?? '' ) && 'ended' !== $mode
				? demo_tasks_answer_elm( $args['method'], substr( $parts['path'], 3 ), $query, $body )
				: demo_services_send( 401, array() );
		}
		list( $account, $end ) = explode( '.', str_replace( 'Bearer ', '', $headers['authorization'] ?? '' ) ) + array( '', 0 );
		return in_array( $account, array( 'team', 'ana' ), true ) && $end > time() && 'ended' !== $mode
			? demo_tasks_answer_fern( $body['operation'], $body['variables'], 'ana' === $account ? 'Ana Costa' : 'Web team' )
			: demo_services_send( 401, array() );
	},
	10,
	3
);

function demo_tasks_answer_elm( $method, $path, $query, $body ) {
	$card  = static function ( $id, $task ) {
		return array(
			'id'               => $id,
			'name'             => $task['title'],
			'desc'             => $task['text'],
			'url'              => home_url( "/?demo-tasks=$id" ),
			'columnId'         => $task['state'],
			'member'           => $task['person'] ? array(
				'id'       => $task['person'],
				'fullName' => DEMO_TASKS_PEOPLE[ $task['person'] ],
			) : null,
			'due'              => $task['due'],
			'dateLastActivity' => $task['updated'],
			'comments'         => $task['comments'],
			'board'            => array(
				'id'      => $task['list'],
				'name'    => DEMO_TASKS_LISTS['elm'][ $task['list'] ],
				'columns' => array_map(
					static fn( $state ) => array(
						'id'     => $state[0],
						'name'   => $state[1],
						'isDone' => 'completed' === $state[2],
					),
					DEMO_TASKS_STATES['elm']
				),
			),
		);
	};
	$tasks = demo_tasks_get( 'elm' );
	if ( 'members/me' === $path ) {
		return demo_services_send( 200, array( 'fullName' => 'Website of the harbour' ) );
	}
	if ( 'boards' === $path ) {
		return demo_services_send( 200, array_map( static fn( $id, $name ) => compact( 'id', 'name' ), array_keys( DEMO_TASKS_LISTS['elm'] ), DEMO_TASKS_LISTS['elm'] ) );
	}
	if ( str_ends_with( $path, '/members' ) ) {
		return demo_services_send(
			200,
			array_map(
				static fn( $id, $name ) => array(
					'id'       => $id,
					'fullName' => $name,
				),
				array_keys( DEMO_TASKS_PEOPLE ),
				DEMO_TASKS_PEOPLE
			)
		);
	}
	$fields = array();
	foreach ( array(
		'name'     => 'title',
		'desc'     => 'text',
		'memberId' => 'person',
		'due'      => 'due',
		'columnId' => 'state',
		'boardId'  => 'list',
	) as $theirs => $ours ) {
		if ( array_key_exists( $theirs, $body ) ) {
			$fields[ $ours ] = $body[ $theirs ];
		}
	}
	if ( 'cards' === $path && 'POST' === $method ) {
		if ( ! isset( DEMO_TASKS_LISTS['elm'][ $fields['list'] ?? '' ] ) ) {
			return demo_services_send( 400, array( 'message' => 'invalid board' ) );
		}
		$id = demo_tasks_add( 'elm', $fields );
		return demo_services_send( 200, $card( $id, demo_tasks_get( 'elm' )[ $id ] ) );
	}
	if ( 'cards' === $path ) {
		$ids   = isset( $query['ids'] ) ? explode( ',', $query['ids'] ) : null;
		$found = array_filter(
			$tasks,
			static fn( $task, $id ) => ( ! $ids || in_array( (string) $id, $ids, true ) )
				&& ( empty( $query['board'] ) || $query['board'] === $task['list'] )
				&& ( empty( $query['text'] ) || false !== mb_stripos( $task['title'], $query['text'] ) )
				&& ( empty( $query['since'] ) || $task['updated'] >= $query['since'] ),
			ARRAY_FILTER_USE_BOTH
		);
		return demo_services_send( 200, array_map( $card, array_keys( $found ), $found ) );
	}
	preg_match( '#^cards/([^/]+)(/comments)?$#', $path, $match );
	$id = $match[1] ?? '';
	if ( ! isset( $tasks[ $id ] ) ) {
		return demo_services_send( 404, array() );
	}
	if ( ! empty( $match[2] ) ) {
		$tasks[ $id ]['comments'][] = array(
			'author' => 'Website of the harbour',
			'text'   => $body['text'],
			'date'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
		);
		demo_tasks_save( $id, $tasks[ $id ] );
		return demo_services_send( 200, array( 'id' => count( $tasks[ $id ]['comments'] ) ) );
	}
	return demo_services_send( 200, $card( $id, 'PUT' === $method ? demo_tasks_save( $id, $fields + $tasks[ $id ] ) : $tasks[ $id ] ) );
}

function demo_tasks_answer_fern( $operation, $variables, $account ) {
	$states = static fn() => array_map(
		static fn( $state ) => array(
			'id'   => $state[0],
			'name' => $state[1],
			'type' => $state[2],
		),
		DEMO_TASKS_STATES['fern']
	);
	$issue  = static function ( $id, $task ) use ( $states ) {
		return array(
			'id'          => $id,
			'identifier'  => strtoupper( substr( $task['list'], 2 ) ) . '-' . substr( $id, 1 ),
			'title'       => $task['title'],
			'description' => $task['text'],
			'url'         => home_url( "/?demo-tasks=$id" ),
			'state'       => array_column( $states(), null, 'id' )[ $task['state'] ],
			'assignee'    => $task['person'] ? array(
				'id'   => $task['person'],
				'name' => DEMO_TASKS_PEOPLE[ $task['person'] ],
			) : null,
			'dueDate'     => $task['due'],
			'updatedAt'   => $task['updated'],
			'comments'    => $task['comments'],
			'team'        => array(
				'id'     => $task['list'],
				'name'   => DEMO_TASKS_LISTS['fern'][ $task['list'] ],
				'states' => $states(),
			),
		);
	};
	$send   = static fn( $data ) => demo_services_send( 200, array( 'data' => $data ) );
	$fail   = static fn( $type ) => demo_services_send( 200, array( 'errors' => array( compact( 'type' ) ) ) );
	$tasks  = demo_tasks_get( 'fern' );
	$fields = array();
	foreach ( array(
		'title'       => 'title',
		'description' => 'text',
		'assigneeId'  => 'person',
		'dueDate'     => 'due',
		'stateId'     => 'state',
		'teamId'      => 'list',
	) as $theirs => $ours ) {
		if ( array_key_exists( $theirs, $variables ) ) {
			$fields[ $ours ] = $variables[ $theirs ];
		}
	}
	$id = $variables['id'] ?? '';
	if ( in_array( $operation, array( 'issue', 'issueUpdate', 'commentCreate' ), true ) && ! isset( $tasks[ $id ] ) ) {
		return $fail( 'not_found' );
	}
	switch ( $operation ) {
		case 'viewer':
			return $send( array( 'name' => $account ) );
		case 'teams':
		case 'members':
			$names = 'teams' === $operation ? DEMO_TASKS_LISTS['fern'] : DEMO_TASKS_PEOPLE;
			return $send( array_map( static fn( $id, $name ) => compact( 'id', 'name' ), array_keys( $names ), $names ) );
		case 'issue':
			return $send( $issue( $id, $tasks[ $id ] ) );
		case 'issueCreate':
			if ( ! isset( DEMO_TASKS_LISTS['fern'][ $fields['list'] ?? '' ] ) ) {
				return $fail( 'invalid_input' );
			}
			$id = demo_tasks_add( 'fern', $fields );
			return $send( $issue( $id, demo_tasks_get( 'fern' )[ $id ] ) );
		case 'issueUpdate':
			return $send( $issue( $id, demo_tasks_save( $id, $fields + $tasks[ $id ] ) ) );
		case 'commentCreate':
			$tasks[ $id ]['comments'][] = array(
				'id'        => 'k' . count( $tasks[ $id ]['comments'] ),
				'user'      => array( 'name' => $account ),
				'body'      => $variables['body'],
				'createdAt' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			);
			demo_tasks_save( $id, $tasks[ $id ] );
			return $send( end( $tasks[ $id ]['comments'] ) );
	}
	$types = array_column( $states(), 'type', 'id' );
	$found = array_filter(
		$tasks,
		static fn( $task, $id ) => ( empty( $variables['ids'] ) || in_array( (string) $id, $variables['ids'], true ) )
			&& ( empty( $variables['teamId'] ) || $variables['teamId'] === $task['list'] )
			&& ( empty( $variables['text'] ) || false !== mb_stripos( $task['title'], $variables['text'] ) )
			&& ( empty( $variables['types'] ) || in_array( $types[ $task['state'] ], $variables['types'], true ) ),
		ARRAY_FILTER_USE_BOTH
	);
	return $send(
		array(
			'nodes'     => array_map( $issue, array_keys( $found ), $found ),
			'endCursor' => null,
		)
	);
}

/** How the people of the service see their tasks. */
add_action(
	'init',
	function () {
		$current = sanitize_key( $_GET['demo-tasks'] ?? '' );
		if ( '' === $current || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		if ( isset( $_POST['id'], $_POST['state'] ) && check_admin_referer( 'demo-tasks' ) ) {
			$id = sanitize_key( $_POST['id'] );
			demo_tasks_save( $id, array( 'state' => sanitize_key( $_POST['state'] ) ) + get_option( 'demo_tasks' )[ $id ] );
		}
		$html = '';
		foreach ( array(
			'elm'  => 'Elm Boards',
			'fern' => 'Fern Issues',
		) as $service => $name ) {
			$html .= "<h1>$name</h1><ul>";
			foreach ( demo_tasks_get( $service ) as $id => $task ) {
				$html .= '<li' . ( $current === $id ? ' style="background:#fff8c5"' : '' ) . '><form method="post"><strong>' . esc_html( $task['title'] ) . '</strong> · ' . esc_html( DEMO_TASKS_LISTS[ $service ][ $task['list'] ] ) . ( $task['person'] ? ' · ' . esc_html( DEMO_TASKS_PEOPLE[ $task['person'] ] ) : '' ) . '<br><small style="white-space:pre-line">' . esc_html( $task['text'] ) . '</small><br><input type="hidden" name="id" value="' . esc_attr( $id ) . '">' . wp_nonce_field( 'demo-tasks', '_wpnonce', true, false );
				foreach ( DEMO_TASKS_STATES[ $service ] as $state ) {
					$html .= '<button class="button" name="state" value="' . esc_attr( $state[0] ) . '"' . ( $state[0] === $task['state'] ? ' disabled' : '' ) . '>' . esc_html( $state[1] ) . '</button> ';
				}
				foreach ( $task['comments'] as $comment ) {
					$html .= '<br><small>' . esc_html( ( $comment['author'] ?? $comment['user']['name'] ) . ': ' . ( $comment['text'] ?? $comment['body'] ) ) . '</small>';
				}
				$html .= '</form></li>';
			}
			$html .= '</ul>';
		}
		wp_die( $html, 'The services', array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	},
	20
);
