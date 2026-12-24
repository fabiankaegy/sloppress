<?php
/** Renders the cases of a form with PHP. */

use WordPress\React\Api\ReactDomServer;
use WordPress\React\JS\{Obj, Rt};
use WordPress\React\Modules;

require __DIR__ . '/host.php';

/** `@wordpress/date` reads its settings from a script. */
function wp_scripts(): object {
	return new class() {
		public function get_data(): array {
			return array( 'wp.date.setSettings( ' . file_get_contents( $GLOBALS['argv'][2] ) . ' );' );
		}
	};
}

$cases = Modules::load( $argv[1] )->get( 'default' );
foreach ( $cases->keys() as $name ) {
	print_case(
		array(
			'name' => $name,
			'html' => ReactDomServer::renderToString( null, Rt::call( $cases->get( $name ) ), new Obj( array() ) ),
		)
	);
}
