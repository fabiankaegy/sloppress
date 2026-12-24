<?php
return array(
	'format'  => 2,
	'name'    => 'test/blocks',
	'blocks'  => array(
		'core/details' => 'details',
		'test/outer'   => 'outer',
		'test/props'   => 'props',
		'test/client'  => 'client',
		'test/card'    => 'card',
		'test/head'    => 'head',
		'test/broken'  => 'broken',
		'test/window'  => 'window',
	),
	'filters' => array(),
	'refresh' => true,
	'clients' => array(
		'test/blocks/client' => array(
			'file'    => 'client.php',
			'assets'  => array( 'assets/client.js' ),
			'scripts' => array( 'react' ),
			'styles'  => array(),
			'texts'   => array(),
		),
	),
	'actions' => array(),
	'styles'  => array(),
	'style'   => null,
	'texts'   => array(),
);
