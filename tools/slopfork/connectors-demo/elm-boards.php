<?php
/**
 * Plugin Name: Elm Boards
 * Description: Tasks as cards on boards in Elm, with columns that each team names itself. The service does not exist.
 *
 * An example of a connector for tasks: a plain key, and columns in place of a status. Only one of them is "done".
 */

add_action(
	'wp_connectors_init',
	function ( WP_Connector_Registry $registry ) {
		$registry->register(
			'elm-boards',
			array(
				'name'           => 'Elm Boards',
				'description'    => 'Cards on the boards of your team.',
				'type'           => 'service',
				'api'            => array( 'https://api.elm.example/1/' ),
				'authentication' => array(
					'method'          => 'api_key',
					'label'           => 'Token',
					'help'            => 'In Elm, create a token that can read and write cards.',
					'credentials_url' => 'https://elm.example/tokens',
					'header'          => 'X-Elm-Token: %s',
				),
				'test'           => 'elm_boards_test',
				'provides'       => array(
					'core/task-query'        => 'elm_boards_query',
					'core/task-get'          => 'elm_boards_get',
					'core/task-list-query'   => 'elm_boards_query_lists',
					'core/task-person-query' => 'elm_boards_query_people',
					'core/task-create'       => 'elm_boards_create',
					'core/task-update'       => 'elm_boards_update',
					'core/task-comment'      => 'elm_boards_comment',
				),
			)
		);
	}
);

function elm_boards_test( $id ) {
	$me = wp_connector_request( $id, 'members/me' );
	return is_wp_error( $me ) ? $me : $me['fullName'];
}

function elm_boards_query( $input, $id ) {
	$cards = wp_connector_request(
		$id,
		'cards',
		array(
			'query' => array_filter(
				array(
					'ids'   => implode( ',', $input['ids'] ?? array() ),
					'text'  => $input['search'] ?? '',
					'board' => $input['list'] ?? '',
					'since' => $input['changed_since'] ?? '',
				)
			),
		)
	);
	if ( is_wp_error( $cards ) ) {
		return $cards;
	}
	$tasks = array_map( 'elm_boards_get_task', $cards );
	// The service does not know what a column means.
	$tasks = isset( $input['status'] ) ? array_filter( $tasks, static fn( $task ) => $task['status'] === $input['status'] ) : $tasks;
	// It has no pages either.
	$start = (int) ( $input['cursor'] ?? 0 );
	$end   = $start + $input['limit'];
	return array(
		'items' => array_slice( array_values( $tasks ), $start, $input['limit'] ),
		'next'  => count( $tasks ) > $end ? (string) $end : null,
	);
}

function elm_boards_get( $input, $id ) {
	$card = wp_connector_request( $id, 'cards/' . rawurlencode( $input['id'] ) );
	return is_wp_error( $card ) ? $card : elm_boards_get_task( $card ) + array(
		'text'     => $card['desc'],
		'comments' => array_map(
			static fn( $comment, $index ) => array(
				'id'      => (string) $index,
				'author'  => $comment['author'],
				'text'    => $comment['text'],
				'created' => $comment['date'],
			),
			$card['comments'],
			array_keys( $card['comments'] )
		),
	);
}

function elm_boards_query_lists( $input, $id ) {
	$boards = wp_connector_request( $id, 'boards' );
	return is_wp_error( $boards ) ? $boards : array( 'items' => array_map( static fn( $board ) => array_intersect_key( $board, array_flip( array( 'id', 'name' ) ) ), $boards ) );
}

function elm_boards_query_people( $input, $id ) {
	$members = wp_connector_request( $id, 'boards/' . rawurlencode( $input['list'] ) . '/members' );
	return is_wp_error( $members ) ? $members : array(
		'items' => array_map(
			static fn( $member ) => array(
				'id'   => $member['id'],
				'name' => $member['fullName'],
			),
			$members
		),
	);
}

function elm_boards_create( $input, $id ) {
	return elm_boards_save( $id, 'POST', 'cards', $input + array( 'text' => '' ) );
}

function elm_boards_update( $input, $id ) {
	if ( isset( $input['status'] ) ) {
		$card = wp_connector_request( $id, 'cards/' . rawurlencode( $input['id'] ) );
		if ( is_wp_error( $card ) ) {
			return $card;
		}
		// The first column is for new cards, and one is marked as done. What is between them is up to the team.
		$columns = $card['board']['columns'];
		$done    = array_values( array_filter( $columns, static fn( $column ) => $column['isDone'] ) );

		$input['column'] = array(
			'open'  => $columns[0],
			'doing' => $columns[1],
		)[ $input['status'] ] ?? $done[0];
	}
	return elm_boards_save( $id, 'PUT', 'cards/' . rawurlencode( $input['id'] ), $input );
}

function elm_boards_save( $id, $method, $path, $input ) {
	$body = array();
	foreach ( array(
		'title'  => 'name',
		'text'   => 'desc',
		'person' => 'memberId',
		'due'    => 'due',
		'list'   => 'boardId',
	) as $ours => $theirs ) {
		if ( array_key_exists( $ours, $input ) ) {
			$body[ $theirs ] = $input[ $ours ];
		}
	}
	if ( isset( $input['column'] ) ) {
		$body['columnId'] = $input['column']['id'];
	}
	$card = wp_connector_request( $id, $path, compact( 'method', 'body' ) );
	return is_wp_error( $card ) ? $card : elm_boards_get_task( $card );
}

function elm_boards_comment( $input, $id ) {
	$comment = wp_connector_request(
		$id,
		'cards/' . rawurlencode( $input['id'] ) . '/comments',
		array(
			'method' => 'POST',
			'body'   => array( 'text' => $input['text'] ),
		)
	);
	return is_wp_error( $comment ) ? $comment : array( 'id' => (string) $comment['id'] );
}

function elm_boards_get_task( $card ) {
	$columns = $card['board']['columns'];
	$index   = array_search( $card['columnId'], array_column( $columns, 'id' ), true );
	$status  = 0 === $index ? 'open' : 'doing';
	return array(
		'id'           => $card['id'],
		'title'        => $card['name'],
		'url'          => $card['url'],
		'status'       => $columns[ $index ]['isDone'] ? 'done' : $status,
		'status_label' => $columns[ $index ]['name'],
		'person'       => $card['member'] ? array(
			'id'   => $card['member']['id'],
			'name' => $card['member']['fullName'],
		) : null,
		'due'          => $card['due'],
		'list'         => array(
			'id'   => $card['board']['id'],
			'name' => $card['board']['name'],
		),
		'updated'      => $card['dateLastActivity'],
	);
}
