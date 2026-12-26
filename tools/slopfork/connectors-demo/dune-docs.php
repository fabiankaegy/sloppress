<?php
/**
 * Plugin Name: Dune Docs
 * Description: Documents from Dune, which people connect with one click. The service does not exist.
 *
 * An example of a connector: a service with an MCP server. Nobody registers an app, because the service lets a site introduce
 * itself. The connector names the tools that it uses, and WordPress calls no other one.
 */

add_action(
	'wp_connectors_init',
	function ( WP_Connector_Registry $registry ) {
		$registry->register(
			'dune-docs',
			array(
				'name'           => 'Dune Docs',
				'description'    => 'Documents of your team in Dune.',
				'type'           => 'service',
				'authentication' => array(
					'method'     => 'oauth',
					'server'     => 'https://mcp.dune.example/mcp',
					'scope'      => 'docs.read',
					'for_people' => true,
				),
				'tools'          => array(
					'dune-search' => array( 'uses' => array( 'query', 'limit' ) ),
					'dune-fetch'  => array( 'uses' => array( 'id' ) ),
				),
				'provides'       => array(
					'core/document-query' => 'dune_docs_query',
					'core/document-get'   => 'dune_docs_get',
				),
			)
		);
	}
);

function dune_docs_query( $input, $id ) {
	$found = wp_call_connector_tool(
		$id,
		'dune-search',
		array(
			'query' => $input['search'] ?? '',
			'limit' => $input['limit'],
		)
	);
	return is_wp_error( $found ) ? $found : array(
		'items' => array_map(
			static fn( $page ) => array(
				'id'      => $page['id'],
				'title'   => $page['title'],
				'url'     => $page['url'],
				'updated' => $page['last_edited'],
			),
			$found['results']
		),
	);
}

function dune_docs_get( $input, $id ) {
	$page = wp_call_connector_tool( $id, 'dune-fetch', array( 'id' => $input['id'] ) );
	return is_wp_error( $page ) ? $page : array(
		'id'      => $page['id'],
		'title'   => $page['title'],
		'url'     => $page['url'],
		'updated' => $page['last_edited'],
		'content' => $page['html'],
	);
}
