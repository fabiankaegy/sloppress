<?php
/**
 * Plugin Name: Cedar Notes
 * Description: Documents from Cedar, where people log in and see their own notes. The service does not exist.
 *
 * An example of a connector: a service with a login. The site has a connection, and each person can have one, too.
 */

add_action(
	'wp_connectors_init',
	function ( WP_Connector_Registry $registry ) {
		$registry->register(
			'cedar-notes',
			array(
				'name'           => 'Cedar Notes',
				'description'    => 'Notes of the team, and your own.',
				'type'           => 'service',
				'api'            => array( 'https://api.cedar.example/v2/' ),
				'authentication' => array(
					'method'          => 'oauth',
					'help'            => 'In Cedar, register an app for this site. It only needs the right to read notes.',
					'credentials_url' => 'https://cedar.example/apps',
					// On this computer, so that a browser can open it. A real service has https here.
					'authorize_url'   => rtrim( 'http://localhost:' . wp_parse_url( home_url(), PHP_URL_PORT ), ':' ) . '/?demo-cedar=login',
					'token_url'       => 'https://login.cedar.example/token',
					'revoke_url'      => 'https://login.cedar.example/revoke',
					'scope'           => 'notes.read',
					'for_people'      => true,
				),
				'test'           => 'cedar_notes_test',
				'provides'       => array(
					'core/document-query' => 'cedar_notes_query',
					'core/document-get'   => 'cedar_notes_get',
				),
			)
		);
	}
);

function cedar_notes_test( $id ) {
	$me = wp_connector_request( $id, 'me' );
	return is_wp_error( $me ) ? $me : $me['name'];
}

function cedar_notes_query( $input, $id ) {
	$found = wp_connector_request(
		$id,
		'notes',
		array(
			'query' => array_filter(
				array(
					'text'  => $input['search'] ?? '',
					'since' => $input['changed_since'] ?? '',
					'limit' => $input['limit'],
					'after' => $input['cursor'] ?? '',
				)
			),
		)
	);
	return is_wp_error( $found ) ? $found : array(
		'items' => array_map(
			static fn( $note ) => array(
				'id'      => $note['id'],
				'title'   => $note['title'],
				'url'     => $note['link'],
				'updated' => $note['edited'],
			),
			$found['notes']
		),
		'next'  => $found['after'],
	);
}

function cedar_notes_get( $input, $id ) {
	$note = wp_connector_request( $id, 'notes/' . rawurlencode( $input['id'] ) );
	return is_wp_error( $note ) ? $note : array(
		'id'      => $note['id'],
		'title'   => $note['title'],
		'url'     => $note['link'],
		'updated' => $note['edited'],
		'version' => (string) $note['revision'],
		// The service already has HTML, and WordPress cleans it.
		'content' => $note['html'],
	);
}
