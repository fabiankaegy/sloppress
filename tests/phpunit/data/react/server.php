<?php
/**
 * Answers the requests of `Tests_React_Fetch`, in PHP's own web server.
 *
 * `php server.php 127.0.0.1:1234` starts it. It stops when its input closes, which also happens when the tests crash, and
 * after 10 minutes at the latest. PHP's web server does not stop its workers, so all processes are in one group.
 */

if ( 'cli' === PHP_SAPI ) {
	posix_setsid();
	$null   = array( 'file', '/dev/null', 'r+' );
	$server = proc_open( array( PHP_BINARY, '-S', $argv[1], __FILE__ ), array( $null, $null, $null ), $pipes, null, array( 'PHP_CLI_SERVER_WORKERS' => '4' ) + getenv() );
	$input  = array( STDIN );
	$none   = null;
	stream_select( $input, $none, $none, 600 );
	posix_kill( 0, 9 ); // `SIGKILL` is only there with the extension pcntl.
}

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
