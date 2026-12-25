<?php
/**
 * Prints notices like plugins do: with a form, with a script, and one that nobody can close for good.
 *
 * @package WordPress
 */

// Other tests leave comments and drafts that wait for someone.
add_action(
	'wp_loaded',
	static function () {
		$GLOBALS['wp_notification_kinds'] = array();
	}
);

add_action(
	'admin_post_test_import',
	static function () {
		check_admin_referer( 'test-import' );
		set_transient( 'test_imported', sanitize_text_field( $_POST['what'] ), 60 );
		// Not one of the arguments that WordPress knows.
		wp_safe_redirect( admin_url( 'tools.php?test=done' ) );
		exit;
	}
);

add_action(
	'admin_notices',
	static function () {
		$what = get_transient( 'test_imported' );
		if ( $what ) {
			delete_transient( 'test_imported' );
			printf( '<div class="notice notice-success" id="test-answer"><p>Imported %s.</p></div>', esc_html( $what ) );
		}
	}
);

add_action(
	'admin_notices',
	static function () {
		?>
		<div class="notice notice-error is-dismissible" id="test-error"><p>The license is not valid.</p></div>
		<div class="notice notice-info" id="test-form">
			<h3>Import your orders</h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="test_import" />
				<?php wp_nonce_field( 'test-import' ); ?>
				<input name="what" value="42 orders" aria-label="What to import" />
				<button class="button">Import</button>
			</form>
			<p>https://example.com/<?php echo str_repeat( 'a-very-long-address-', 10 ); ?></p>
		</div>
		<div class="notice notice-error" id="test-lost" style="display: none"><p>Connection lost.</p></div>
		<?php
		if ( 'users' === get_current_screen()->id ) {
			echo '<div class="notice notice-warning"><p>Only about people.</p></div>';
		}
	}
);

add_action(
	'admin_notices',
	static function () {
		?>
		<div style="background: orange; padding: 40px"><p>Buy more. <a href="edit-comments.php">Look at comments</a></p><p id="test-script"></p></div>
		<script>document.getElementById( 'test-script' ).textContent = 'The script works.';</script>
		<?php
	}
);

// A screen with a heading that `common.js` does not find.
add_action(
	'admin_menu',
	static function () {
		add_management_page(
			'Test shop',
			'Test shop',
			'manage_options',
			'test-shop',
			static function () {
				echo '<div class="test-shop"><h2>Test shop</h2><p>Prices</p><div class="updated"><p>The prices are saved.</p></div></div>';
			}
		);
	}
);

// An item of the toolbar that needs space.
add_action(
	'admin_bar_menu',
	static function ( $bar ) {
		$bar->add_node(
			array(
				'id'    => 'test-shop',
				'title' => 'A long name for a shop',
				'href'  => '#',
			)
		);
	},
	99
);
