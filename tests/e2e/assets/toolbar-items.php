<?php
/**
 * Adds items to the toolbar, drawn like those of popular plugins.
 *
 * @package WordPress
 */

add_action(
	'admin_bar_menu',
	static function ( $toolbar ) {
		foreach ( range( 1, 10 ) as $number ) {
			$toolbar->add_node(
				array(
					'id'    => "e2e-item-$number",
					'title' => "Item of plugin $number",
					'href'  => admin_url( "tools.php?item=$number" ),
				)
			);
		}
		// Only an icon, with a count and a menu.
		$toolbar->add_node(
			array(
				'id'    => 'e2e-icon',
				'title' => '<span class="ab-icon" style="background:red" title="Cache"></span><span class="count">3</span>',
				'href'  => admin_url( 'tools.php?item=icon' ),
			)
		);
		$toolbar->add_node(
			array(
				'parent' => 'e2e-icon',
				'id'     => 'e2e-child',
				'title'  => 'Clear the cache',
				'href'   => admin_url( 'tools.php?item=child' ),
			)
		);
	},
	100
);
