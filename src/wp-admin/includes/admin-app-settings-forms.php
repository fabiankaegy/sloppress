<?php
/**
 * Admin app: how the app lays out the settings screens.
 *
 * The fields come from the screens. A field of WordPress that is missing on a site,
 * such as the addresses on multisite, is left out. A section that a plugin adds with
 * add_settings_section() shows after the ones here.
 *
 * @see wp_get_admin_app_form_layout()
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns the layout of a settings screen.
 *
 * @param string $file The name of the file, such as `options-reading.php`.
 * @return array The layout. Empty for a file that is not a settings screen.
 */
function wp_admin_app_get_settings_form_layout( $file ) {
	switch ( $file ) {
		case 'options-general.php':
			return wp_admin_app_get_general_settings_layout();
		case 'options-writing.php':
			return wp_admin_app_get_writing_settings_layout();
		case 'options-reading.php':
			return wp_admin_app_get_reading_settings_layout();
		case 'options-discussion.php':
			return wp_admin_app_get_discussion_settings_layout();
		case 'options-media.php':
			return wp_admin_app_get_media_settings_layout();
		case 'options-permalink.php':
			return wp_admin_app_get_permalink_settings_layout();
		case 'options-privacy.php':
			return wp_admin_app_get_privacy_settings_layout();
	}
	return array();
}

/**
 * Returns the layout of the general settings.
 *
 * @return array The layout.
 */
function wp_admin_app_get_general_settings_layout() {
	$fields = array(
		'blogname'           => array( 'label' => __( 'Site title' ) ),
		'blogdescription'    => array( 'description' => __( 'In a few words, explain what this site is about.' ) ),
		'site_icon'          => array( 'label' => __( 'Site icon' ) ),
		'siteurl'            => array(
			'label'       => __( 'WordPress address' ),
			'description' => defined( 'WP_SITEURL' ) ? __( 'Set by WP_SITEURL in wp-config.php.' ) : __( 'Where the files of WordPress are.' ),
		),
		'home'               => array(
			'label'       => __( 'Site address' ),
			'description' => defined( 'WP_HOME' ) ? __( 'Set by WP_HOME in wp-config.php.' ) : __( 'Where visitors reach your site. Usually the same as the WordPress address.' ),
		),
		'new_admin_email'    => array(
			'label'       => __( 'Administration email' ),
			'description' => __( 'For notifications about the site. A new address has to be confirmed first.' ),
		),
		'users_can_register' => array(
			'description' => __( 'Adds a link to register to the login screen.' ),
			'control'     => 'toggle',
		),
		'default_role'       => array( 'label' => __( 'Role of new users' ) ),
		'WPLANG'             => array(
			'label'   => __( 'Site language' ),
			'control' => 'combobox',
		),
		'timezone_string'    => array(
			'description' => sprintf(
				/* translators: %s: The local time. */
				__( 'Pick a city in your timezone, or a UTC offset. The time on your site is %s.' ),
				date_i18n( __( 'g:i a' ) )
			),
			'control'     => 'combobox',
		),
		'start_of_week'      => array( 'label' => __( 'Week starts on' ) ),
	);

	$formats = array(
		'date_format' => array(
			'label'        => __( 'Date format' ),
			'custom_label' => __( 'Custom date format' ),
			/** This filter is documented in wp-admin/options-general.php */
			'formats'      => apply_filters( 'date_formats', array( __( 'F j, Y' ), 'Y-m-d', 'm/d/Y', 'd/m/Y', 'd.m.Y' ) ),
		),
		'time_format' => array(
			'label'        => __( 'Time format' ),
			'custom_label' => __( 'Custom time format' ),
			/** This filter is documented in wp-admin/options-general.php */
			'formats'      => apply_filters( 'time_formats', array( __( 'g:i a' ), 'g:i A', 'H:i' ) ),
		),
	);
	foreach ( $formats as $name => $format ) {
		$options = array( '\c\u\s\t\o\m' => __( 'Custom' ) );
		foreach ( $format['formats'] as $value ) {
			$options[ $value ] = date_i18n( $value );
		}
		$fields[ $name ]            = array(
			'label'   => $format['label'],
			'control' => 'select',
			'options' => $options,
		);
		$fields[ "{$name}_custom" ] = array(
			'label'        => $format['custom_label'],
			/* translators: %s: A date or a time in the format. */
			'description'  => __( 'Shows as: %s' ),
			'preview'      => "#{$name}_custom ~ p .example",
			'visible_when' => array(
				'field' => $name,
				'value' => '\c\u\s\t\o\m',
			),
		);
	}

	return array(
		'description' => __( 'The name and addresses of your site, who can register, and how dates are written.' ),
		'link'        => array(
			'text' => __( 'Learn more about general settings' ),
			'url'  => __( 'https://wordpress.org/documentation/article/settings-general-screen/' ),
		),
		'sections'    => array(
			array(
				'id'          => 'site',
				'title'       => __( 'Site' ),
				'description' => __( 'How your site introduces itself: in browser tabs, in search results, and where your theme shows its name.' ),
				'fields'      => array( 'blogname', 'blogdescription', 'site_icon' ),
			),
			array(
				'id'          => 'addresses',
				'title'       => __( 'Addresses' ),
				'description' => __( 'Where your site is, and who gets its notifications. The two addresses only differ when WordPress has a directory of its own.' ),
				'link'        => array(
					'text' => __( 'Learn about giving WordPress its own directory' ),
					'url'  => __( 'https://developer.wordpress.org/advanced-administration/server/wordpress-in-directory/' ),
				),
				'fields'      => array( 'siteurl', 'home', 'new_admin_email' ),
			),
			array(
				'id'          => 'membership',
				'title'       => __( 'Membership' ),
				'description' => __( 'Whether visitors can create an account, and the role that every new account starts with.' ),
				'fields'      => array( 'users_can_register', 'default_role' ),
			),
			array(
				'id'          => 'region',
				'title'       => __( 'Language and region' ),
				'description' => __( 'The language of your site, and the timezone that posts are scheduled in.' ),
				'fields'      => array( array( 'WPLANG', 'start_of_week' ), 'timezone_string' ),
			),
			array(
				'id'          => 'formats',
				'title'       => __( 'Date and time' ),
				'description' => __( 'How dates and times are written on your site.' ),
				'link'        => array(
					'text' => __( 'Learn about date and time formats' ),
					'url'  => __( 'https://wordpress.org/documentation/article/customize-date-and-time-format/' ),
				),
				'fields'      => array( array( 'date_format', 'time_format' ), array( 'date_format_custom', 'time_format_custom' ) ),
			),
		),
		'fields'      => $fields,
	);
}

/**
 * Returns the layout of the writing settings.
 *
 * @return array The layout.
 */
function wp_admin_app_get_writing_settings_layout() {
	return array(
		'description' => __( 'What new posts start with, and the ways to publish without opening the editor.' ),
		'link'        => array(
			'text' => __( 'Learn more about writing settings' ),
			'url'  => __( 'https://wordpress.org/documentation/article/settings-writing-screen/' ),
		),
		'sections'    => array(
			array(
				'id'          => 'new-posts',
				'title'       => __( 'New posts' ),
				'description' => __( 'What a new post starts with until you change it.' ),
				'fields'      => array( array( 'default_category', 'default_post_format' ), 'default_link_category' ),
			),
			array(
				'id'          => 'formatting',
				'title'       => __( 'Formatting' ),
				'description' => __( 'What WordPress changes in the text of posts.' ),
				'fields'      => array( 'use_smilies', 'use_balanceTags' ),
			),
			array(
				'id'          => 'post-via-email',
				'title'       => __( 'Post via email' ),
				'description' => __( 'Publish by sending an email to a secret address. WordPress posts everything that arrives there, so keep the address to yourself.' ),
				'fields'      => array( array( 'mailserver_url', 'mailserver_port' ), array( 'mailserver_login', 'mailserver-pass-wrap' ), 'default_email_category' ),
			),
			array(
				'id'          => 'update-services',
				'title'       => __( 'Update services' ),
				'description' => __( 'The services that WordPress tells about every new post. One address per line.' ),
				'link'        => array(
					'text' => __( 'Learn about update services' ),
					'url'  => __( 'https://developer.wordpress.org/advanced-administration/wordpress/update-services/' ),
				),
				'fields'      => array( 'ping_sites' ),
			),
		),
		'fields'      => array(
			'default_category'       => array( 'label' => __( 'Default category' ) ),
			'default_post_format'    => array( 'label' => __( 'Default post format' ) ),
			'default_link_category'  => array( 'label' => __( 'Default link category' ) ),
			'use_smilies'            => array(
				'label'   => __( 'Show emoticons as graphics' ),
				'control' => 'toggle',
			),
			'use_balanceTags'        => array(
				'label'   => __( 'Correct HTML that is nested in the wrong way' ),
				'control' => 'toggle',
			),
			'mailserver_url'         => array( 'label' => __( 'Mail server' ) ),
			'mailserver_login'       => array( 'label' => __( 'Login name' ) ),
			'default_email_category' => array( 'label' => __( 'Category for emailed posts' ) ),
			'ping_sites'             => array( 'label' => __( 'Services to notify' ) ),
		),
	);
}

/**
 * Returns the layout of the reading settings.
 *
 * @return array The layout.
 */
function wp_admin_app_get_reading_settings_layout() {
	$is_page = array(
		'field' => 'show_on_front',
		'value' => 'page',
	);

	return array(
		'description' => __( 'What your homepage shows, how many posts are on a page, and what feeds and search engines get.' ),
		'link'        => array(
			'text' => __( 'Learn more about reading settings' ),
			'url'  => __( 'https://wordpress.org/documentation/article/settings-reading-screen/' ),
		),
		'sections'    => array(
			array(
				'id'          => 'homepage',
				'title'       => __( 'Homepage' ),
				'description' => __( 'What visitors see first: your latest posts, or a page that you choose, with the posts on a page of their own.' ),
				'fields'      => array( 'show_on_front', array( 'page_on_front', 'page_for_posts' ) ),
			),
			array(
				'id'          => 'posts',
				'title'       => __( 'Posts' ),
				'description' => __( 'How many posts a page of your blog shows before it links to older ones.' ),
				'fields'      => array( 'posts_per_page' ),
			),
			array(
				'id'          => 'feeds',
				'title'       => __( 'Feeds' ),
				'description' => __( 'What feed readers get from your site.' ),
				'link'        => array(
					'text' => __( 'Learn about feeds' ),
					'url'  => __( 'https://developer.wordpress.org/advanced-administration/wordpress/feeds/' ),
				),
				'fields'      => array( 'posts_per_rss', 'rss_use_excerpt' ),
			),
			array(
				'id'          => 'visibility',
				'title'       => has_action( 'blog_privacy_selector' ) ? __( 'Site visibility' ) : __( 'Search engines' ),
				'description' => __( 'Whether search engines are asked to leave out your site. It is up to them to honor that.' ),
				'fields'      => array( 'blog_public' ),
			),
		),
		'fields'      => array(
			'show_on_front'  => array(
				'options' => array(
					'posts' => __( 'Your latest posts' ),
					'page'  => __( 'A static page' ),
				),
			),
			'page_on_front'  => array(
				'label'        => __( 'Homepage' ),
				'visible_when' => $is_page,
			),
			'page_for_posts' => array(
				'label'        => __( 'Posts page' ),
				'visible_when' => $is_page,
			),
			'posts_per_page' => array(
				'label'       => __( 'Blog pages show at most' ),
				'description' => __( 'Posts per page.' ),
			),
			'posts_per_rss'  => array(
				'label'       => __( 'Feeds show the most recent' ),
				'description' => __( 'Items per feed.' ),
			),
			'blog_public'    => array(
				'description' => __( 'Visitors can still open the site.' ),
				'control'     => has_action( 'blog_privacy_selector' ) ? 'radio' : 'toggle',
			),
		),
	);
}

/**
 * Returns the layout of the discussion settings.
 *
 * @return array The layout.
 */
function wp_admin_app_get_discussion_settings_layout() {
	$toggles = array(
		'default_comment_status'       => __( 'Allow comments on new posts' ),
		'default_ping_status'          => __( 'Allow pingbacks and trackbacks on new posts' ),
		'default_pingback_flag'        => __( 'Notify the blogs that a post links to' ),
		'require_name_email'           => __( 'Commenters must give a name and an email' ),
		'comment_registration'         => __( 'Only users who are logged in can comment' ),
		'show_comments_cookies_opt_in' => __( 'Offer to remember the details of commenters' ),
		'close_comments_for_old_posts' => __( 'Close comments on old posts' ),
		'thread_comments'              => __( 'Allow replies to comments' ),
		'page_comments'                => __( 'Break comments into pages' ),
		'comments_notify'              => __( 'Anyone posts a comment' ),
		'moderation_notify'            => __( 'A comment is held for moderation' ),
		'wp_notes_notify'              => __( 'Anyone posts a note' ),
		'comment_moderation'           => __( 'Someone must approve every comment' ),
		'comment_previously_approved'  => __( 'Commenters need one approved comment first' ),
		'show_avatars'                 => __( 'Show avatars' ),
	);
	$fields  = array();
	foreach ( $toggles as $name => $label ) {
		$fields[ $name ] = array(
			'label'   => $label,
			'control' => 'toggle',
		);
	}

	$fields['default_ping_status']['description']          = __( 'These are the notices that other blogs send when they link to a post.' );
	$fields['show_comments_cookies_opt_in']['description'] = __( 'Shows a checkbox that sets a cookie with their name, email and website.' );
	$fields['wp_notes_notify']['description']              = __( 'Notes are the comments that editors leave on a post in the block editor.' );

	$levels = array();
	/** This filter is documented in wp-admin/options-discussion.php */
	$max_depth = (int) apply_filters( 'thread_comments_depth_max', 10 );
	for ( $depth = 2; $depth <= $max_depth; $depth++ ) {
		/* translators: %s: Number of levels. */
		$levels[ $depth ] = sprintf( _n( '%s level deep', '%s levels deep', $depth ), number_format_i18n( $depth ) );
	}

	$is_on = static function ( $field ) {
		return array(
			'field' => $field,
			'value' => true,
		);
	};

	$fields += array(
		'close_comments_days_old' => array(
			'label'        => __( 'Close comments after' ),
			'description'  => __( 'Days after publishing.' ),
			'visible_when' => $is_on( 'close_comments_for_old_posts' ),
		),
		'thread_comments_depth'   => array(
			'label'        => __( 'Replies nest up to' ),
			'options'      => $levels,
			'visible_when' => $is_on( 'thread_comments' ),
		),
		'comments_per_page'       => array(
			'label'        => __( 'Top-level comments per page' ),
			'visible_when' => $is_on( 'page_comments' ),
		),
		'default_comments_page'   => array(
			'label'        => __( 'Show first' ),
			'options'      => array(
				'newest' => __( 'The last page' ),
				'oldest' => __( 'The first page' ),
			),
			'visible_when' => $is_on( 'page_comments' ),
		),
		'comment_order'           => array(
			'label'   => __( 'Comments are listed' ),
			'control' => 'radio',
			'options' => array(
				'asc'  => __( 'Oldest first' ),
				'desc' => __( 'Newest first' ),
			),
		),
		'comment_max_links'       => array(
			'label'       => __( 'Hold a comment with this many links or more' ),
			'description' => __( 'Many links are a common sign of spam.' ),
		),
		'moderation_keys'         => array(
			'label'       => __( 'Hold comments that contain' ),
			'description' => __( 'Words, names, URLs, emails or IP addresses, one per line. WordPress looks for them in the comment, its author and the name of the browser.' ),
		),
		'disallowed_keys'         => array(
			'label'       => __( 'Move comments to the Trash that contain' ),
			'description' => __( 'The same format as above.' ),
		),
		'avatar_rating'           => array( 'label' => __( 'Maximum rating' ) ),
		'avatar_default'          => array(
			'label'       => __( 'Default avatar' ),
			'description' => __( 'For people without a Gravatar of their own.' ),
			'control'     => 'select',
		),
	);

	return array(
		'description' => __( 'Who can comment and how, what needs your approval first, and the avatars next to comments.' ),
		'link'        => array(
			'text' => __( 'Learn more about discussion settings' ),
			'url'  => __( 'https://wordpress.org/documentation/article/settings-discussion-screen/' ),
		),
		'sections'    => array(
			array(
				'id'          => 'new-posts',
				'title'       => __( 'New posts' ),
				'description' => __( 'What a new post allows until you change it on the post itself.' ),
				'fields'      => array( 'default_comment_status', 'default_ping_status', 'default_pingback_flag' ),
			),
			array(
				'id'          => 'comments',
				'title'       => __( 'Commenting' ),
				'description' => __( 'Who may comment, for how long, and how conversations are laid out.' ),
				'fields'      => array(
					'require_name_email',
					'comment_registration',
					'show_comments_cookies_opt_in',
					'close_comments_for_old_posts',
					'close_comments_days_old',
					'thread_comments',
					'thread_comments_depth',
					'page_comments',
					array( 'comments_per_page', 'default_comments_page' ),
					'comment_order',
				),
			),
			array(
				'id'          => 'notifications',
				'title'       => __( 'Notifications' ),
				'description' => __( 'When WordPress sends you an email.' ),
				'fields'      => array( 'comments_notify', 'moderation_notify', 'wp_notes_notify' ),
			),
			array(
				'id'          => 'moderation',
				'title'       => __( 'Moderation' ),
				'description' => __( 'What holds a comment for your approval, and what moves it to the Trash. Words match inside other words, so &#8220;press&#8221; matches &#8220;WordPress&#8221;.' ),
				'fields'      => array( 'comment_moderation', 'comment_previously_approved', 'comment_max_links', 'moderation_keys', 'disallowed_keys' ),
			),
			array(
				'id'          => 'avatars',
				'title'       => __( 'Avatars' ),
				'description' => __( 'The picture next to the name of a commenter. It comes from Gravatar, or is made for them.' ),
				'fields'      => array( 'show_avatars', 'avatar_rating', 'avatar_default' ),
			),
		),
		'fields'      => $fields,
	);
}

/**
 * Returns the layout of the media settings.
 *
 * @return array The layout.
 */
function wp_admin_app_get_media_settings_layout() {
	$labels = array(
		'thumbnail_size_w' => __( 'Thumbnail width' ),
		'thumbnail_size_h' => __( 'Thumbnail height' ),
		'medium_size_w'    => __( 'Medium width' ),
		'medium_size_h'    => __( 'Medium height' ),
		'large_size_w'     => __( 'Large width' ),
		'large_size_h'     => __( 'Large height' ),
	);
	$fields = array();
	foreach ( $labels as $name => $label ) {
		$fields[ $name ] = array(
			'label'       => $label,
			'description' => __( 'Pixels.' ),
		);
	}

	$fields['thumbnail_crop']                = array(
		'label'       => __( 'Crop thumbnails to exactly this size' ),
		'description' => __( 'Otherwise they keep the proportions of the image.' ),
		'control'     => 'toggle',
	);
	$fields['uploads_use_yearmonth_folders'] = array(
		'label'   => __( 'Sort uploads into folders by month and year' ),
		'control' => 'toggle',
	);

	return array(
		'description' => __( 'The sizes that WordPress makes of every image you upload, and where it keeps the files.' ),
		'link'        => array(
			'text' => __( 'Learn more about media settings' ),
			'url'  => __( 'https://wordpress.org/documentation/article/settings-media-screen/' ),
		),
		'sections'    => array(
			array(
				'id'          => 'sizes',
				'title'       => __( 'Image sizes' ),
				'description' => __( 'The largest that each copy may be. A change applies to images that you upload from now on.' ),
				'fields'      => array(
					array( 'thumbnail_size_w', 'thumbnail_size_h' ),
					'thumbnail_crop',
					array( 'medium_size_w', 'medium_size_h' ),
					array( 'large_size_w', 'large_size_h' ),
				),
			),
			array(
				'id'          => 'uploads',
				'title'       => __( 'Uploading files' ),
				'description' => __( 'Where uploads are in the files of your site.' ),
				'fields'      => array( 'upload_path', 'upload_url_path', 'uploads_use_yearmonth_folders' ),
			),
		),
		'fields'      => $fields,
	);
}

/**
 * Returns the layout of the permalink settings.
 *
 * @return array The layout.
 */
function wp_admin_app_get_permalink_settings_layout() {
	return array(
		'description' => __( 'What the addresses of your posts and archives look like. Changing them on a live site can break links that others have made.' ),
		'link'        => array(
			'text' => __( 'Learn more about permalink settings' ),
			'url'  => __( 'https://wordpress.org/documentation/article/settings-permalinks-screen/' ),
		),
		'sections'    => array(
			array(
				'id'          => 'structure',
				'title'       => __( 'Post addresses' ),
				'description' => __( 'What the address of a post is made of. One with its name is easy to understand, and helps it rank in search engines.' ),
				'link'        => array(
					'text' => __( 'Learn about permalinks' ),
					'url'  => __( 'https://wordpress.org/documentation/article/customize-permalinks/' ),
				),
				'fields'      => array( 'selection', 'permalink_structure', '.available-structure-tags' ),
			),
			array(
				'id'          => 'bases',
				'title'       => __( 'Category and tag addresses' ),
				'description' => __( 'The word in front of the name of a category or tag in its address. Leave it empty for the default.' ),
				'fields'      => array( array( 'category_base', 'tag_base' ), 'wp_random_base' ),
			),
		),
		'fields'      => array(
			'selection'                 => array(
				'label'   => __( 'Structure' ),
				'options' => array( 'custom' => __( 'Custom structure' ) ),
			),
			'permalink_structure'       => array(
				'label'        => __( 'Custom structure' ),
				'visible_when' => array(
					'field' => 'selection',
					'value' => 'custom',
				),
			),
			'.available-structure-tags' => array(
				'visible_when' => array(
					'field' => 'selection',
					'value' => 'custom',
				),
			),
			'category_base'             => array( 'placeholder' => 'category' ),
			'tag_base'                  => array( 'placeholder' => 'tag' ),
		),
	);
}

/**
 * Returns the layout of the privacy settings.
 *
 * @return array The layout.
 */
function wp_admin_app_get_privacy_settings_layout() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the name of the tab.
	if ( isset( $_GET['tab'] ) ) {
		return array();
	}

	return array(
		'form'        => 'form:has([name="page_for_privacy_policy"])',
		'description' => __( 'The page that tells visitors what your site does with their personal data.' ),
		'link'        => array(
			'text' => __( 'Learn more about privacy settings' ),
			'url'  => __( 'https://wordpress.org/documentation/article/settings-privacy-screen/' ),
		),
		'sections'    => array(
			array(
				'id'          => 'policy',
				'title'       => __( 'Privacy policy page' ),
				'description' => __( 'Some laws require one. WordPress links to it from the login screen, and themes can show it. Pick a page that you have, or start with a template.' ),
				'fields'      => array( 'page_for_privacy_policy', '.wp-create-privacy-page' ),
			),
		),
		'fields'      => array(
			'page_for_privacy_policy' => array( 'label' => __( 'Use this page' ) ),
			'.wp-create-privacy-page' => array( 'label' => __( 'Create a new page from the template' ) ),
		),
	);
}
