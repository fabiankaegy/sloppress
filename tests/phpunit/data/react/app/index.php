<?php
return array(
	'name'    => 'test/app',
	'blocks'  => array(),
	'refresh' => true,
	'clients' => array( 'test/app/counter' => array( 'c0_', 'assets/counter.js' ) ),
	'actions' => array( 'test/app' ),
	'scripts' => array( 'react', 'react-dom', 'wp-i18n' ),
	'style'   => 'assets/style.css',
	'texts'   => array(
		'internationalized-plugin' => array( array( 'This is a dummy plugin', '', '' ), array( 'Missing', '', '' ) ),
	),
);
