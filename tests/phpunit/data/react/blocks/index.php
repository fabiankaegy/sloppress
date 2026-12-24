<?php
return array(
	'name'    => 'test/blocks',
	'blocks'  => array(
		'core/details' => 'details',
		'test/outer'   => 'outer',
		'test/props'   => 'props',
		'test/client'  => 'client',
		'test/text'    => 'text',
		'test/card'    => 'card',
		'test/head'    => 'head',
		'test/query'   => 'query',
		'test/pages'   => 'pages',
		'test/broken'  => 'broken',
	),
	'refresh' => true,
	'clients' => array( 'test/blocks/client' => array( '', 'assets/client.js' ) ),
	'actions' => array(),
	'scripts' => array( 'react', 'react-dom' ),
	'style'   => null,
	'texts'   => array(),
	'editor'  => array(
		'script'  => 'assets/editor.js',
		'scripts' => array( 'react', 'wp-block-editor' ),
		'blocks'  => array( 'test/text' ),
		'parts'   => array( 'test/blocks/list#List' => 'list' ),
		'texts'   => array(),
	),
);
