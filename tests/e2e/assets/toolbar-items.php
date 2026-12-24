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
		// A long name with a long list.
		$toolbar->add_node(
			array(
				'id'    => 'e2e-long',
				'title' => 'A name that nobody has ever read to the end, because it is far too long for a toolbar',
				'href'  => admin_url( 'tools.php?item=long' ),
			)
		);
		foreach ( range( 1, 40 ) as $number ) {
			$toolbar->add_node(
				array(
					'parent' => 'e2e-long',
					'id'     => "e2e-entry-$number",
					'title'  => "Entry $number" . ( 3 === $number ? str_repeat( ' with many words', 9 ) : '' ),
					'href'   => admin_url( "tools.php?entry=$number" ),
				)
			);
		}
		// Not a link.
		$toolbar->add_node(
			array(
				'id'    => 'e2e-field',
				'title' => '<label>Find <input type="search"></label>',
			)
		);
		// Two with the same name, and each has its picture in another way.
		$toolbar->add_node(
			array(
				'id'    => 'e2e-twin-1',
				'title' => '<span class="ab-icon dashicons-before dashicons-chart-bar"></span>Reports',
				'href'  => admin_url( 'tools.php?item=twin-1' ),
			)
		);
		$toolbar->add_node(
			array(
				'id'    => 'e2e-twin-2',
				'title' => '<span class="e2e-logo" style="background-image:url(' . esc_url( includes_url( 'images/w-logo-blue.png' ) ) . ')"></span><span class="screen-reader-text">Reports</span>',
				'href'  => admin_url( 'tools.php?item=twin-2' ),
			)
		);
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
