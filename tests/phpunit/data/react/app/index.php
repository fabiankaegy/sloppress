<?php
return array(
	'format'  => 2,
	'name'    => 'test/app',
	'blocks'  => array(),
	'filters' => array(),
	'refresh' => true,
	'clients' => array(
		'test/app/counter' => array(
			'file'    => 'client.php',
			'assets'  => array( 'assets/counter.js', 'assets/shared.js' ),
			'scripts' => array( 'react', 'wp-i18n' ),
			'styles'  => array(),
			'texts'   => array( 1 ),
		),
		'test/app/dialog'  => array(
			'file'    => 'missing.php',
			'assets'  => array( 'assets/dialog.js' ),
			'scripts' => array( 'react', 'wp-components' ),
			'styles'  => array( 'wp-components' ),
			'texts'   => array( 0 ),
		),
	),
	'actions' => array( 'test/app' ),
	'styles'  => array(),
	'style'   => 'assets/style.css',
	'texts'   => array( array( 'default', 'Close', '', '' ), array( 'default', 'Open', '', '' ) ),
);
