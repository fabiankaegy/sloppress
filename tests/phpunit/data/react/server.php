<?php
/**
 * Answers the requests of `Tests_React_Fetch`, in PHP's own web server.
 */

$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( '/redirect' === $path ) {
	header( "Location: http://{$_SERVER['HTTP_HOST']}{$_GET['to']}", true, (int) ( $_GET['status'] ?? 302 ) );
	exit;
}
if ( '/slow' === $path ) {
	usleep( 300000 );
}
header( 'Content-Type: application/json' );
header( 'Set-Cookie: a=1' );
header( 'Set-Cookie: b=2', false );
echo json_encode(
	array(
		'path'    => $path,
		'method'  => $_SERVER['REQUEST_METHOD'],
		'agent'   => $_SERVER['HTTP_USER_AGENT'] ?? null,
		'test'    => $_SERVER['HTTP_X_TEST'] ?? null,
		'content' => file_get_contents( 'php://input' ),
	)
);
