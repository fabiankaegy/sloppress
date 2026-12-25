<?php
/**
 * An example for the end-to-end tests: two areas for widgets, and a widget with a script. The
 * places of the widgets are in an option of their own, because all tests share the site.
 */

add_filter( 'use_widgets_block_editor', '__return_false' );
add_action( 'after_setup_theme', fn() => add_theme_support( 'widgets' ), 99 );
add_filter( 'pre_option_sidebars_widgets', fn() => get_option( 'e2e_tea_places', array() ) );
// Otherwise, WordPress would put the ones of the site into the inactive ones.
add_filter( 'pre_option_widget_block', fn() => array( '_multiwidget' => 1 ) );
add_filter(
	'pre_update_option_sidebars_widgets',
	function ( $places, $old ) {
		update_option( 'e2e_tea_places', $places );
		return $old;
	},
	10,
	2
);

add_action(
	'widgets_init',
	function () {
		if ( isset( $_GET['e2e-reset'] ) ) {
			update_option(
				'e2e_tea_places',
				array(
					'e2e-top'             => array( 'e2e_tea-2', 'e2e_tea-3' ),
					'e2e-bottom'          => array(),
					'wp_inactive_widgets' => array( 'e2e_tea-4' ),
					'array_version'       => 3,
				)
			);
			update_option(
				'widget_e2e_tea',
				array(
					2              => array( 'title' => 'Sencha' ),
					3              => array( 'title' => 'Oolong' ),
					4              => array( 'title' => 'Assam' ),
					'_multiwidget' => 1,
				)
			);
		}
		foreach ( array_keys( $GLOBALS['wp_registered_sidebars'] ) as $id ) {
			unregister_sidebar( $id );
		}
		register_sidebar(
			array(
				'id'          => 'e2e-top',
				'name'        => 'Top',
				'description' => 'Above the menu.',
			)
		);
		register_sidebar(
			array(
				'id'   => 'e2e-bottom',
				'name' => 'Bottom',
			)
		);
		// A class with a name would be there for all tests at once.
		$widget = new class() extends WP_Widget {
			public function __construct() {
				parent::__construct( 'e2e_tea', 'Tea of the day', array( 'description' => 'Shows a tea.' ) );
			}

			public function widget( $args, $instance ) {}

			public function update( $new_instance, $old_instance ) {
				return array( 'title' => ucfirst( $new_instance['title'] ) );
			}

			public function form( $instance ) {
				printf(
					'<p><label for="%1$s">Title</label> <input class="widefat" id="%1$s" name="%2$s" value="%3$s"></p>',
					esc_attr( $this->get_field_id( 'title' ) ),
					esc_attr( $this->get_field_name( 'title' ) ),
					esc_attr( $instance['title'] ?? '' )
				);
			}
		};
		register_widget( $widget );
	},
	99
);

add_action(
	'admin_print_footer_scripts-widgets.php',
	function () {
		?>
		<script>
			window.e2eWidgets = [];
			jQuery( document ).on( 'widget-added widget-updated', ( event, widget ) => {
				window.e2eWidgets.push( event.type + ' ' + widget.find( '.widget-id' ).val() );
			} );
		</script>
		<?php
	},
	99
);
add_action(
	'widgets_admin_page',
	function () {
		echo '<p>From a plugin</p>';
	}
);
