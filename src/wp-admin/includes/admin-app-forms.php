<?php
/**
 * Admin app: how the app lays out the forms of the admin.
 *
 * The file of a screen still prints its form, which has the values, the choices and
 * the fields of plugins. A layout only says in which section a field shows, and how.
 * Fields that no layout mentions show in a section of their own.
 *
 * @see gutenberg/routes/admin-screen/parse-form.ts
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns the layout of the form on a screen.
 *
 * @param string $file The name of the file, such as `profile.php`.
 * @return array {
 *     The layout. Empty for a form that shows in the order of its markup.
 *
 *     @type string  $description Optional. What the screen is for.
 *     @type array   $link        Optional. A link to more information, with a `text` and a `url`.
 *     @type string  $form        Optional. The CSS selector of the form. Default the one with a `.form-table`.
 *     @type array[] $sections    The sections. Each has an `id`, a `title`, a `description`, an optional
 *                                `link`, and `fields`. A field is the name of a control, or the class of
 *                                a table row. With a dot in front of it, it is the class of any element.
 *                                An array of fields shows them side by side.
 *     @type array[] $fields      Optional. What is different from the markup, keyed by the name of the
 *                                field: `label`, `description`, `control` ('toggle', 'select', 'radio'
 *                                or 'combobox'), `options` with new labels keyed by value, `inverted`
 *                                for a checkbox that turns something off, `visible_when`, an array
 *                                with a `field` and a `value`, `placeholder`, and `preview`, the CSS
 *                                selector of an element with a text that replaces `%s` in the description.
 * }
 */
function wp_get_admin_app_form_layout( $file ) {
	$layout = array();

	switch ( $file ) {
		case 'user-new.php':
			$layout = is_network_admin() ? wp_admin_app_get_new_network_user_form_layout() : wp_admin_app_get_new_user_form_layout();
			break;
		case 'profile.php':
		case 'user-edit.php':
			$layout = wp_admin_app_get_user_form_layout( defined( 'IS_PROFILE_PAGE' ) && IS_PROFILE_PAGE );
			break;
		case 'term.php':
			$layout = wp_admin_app_get_term_form_layout();
			break;
		default:
			$layout = wp_admin_app_get_settings_form_layout( $file );
	}

	/**
	 * Filters how the app lays out the form of a screen.
	 *
	 * Use it to move a field of a plugin into one of the sections.
	 *
	 * @param array  $layout The layout. See wp_get_admin_app_form_layout().
	 * @param string $file   The name of the file, such as `profile.php`.
	 */
	return apply_filters( 'admin_app_form_layout', $layout, $file );
}

/**
 * Returns the layout of the form that adds a user.
 *
 * @return array The layout.
 */
function wp_admin_app_get_new_user_form_layout() {
	return array(
		// A site of a network also has a form for a user of another site, which comes first.
		'form'        => '#createuser, #adduser:not( :has( ~ #createuser ) )',
		'description' => __( 'Create an account for someone and choose what they can do on the site.' ),
		'link'        => array(
			'text' => __( 'Learn more about adding users' ),
			'url'  => __( 'https://wordpress.org/documentation/article/users-add-new-screen/' ),
		),
		'sections'    => array(
			array(
				'id'          => 'account',
				'title'       => __( 'Account' ),
				'description' => __( 'Who the account is for. The username and email are how they sign in.' ),
				'fields'      => array( 'user_login', 'email', array( 'first_name', 'last_name' ), 'url', 'locale' ),
			),
			array(
				'id'          => 'access',
				'title'       => __( 'Access' ),
				'description' => __( 'What they can do, and how they get in for the first time.' ),
				'link'        => array(
					'text' => __( 'Learn about roles' ),
					'url'  => __( 'https://wordpress.org/documentation/article/roles-and-capabilities/' ),
				),
				'fields'      => array( 'role', 'user-pass1-wrap', 'pw-weak', 'send_user_notification', 'noconfirmation' ),
			),
		),
		'fields'      => array(
			'user_login'             => array( 'description' => __( 'It cannot be changed later.' ) ),
			'send_user_notification' => array(
				'label'       => __( 'Send the new user an email about their account' ),
				'description' => __( 'It includes a link to set a password.' ),
				'control'     => 'toggle',
			),
			'noconfirmation'         => array( 'control' => 'toggle' ),
		),
	);
}

/**
 * Returns the layout of the form that adds a user to the network.
 *
 * @return array The layout.
 */
function wp_admin_app_get_new_network_user_form_layout() {
	return array(
		'description' => __( 'Create an account on the network. You can add it to a site after.' ),
		'sections'    => array(
			array(
				'id'          => 'account',
				'title'       => __( 'Account' ),
				'description' => __( 'Who the account is for. The username and email are how they sign in.' ),
				'fields'      => array( 'user[username]', 'user[email]', '.td-full' ),
			),
		),
		'fields'      => array(
			'user[username]' => array( 'description' => __( 'It cannot be changed later.' ) ),
		),
	);
}

/**
 * Returns the layout of the form of a user.
 *
 * @global WP_User $profile_user The user.
 *
 * @param bool $is_profile Whether it is the form of the current user.
 * @return array The layout.
 */
function wp_admin_app_get_user_form_layout( $is_profile ) {
	$name_fields = array( 'user_login', 'role', array( 'first_name', 'last_name' ), array( 'nickname', 'display_name' ) );

	return array(
		'sections' => array(
			array(
				'id'          => 'name',
				'title'       => __( 'Name' ),
				'description' => $is_profile
					? __( 'How you are named on the site, and the name your posts and comments show.' )
					: __( 'How the user is named on the site, and the name their posts and comments show.' ),
				'fields'      => $name_fields,
			),
			array(
				'id'          => 'contact',
				'title'       => __( 'Contact info' ),
				'description' => __( 'Where the site sends emails. The address is also a way to log in and to reset the password.' ),
				'fields'      => array_merge( array( 'email', 'url' ), array_keys( wp_get_user_contact_methods( $GLOBALS['profile_user'] ?? null ) ) ),
			),
			array(
				'id'          => 'about',
				'title'       => $is_profile ? __( 'About yourself' ) : __( 'About the user' ),
				'description' => __( 'The profile picture comes from Gravatar, for the email address above.' ),
				'link'        => array(
					'text' => __( 'Change it on Gravatar' ),
					'url'  => __( 'https://gravatar.com/' ),
				),
				'fields'      => array( 'description' ),
			),
			array(
				'id'          => 'preferences',
				'title'       => __( 'Personal options' ),
				'description' => __( 'How the admin looks and behaves for this account.' ),
				'fields'      => array( 'locale', 'user-admin-color-wrap', 'rich_editing', 'syntax_highlighting', 'comment_shortcuts', 'admin_bar_front', 'infinite_scrolling' ),
			),
			array(
				'id'          => 'account',
				'title'       => __( 'Account management' ),
				'description' => $is_profile
					? __( 'Your password, and the places where you are logged in.' )
					: __( 'The password of the user, and the places where they are logged in.' ),
				'fields'      => array( 'user-pass1-wrap', 'pw-weak', 'user-generate-reset-link-wrap', 'user-sessions-wrap' ),
			),
		),
		'fields'   => array(
			'display_name'        => array( 'label' => __( 'Display name' ) ),
			'locale'              => array( 'control' => 'combobox' ),
			'description'         => array( 'label' => __( 'Biographical info' ) ),
			'rich_editing'        => array(
				'label'    => __( 'Use the visual editor when writing' ),
				'control'  => 'toggle',
				'inverted' => true,
			),
			'syntax_highlighting' => array(
				'label'    => __( 'Highlight the syntax of code' ),
				'control'  => 'toggle',
				'inverted' => true,
			),
			'comment_shortcuts'   => array(
				'label'   => __( 'Use keyboard shortcuts to moderate comments' ),
				'control' => 'toggle',
			),
			'admin_bar_front'     => array(
				'label'   => __( 'Show the toolbar when viewing the site' ),
				'control' => 'toggle',
			),
			'infinite_scrolling'  => array(
				'label'   => __( 'Load more files while scrolling in the media library' ),
				'control' => 'toggle',
			),
		),
	);
}

/**
 * Returns the layout of the form of a term.
 *
 * @global string $taxonomy The taxonomy.
 *
 * @return array The layout.
 */
function wp_admin_app_get_term_form_layout() {
	return array(
		'sections' => array(
			array(
				'id'          => 'details',
				'title'       => __( 'Details' ),
				'description' => is_taxonomy_hierarchical( $GLOBALS['taxonomy'] )
					? __( 'The name, the address on the site, and the place among the others.' )
					: __( 'The name, the address on the site, and what it is about.' ),
				'fields'      => array( 'name', 'slug', 'parent', 'description' ),
			),
		),
	);
}
