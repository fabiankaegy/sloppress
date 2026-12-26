<?php
/**
 * Plugin Name: Fern Issues
 * Description: Tasks as issues of teams in Fern, with a fixed workflow. The service does not exist.
 *
 * An example of a connector for tasks: a login, also for each person, an API with one address for everything, and a workflow whose
 * states belong to a team.
 */

add_action(
	'wp_connectors_init',
	function ( WP_Connector_Registry $registry ) {
		$registry->register(
			'fern-issues',
			array(
				'name'           => 'Fern Issues',
				'description'    => 'Issues of your teams.',
				'type'           => 'service',
				'api'            => array( 'https://api.fern.example/' ),
				'authentication' => array(
					'method'            => 'oauth',
					'help'              => 'In Fern, register an app for this site.',
					'credentials_url'   => 'https://fern.example/apps',
					'authorize_url'     => rtrim( 'http://localhost:' . wp_parse_url( home_url(), PHP_URL_PORT ), ':' ) . '/?demo-cedar=login',
					'token_url'         => 'https://login.cedar.example/token',
					'scope'             => 'issues.read',
					'scope_for_writing' => 'issues.read issues.write',
					'for_people'        => true,
				),
				'test'           => 'fern_issues_test',
				'provides'       => array(
					'core/task-query'        => 'fern_issues_query',
					'core/task-get'          => 'fern_issues_get',
					'core/task-list-query'   => 'fern_issues_query_teams',
					'core/task-person-query' => 'fern_issues_query_people',
					'core/task-create'       => 'fern_issues_create',
					'core/task-update'       => 'fern_issues_update',
					'core/task-comment'      => 'fern_issues_comment',
				),
			)
		);
	}
);

/** Everything goes to one address, and an error also comes with the status 200. */
function fern_issues_ask( $id, $operation, $variables = array() ) {
	$answer = wp_connector_request(
		$id,
		'graphql',
		array(
			'method'     => 'POST',
			'is_reading' => ! preg_match( '/(Create|Update)$/', $operation ),
			'body'       => compact( 'operation', 'variables' ),
		)
	);
	if ( ! is_wp_error( $answer ) && isset( $answer['errors'] ) ) {
		return new WP_Error( 'not_found' === $answer['errors'][0]['type'] ? 'connector_not_found' : 'connector_invalid', 'Fern did not accept this.', array( 'status' => 400 ) );
	}
	return is_wp_error( $answer ) ? $answer : $answer['data'];
}

function fern_issues_test( $id ) {
	$viewer = fern_issues_ask( $id, 'viewer' );
	return is_wp_error( $viewer ) ? $viewer : $viewer['name'];
}

function fern_issues_query( $input, $id ) {
	$types = array(
		'open'     => array( 'backlog', 'unstarted' ),
		'doing'    => array( 'started' ),
		'done'     => array( 'completed' ),
		'canceled' => array( 'canceled' ),
	);
	$found = fern_issues_ask(
		$id,
		'issues',
		array_filter(
			array(
				'ids'    => $input['ids'] ?? null,
				'text'   => $input['search'] ?? null,
				'teamId' => $input['list'] ?? null,
				'since'  => $input['changed_since'] ?? null,
				'types'  => isset( $input['status'] ) ? $types[ $input['status'] ] : null,
				'first'  => $input['limit'],
				'after'  => $input['cursor'] ?? null,
			)
		)
	);
	return is_wp_error( $found ) ? $found : array(
		'items' => array_map( 'fern_issues_get_task', $found['nodes'] ),
		'next'  => $found['endCursor'],
	);
}

function fern_issues_get( $input, $id ) {
	$issue = fern_issues_ask( $id, 'issue', array( 'id' => $input['id'] ) );
	return is_wp_error( $issue ) ? $issue : fern_issues_get_task( $issue ) + array(
		'text'     => $issue['description'],
		'comments' => array_map(
			static fn( $comment ) => array(
				'id'      => $comment['id'],
				'author'  => $comment['user']['name'],
				'text'    => $comment['body'],
				'created' => $comment['createdAt'],
			),
			$issue['comments']
		),
	);
}

function fern_issues_query_teams( $input, $id ) {
	$teams = fern_issues_ask( $id, 'teams' );
	return is_wp_error( $teams ) ? $teams : array( 'items' => $teams );
}

function fern_issues_query_people( $input, $id ) {
	$people = fern_issues_ask( $id, 'members', array( 'teamId' => $input['list'] ) );
	return is_wp_error( $people ) ? $people : array( 'items' => $people );
}

function fern_issues_create( $input, $id ) {
	$issue = fern_issues_ask( $id, 'issueCreate', array( 'teamId' => $input['list'] ) + fern_issues_get_fields( $input ) );
	return is_wp_error( $issue ) ? $issue : fern_issues_get_task( $issue );
}

function fern_issues_update( $input, $id ) {
	$fields = fern_issues_get_fields( $input );
	if ( isset( $input['status'] ) ) {
		// Each team has its own states, with IDs of their own.
		$issue = fern_issues_ask( $id, 'issue', array( 'id' => $input['id'] ) );
		if ( is_wp_error( $issue ) ) {
			return $issue;
		}
		$types = array(
			'open'     => 'unstarted',
			'doing'    => 'started',
			'done'     => 'completed',
			'canceled' => 'canceled',
		);
		$state = current( array_filter( $issue['team']['states'], static fn( $state ) => $state['type'] === $types[ $input['status'] ] ) );

		$fields['stateId'] = $state['id'];
	}
	$issue = fern_issues_ask( $id, 'issueUpdate', array( 'id' => $input['id'] ) + $fields );
	return is_wp_error( $issue ) ? $issue : fern_issues_get_task( $issue );
}

function fern_issues_comment( $input, $id ) {
	$comment = fern_issues_ask(
		$id,
		'commentCreate',
		array(
			'id'   => $input['id'],
			'body' => $input['text'],
		)
	);
	return is_wp_error( $comment ) ? $comment : array( 'id' => $comment['id'] );
}

function fern_issues_get_fields( $input ) {
	$fields = array();
	foreach ( array(
		'title'  => 'title',
		'text'   => 'description',
		'person' => 'assigneeId',
		'due'    => 'dueDate',
	) as $ours => $theirs ) {
		if ( array_key_exists( $ours, $input ) ) {
			$fields[ $theirs ] = $input[ $ours ];
		}
	}
	return $fields;
}

function fern_issues_get_task( $issue ) {
	return array(
		'id'           => $issue['id'],
		'number'       => $issue['identifier'],
		'title'        => $issue['title'],
		'url'          => $issue['url'],
		'status'       => array(
			'started'   => 'doing',
			'completed' => 'done',
			'canceled'  => 'canceled',
		)[ $issue['state']['type'] ] ?? 'open',
		'status_label' => $issue['state']['name'],
		'person'       => $issue['assignee'],
		'due'          => $issue['dueDate'],
		'list'         => array(
			'id'   => $issue['team']['id'],
			'name' => $issue['team']['name'],
		),
		'updated'      => $issue['updatedAt'],
	);
}
