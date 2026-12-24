<?php
/**
 * Adds pages in the places where plugins add them, and a script that listens to a link in the menu.
 *
 * @package WordPress
 */

add_action(
	'init',
	static function () {
		register_post_type(
			'nav_book',
			array(
				'label'        => 'Books',
				'public'       => true,
				'show_in_rest' => true,
			)
		);
		register_post_type(
			'nav_log',
			array(
				'label'   => 'Logs',
				'public'  => false,
				'show_ui' => true,
			)
		);
	}
);

add_action(
	'admin_menu',
	static function () {
		$show = static function () {
			echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1></div>';
		};
		// Between the dashboard and the posts, as some plugins do.
		add_menu_page( 'Shop', 'Shop', 'read', 'nav-shop', $show, 'dashicons-cart', 3 );
		add_submenu_page( 'nav-shop', 'Shop', 'Overview', 'read', 'nav-shop', $show );
		add_submenu_page( 'nav-shop', 'Orders', 'Orders <span class="awaiting-mod count-2">2</span>', 'read', 'nav-orders', $show );
		add_submenu_page( 'nav-shop', 'Extensions', 'Extensions <span class="awaiting-mod count-0">0</span>', 'read', 'nav-extensions', $show );
		foreach ( range( 1, 14 ) as $number ) {
			add_options_page( "Integration number $number", "Integration number $number", 'manage_options', "nav-integration-$number", $show );
		}
	}
);

add_action(
	'admin_footer',
	static function () {
		wp_print_inline_script_tag( 'document.querySelector( "#adminmenu .wp-submenu a[href$=nav-orders]" )?.addEventListener( "click", ( event ) => { event.preventDefault(); document.title = "Heard the click"; } );' );
	}
);
