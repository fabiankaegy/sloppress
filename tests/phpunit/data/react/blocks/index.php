<?php
return array(
	'name'    => 'test/blocks',
	'blocks'  => array(
		'core/details' => 'details',
		'test/outer'   => 'outer',
		'test/props'   => 'props',
		'test/client'  => 'client',
		'test/card'    => 'card',
		'test/head'    => 'head',
	),
	'refresh' => true,
	'clients' => array( 'test/blocks/client' => array( '', 'assets/client.js' ) ),
	'actions' => array(),
	'scripts' => array( 'react', 'react-dom' ),
	'style'   => null,
	'texts'   => array(),
);
