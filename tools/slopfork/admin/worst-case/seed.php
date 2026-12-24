<?php
/**
 * Fills a test site with the worst case that is real: long names, words that cannot break, other scripts, missing
 * values, very many and no items. The limits are those of the columns in `wp-admin/includes/schema.php`.
 *
 *     php tools/slopfork/admin/worst-case/seed.php <folder of the site> [number of tickets, 5000]
 *
 * It changes the title, the settings, the plugins and the content of the site. Use a copy.
 */

[ , $path, $tickets ] = $argv + array( '', '', 5000 );
if ( PHP_SAPI !== 'cli' || ! is_file( "$path/wp-load.php" ) ) {
	exit( "Usage: php seed.php <folder of a test site> [number of tickets]\n" );
}
$path = realpath( $path );
@mkdir( "$path/wp-content/mu-plugins" );
copy( __DIR__ . '/plugin.php', "$path/wp-content/mu-plugins/worst-case.php" );

$_SERVER['HTTP_HOST'] ??= 'localhost';
define( 'WP_ADMIN', true );
require "$path/wp-load.php";
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID' ) )[0]->ID );
add_filter( 'pre_wp_mail', '__return_true' );
wp_defer_term_counting( true );
ini_set( 'memory_limit', '1G' );

/** Cuts a text at the size of a column, which counts characters. */
function worst_case_limit( $text, $length ) {
	return mb_substr( $text, 0, $length );
}
function worst_case_check( $result, $what ) {
	if ( is_wp_error( $result ) ) {
		echo "$what: {$result->get_error_message()}\n";
		return 0;
	}
	return $result;
}

$sentence = 'Wie wir mit der Datenschutz-Folgenabschätzung für das neue Kundenbindungsprogramm umgehen, wenn die Aufsichtsbehörde Rückfragen stellt';
$titles   = array(
	'Rechtsschutzversicherungsgesellschaften',
	'',
	'Donaudampfschifffahrtselektrizitätenhauptbetriebswerkbauunterbeamtengesellschaft',
	'A',
	'<script>alert(1)</script> &amp; <b>bold</b> **stars** "quotes"',
	'👩🏽‍💻🏳️‍🌈 Release party 🎉🎉🎉',
	'東京都渋谷区における個人情報保護委員会の新しいガイドラインと事業者が準備すべき対応について',
	'كيف نتعامل مع تقييم تأثير حماية البيانات في برنامج ولاء العملاء الجديد (2026)',
	'https://example.com/workspaces/acme/projects/q3-launch/docs/9f8e7d6c5b4a?tab=comments&filter=unresolved',
	'Epäjärjestelmällistyttämättömyydellänsäkäänköhän',
	$sentence . '. ' . $sentence,
	'Đặng Thị Ngọc Hân: Những điều cần biết',
	"Line one\nLine two",
	'wp_woocommerce_order_product_customer_lookup_archive_2026_final_v12.csv',
);

// People. user_login has 60 characters, user_nicename 50, user_email 100, user_url 100, and display_name 250.
$people = array(
	array( 'jo', 'J', 'a@b.test' ),
	array( 'aleksandra.wisniewska-kowalczyk', 'Aleksandra Wiśniewska-Kowalczyk', 'bartholomew.fitzgerald+rechnungen@northwind-industries-holdings.example.com' ),
	array( worst_case_limit( 'maria.jose.de.la.cruz.y.fernandez.von.und.zu.oberhauser-wettstein', 60 ), 'María José de la Cruz y Fernández von und zu Oberhauser-Wettstein', 'maria@example.com' ),
	array( 'wang', '王秀英', 'wang@example.com' ),
	array( 'nour', 'نور الهدى عبد الرحمن', 'nour@example.com' ),
	array( 'priya', '👩🏽‍💻 Priya', 'priya@example.com' ),
	array( 'oberhauser', 'Konstantinoberhauserwettsteinvonhohenzollernsigmaringen', 'k@example.com' ),
	array( 'sean', "Seán O'Brien-Ó Súilleabháin", 'ops@sub.department.region.example.test' ),
);
$users  = array();
foreach ( $people as $i => [ $login, $name, $email ] ) {
	$id = username_exists( $login ) ?: worst_case_check(
		wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => 'password',
				'user_email'   => $email,
				'display_name' => $name,
				'nickname'     => $name,
				'first_name'   => 2 === $i ? 'María José' : $name,
				'last_name'    => 2 === $i ? 'de la Cruz y Fernández von und zu Oberhauser-Wettstein' : '',
				'user_url'     => $i % 2 ? strtok( WORST_CASE_URL, '?' ) . '/a-page-with-a-long-name' : '',
				'description'  => $i % 2 ? str_repeat( $sentence . '. ', 15 ) : '',
				'role'         => array( 'subscriber', 'editor', 'author', 'contributor' )[ $i % 4 ],
			)
		),
		$login
	);
	if ( $id ) {
		$users[] = $id;
	}
}
( new WP_User( 0, 'aleksandra.wisniewska-kowalczyk' ) )->add_role( 'author' );
foreach ( array(
	'admin_de'    => array( 'locale' => 'de_DE' ),
	'admin_ar'    => array( 'locale' => 'ar' ),
	'admin_light' => array( 'admin_color' => 'light' ),
	'admin_paper' => array( 'admin_color' => 'paper' ),
	'admin_red'   => array( 'admin_color' => 'sunrise' ),
) as $login => $args ) {
	username_exists( $login ) || worst_case_check( wp_insert_user( $args + array( 'user_login' => $login, 'user_pass' => 'password', 'user_email' => "$login@example.com", 'role' => 'administrator' ) ), $login );
}
foreach ( array( 'de_DE', 'ar' ) as $locale ) {
	require_once ABSPATH . 'wp-admin/includes/translation-install.php';
	wp_download_language_pack( $locale ) || print( "No translations for $locale\n" );
}
WP_Application_Passwords::create_new_application_password( get_current_user_id(), array( 'name' => 'Zapier-Integration für die automatische Übertragung aller Datenschutz-Folgenabschätzungen (Produktivsystem)' ) );

// Terms. The name and the slug have 200 characters.
foreach ( array( 'category', 'worst_topic' ) as $taxonomy ) {
	$parent = 0;
	for ( $level = 1; $level <= 10; $level++ ) {
		$name   = 5 === $level ? 'Veröffentlichungszuständigkeitsverordnung' : "Ebene $level";
		$term   = worst_case_check( wp_insert_term( $name, $taxonomy, array( 'parent' => $parent ) ), $name );
		$parent = $term ? $term['term_id'] : (int) term_exists( $name, $taxonomy, $parent )['term_id'];
	}
	foreach ( array( 'A', 'R&D <b>', '東京都渋谷区', 'مراجعة المحتوى', worst_case_limit( $sentence . ' ' . $sentence, 200 ), str_repeat( 'customer-feedback-from-enterprise-', 5 ) . 'onboarding' ) as $i => $name ) {
		worst_case_check( wp_insert_term( $name, $taxonomy, array( 'description' => $i % 2 ? str_repeat( $sentence . '. ', 8 ) : '' ) ), "Term $name" );
	}
}
foreach ( array( 'design', 'frontend', 'q3', 'urgent', 'needs-review', 'Barrierefreiheit', 'customer-feedback-from-enterprise-onboarding', 'A', 'b2b', 'recht', 'steuern', '東京' ) as $name ) {
	term_exists( $name, 'post_tag' ) || wp_insert_term( $name, 'post_tag' );
}
$categories = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'fields' => 'ids' ) );
$topics     = get_terms( array( 'taxonomy' => 'worst_topic', 'hide_empty' => false, 'fields' => 'ids' ) );

// Files. The name of a file has 255 bytes in most file systems, and WordPress adds "-scaled" and sizes.
$make = static function ( $width, $height, $name, $data = null ) use ( $sentence ) {
	$uploads = wp_upload_dir();
	$file    = $uploads['path'] . '/' . wp_unique_filename( $uploads['path'], $name );
	if ( null === $data ) {
		$image = imagecreatetruecolor( $width, $height );
		for ( $i = 0; $i < 12; $i++ ) {
			imagefilledrectangle( $image, intdiv( $width * $i, 12 ), intdiv( $height * $i, 12 ), $width, $height, imagecolorallocate( $image, 40 + $i * 16, 90 + $i * 8, 160 - $i * 8 ) );
		}
		str_ends_with( $name, 'png' ) ? imagepng( $image, $file ) : imagejpeg( $image, $file );
	} else {
		file_put_contents( $file, $data );
	}
	$id = wp_insert_attachment( array( 'post_title' => pathinfo( $name, PATHINFO_FILENAME ), 'post_mime_type' => wp_check_filetype( $file )['type'], 'post_status' => 'inherit' ), $file );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	return $id;
};
$files = array(
	'tall'    => $make( 200, 4000, 'tall.jpg' ),
	'wide'    => $make( 4000, 200, 'wide.jpg' ),
	'long'    => $make( 1200, 800, worst_case_limit( str_repeat( 'IMG_20250914_183022_HDR_portrait_edited_', 6 ), 196 ) . '.jpg' ),
	'tiny'    => $make( 1, 1, 'pixel.png' ),
	'corrupt' => $make( 0, 0, 'corrupt.jpg', 'This is not a picture.' ),
	'gone'    => $make( 600, 600, 'gone.jpg' ),
	'text'    => $make( 0, 0, 'Q3 Board Deck — FINAL (revised) v12 [approved by legal].pdf', '%PDF-1.4 %%EOF' ),
	'sound'   => $make( 0, 0, 'sound.mp3', 'ID3' ),
	'archive' => $make( 0, 0, 'backup.zip', 'PK' ),
);
foreach ( array( get_attached_file( $files['gone'] ), ...glob( dirname( get_attached_file( $files['gone'] ) ) . '/gone*' ) ) as $file ) {
	is_file( $file ) && unlink( $file );
}
update_post_meta( $files['long'], '_wp_attachment_image_alt', str_repeat( $sentence . '. ', 4 ) );
wp_update_post( array( 'ID' => $files['long'], 'post_excerpt' => str_repeat( $sentence . '. ', 4 ), 'post_content' => str_repeat( $sentence . '. ', 12 ) ) );
update_option( 'worst_case_wide', wp_get_attachment_url( $files['wide'] ) );

// Posts, pages and the type with long labels.
$paragraph = '<!-- wp:paragraph --><p>' . str_repeat( $sentence . '. ', 5 ) . '</p><!-- /wp:paragraph -->';
$posts     = array();
foreach ( array( 'post', 'page', 'worst_long', 'worst_form' ) as $type ) {
	$parent = 0;
	foreach ( $titles as $i => $title ) {
		$status = array( 'publish', 'draft', 'pending', 'private', 'worst_legal', 'publish', 'publish' )[ $i % 7 ];
		$id     = worst_case_check(
			wp_insert_post(
				wp_slash(
					array(
						'post_type'      => $type,
						'post_title'     => $title,
						'post_content'   => $paragraph,
						'post_excerpt'   => $i % 2 ? str_repeat( $sentence . '. ', 6 ) : '',
						'post_status'    => in_array( $type, array( 'page', 'worst_form' ), true ) && 'worst_legal' === $status ? 'publish' : $status,
						'post_password'  => 5 === $i ? 'secret' : '',
						'post_author'    => $users[ $i % count( $users ) ] ?? 1,
						'post_parent'    => is_post_type_hierarchical( $type ) && $i < 11 ? $parent : 0,
						'post_date'      => 6 === $i ? '1970-01-02 00:00:00' : '',
						'comment_status' => 'open',
						'meta_input'     => array(
							'worst_owner'           => $sentence,
							'worst_email'           => WORST_CASE_EMAIL,
							'worst_amount'          => 12345678.9,
							'worst_state'           => 'Wartet auf Rückmeldung der Aufsichtsbehörde',
							'_yoast_wpseo_focuskw'  => 'Datenschutz-Folgenabschätzungsverordnung Aufsichtsbehörde',
							'_yoast_wpseo_metadesc' => $sentence,
						),
					)
				),
				true
			),
			"$type $i"
		);
		$parent = $id;
		$posts[ $type ][] = $id;
		set_post_thumbnail( $id, array_values( $files )[ $i % 6 ] );
		if ( 'post' === $type ) {
			wp_set_post_categories( $id, 0 === $i % 3 ? $categories : array( $categories[ $i % count( $categories ) ] ) );
			wp_set_post_tags( $id, 0 === $i % 3 ? wp_list_pluck( get_tags( array( 'hide_empty' => false ) ), 'name' ) : array() );
		} elseif ( 'worst_long' === $type ) {
			wp_set_object_terms( $id, 0 === $i % 3 ? $topics : array(), 'worst_topic' );
		}
	}
	wp_insert_post( array( 'post_type' => $type, 'post_title' => 'Planned for the next century', 'post_status' => 'future', 'post_date' => '2099-12-31 23:30:00', 'post_content' => $paragraph ) );
}
wp_insert_post( array( 'post_type' => 'worst_one', 'post_title' => 'The only one', 'post_status' => 'publish' ) );
// Rows without the hooks of plugins, because these take minutes for 5,000 posts.
$wpdb->query( 'START TRANSACTION' );
$now = current_time( 'mysql' );
for ( $i = (int) wp_count_posts( 'worst_many' )->publish + 1; $i <= $tickets; $i++ ) {
	$wpdb->insert(
		$wpdb->posts,
		array(
			'post_type'             => 'worst_many',
			'post_title'            => trim( $titles[ $i % count( $titles ) ] . " $i" ),
			'post_name'             => "ticket-$i",
			'post_status'           => 'publish',
			'post_author'           => $users[ $i % count( $users ) ] ?? 1,
			'post_date'             => $now,
			'post_date_gmt'         => $now,
			'post_modified'         => $now,
			'post_modified_gmt'     => $now,
			'post_content'          => '',
			'post_excerpt'          => '',
			'to_ping'               => '',
			'pinged'                => '',
			'post_content_filtered' => '',
		)
	);
}
$wpdb->query( 'COMMIT' );
wp_cache_flush();

// Comments. The author has 255 bytes, the email 100 characters and the address 200.
$parent = 0;
foreach ( array( '', 'J', 'Aleksandra Wiśniewska-Kowalczyk von und zu Oberhauser-Wettstein', 'نور الهدى عبد الرحمن', '👩🏽‍💻 Priya', 'bartholomew.fitzgerald@northwind-industries-holdings.example.com', 'dana' ) as $i => $author ) {
	foreach ( array( 1, 0, 'spam' ) as $approved ) {
		$comment = wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'      => $posts['post'][ 1 === $i ? 1 : 10 ],
					'comment_author'       => $author,
					'comment_author_email' => $i ? worst_case_limit( WORST_CASE_EMAIL, 100 ) : '',
					'comment_author_url'   => $i % 2 ? WORST_CASE_URL : '',
					'comment_author_IP'    => '2001:0db8:85a3:0000:0000:8a2e:0370:7334',
					'comment_content'      => array( WORST_CASE_URL . ' ' . WORST_CASE_WORD, 'ok', str_repeat( $sentence . ".\n\n", 20 ), 'شكرا جزيلا', '<b>bold</b> <script>alert(1)</script> &amp; <blockquote>quote</blockquote>', str_repeat( 'a very long word without spaces:' . str_repeat( 'x', 80 ) . ' ', 3 ), '👍' )[ $i ],
					'comment_approved'     => $approved,
					'comment_parent'       => 1 === $approved ? $parent : 0,
				)
			)
		);
		$parent  = 1 === $approved ? $comment : $parent;
	}
}

// The menus and the screens of the site.
$menu   = wp_create_nav_menu( 'Hauptnavigation für Kundinnen und Kunden mit Rechtsschutzversicherung' );
$parent = 0;
if ( ! is_wp_error( $menu ) ) {
	foreach ( $titles as $title ) {
		$parent = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => $title, 'menu-item-url' => WORST_CASE_URL, 'menu-item-status' => 'publish', 'menu-item-parent-id' => $parent ) );
	}
}
$links = '';
foreach ( $titles as $title ) {
	$links .= '<!-- wp:navigation-link ' . wp_json_encode( array( 'label' => esc_html( $title ), 'url' => WORST_CASE_URL, 'kind' => 'custom' ), JSON_HEX_TAG | JSON_HEX_AMP ) . ' /-->';
}
$nested = '';
for ( $i = 6; $i > 0; $i-- ) {
	$nested = '<!-- wp:navigation-submenu ' . wp_json_encode( array( 'label' => "Ebene $i Veröffentlichungszuständigkeiten", 'url' => '#', 'kind' => 'custom' ) ) . ' -->' . $nested . '<!-- /wp:navigation-submenu -->';
}
foreach ( array( $sentence => $links . $nested, '' => '', '東京都渋谷区' => $links ) as $title => $content ) {
	wp_insert_post( wp_slash( array( 'post_type' => 'wp_navigation', 'post_title' => $title, 'post_status' => 'publish', 'post_content' => $content ) ) );
}
foreach ( $titles as $i => $title ) {
	wp_insert_post( wp_slash( array( 'post_type' => 'wp_block', 'post_title' => $title, 'post_status' => 'publish', 'post_content' => array( $paragraph, '', '<!-- wp:image --><figure class="wp-block-image"><img src="' . esc_url( wp_get_attachment_url( $files['tall'] ) ) . '" alt=""/></figure><!-- /wp:image -->' )[ $i % 3 ] ) ) );
	foreach ( array( 'wp_template', 'wp_template_part' ) as $type ) {
		if ( $i < 11 ) {
			$id = worst_case_check( wp_insert_post( wp_slash( array( 'post_type' => $type, 'post_name' => "worst-case-$i", 'post_title' => $title, 'post_excerpt' => $i % 2 ? $sentence : '', 'post_status' => 'publish', 'post_content' => $paragraph ) ), true ), $type );
			wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' );
			'wp_template_part' === $type && wp_set_object_terms( $id, 'uncategorized', 'wp_template_part_area' );
		}
	}
}

// Plugins and themes.
$plugins = array(
	'worst-case-long'   => array( 'WooCommerce Subscriptions & Memberships – Automatische Rechnungen, Mahnungen und Datenschutz-Folgenabschätzungen für WordPress', str_repeat( $sentence . '. ', 5 ), '2025.11.3-beta.2+build.20251103183022', 'Rechtsschutzversicherungsgesellschaft Oberhauser-Wettstein & Partner GmbH & Co. KG' ),
	'worst-case-short'  => array( 'A', '', '', '' ),
	'worst-case-word'   => array( 'Datenschutzgrundverordnungseinwilligungsverwaltung', WORST_CASE_URL, '1', 'dana' ),
	'worst-case-rtl'    => array( 'مراجعة المحتوى قبل النشر', 'أداة لمراجعة المحتوى', '1.0', 'نور الهدى عبد الرحمن' ),
	'worst-case-broken' => array( 'Needs a plugin and a PHP version that do not exist', '', '1.0', 'dana', "\n * Requires PHP: 9.9\n * Requires at least: 12.0\n * Requires Plugins: advanced-custom-fields-extended-pro-for-woocommerce-subscriptions" ),
);
foreach ( $plugins as $slug => $data ) {
	wp_mkdir_p( WP_PLUGIN_DIR . "/$slug" );
	file_put_contents( WP_PLUGIN_DIR . "/$slug/$slug.php", "<?php\n/**\n * Plugin Name: $data[0]\n * Description: $data[1]\n * Version: $data[2]\n * Author: $data[3]\n * Author URI: https://example.com/" . ( $data[4] ?? '' ) . "\n */\n" );
}
wp_clean_plugins_cache();
update_option( 'active_plugins', array_unique( array( ...get_option( 'active_plugins', array() ), 'worst-case-long/worst-case-long.php', 'worst-case-word/worst-case-word.php' ) ) );
foreach ( array(
	'worst-case-theme'  => array( 'Rechtsschutzversicherungsgesellschaften – ein Theme für Kanzleien, Versicherungen und Verbände', $files['tall'] ),
	'worst-case-theme2' => array( 'A', 0 ),
	'worst-case-theme3' => array( 'Donaudampfschifffahrtselektrizitätenhauptbetriebswerk', $files['wide'] ),
) as $slug => [ $name, $picture ] ) {
	$folder = get_theme_root() . "/$slug";
	wp_mkdir_p( "$folder/templates" );
	file_put_contents( "$folder/style.css", "/*\nTheme Name: $name\nAuthor: Rechtsschutzversicherungsgesellschaft Oberhauser-Wettstein & Partner GmbH\nVersion: 2025.11.3-beta.2+build.20251103183022\nDescription: " . str_repeat( $sentence . '. ', 6 ) . "\nTags: block-patterns, full-site-editing, accessibility-ready, custom-background, custom-colors, custom-header, custom-logo, custom-menu, editor-style, featured-images, footer-widgets, rtl-language-support, sticky-post, threaded-comments, translation-ready\n*/" );
	file_put_contents( "$folder/templates/index.html", '<!-- wp:post-content /-->' );
	$picture && copy( get_attached_file( $picture ), "$folder/screenshot.jpg" );
}
wp_clean_themes_cache();

// Requests for personal data.
foreach ( array( 'export_personal_data', 'remove_personal_data' ) as $action ) {
	worst_case_check( wp_create_user_request( WORST_CASE_EMAIL, $action ), $action );
	worst_case_check( wp_create_user_request( 'a@b.test', $action, array(), 'confirmed' ), $action );
}

// A WooCommerce product, when the plugin is there. A SKU has 100 characters.
if ( class_exists( 'WC_Product_Simple' ) ) {
	foreach ( array( $sentence, 'Rechtsschutzversicherungsgesellschaften', '東京都渋谷区' ) as $i => $name ) {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( array( '12345678.90', '0', '' )[ $i ] );
		$product->set_sku( worst_case_limit( "worst-$i-" . uniqid() . '-' . str_repeat( '9f8e7d6c-5b4a-', 10 ), 100 ) );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( array( 1284000, 0, -3 )[ $i ] );
		$product->save();
	}
}

wp_defer_term_counting( false );
// The number of posts of a term on a large site.
$wpdb->update( $wpdb->term_taxonomy, array( 'count' => 128403 ), array( 'term_id' => (int) get_term_by( 'name', 'A', 'category' )->term_id ) );
clean_taxonomy_cache( 'category' );

update_option( 'blogname', 'Rechtsschutzversicherungsgesellschaft Oberhauser-Wettstein & Partner GmbH Berlin' );
update_option( 'blogdescription', $sentence );
update_option( 'new_admin_email', WORST_CASE_EMAIL );
update_option( 'date_format', 'l, j. F Y' );
echo "Done.\n";
