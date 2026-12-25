<?php
/**
 * Plugin Name: Example: content that comes after the page
 *
 * Two things that many plugins do. A widget of the dashboard asks for its content when the page is there, and a script
 * moves a box to the end of the screen.
 */

add_action(
	'wp_dashboard_setup',
	static function () {
		wp_add_dashboard_widget(
			'acme_late',
			'Acme Late',
			static function () {
				echo '<p id="acme-late">Loading</p>';
				wp_print_inline_script_tag( 'setTimeout( () => { document.getElementById( "acme-late" ).innerHTML = "<span style=\"display:block;height:200px\">Here it is.</span>"; }, 600 );' );
			},
			null,
			null,
			'normal',
			'high'
		);
	}
);

add_action(
	'admin_footer-edit.php',
	static function () {
		echo '<div id="acme-box" style="display:none;height:200px">There is more in Acme Pro.</div>';
		wp_print_inline_script_tag( 'jQuery( () => jQuery( "#acme-box" ).appendTo( "#wpbody-content .wrap" ).show() );' );
	}
);
