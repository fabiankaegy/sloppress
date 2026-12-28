<?php
/**
 * Admin app: how the app lays out the forms of the admin.
 *
 * The file of a screen still prints its form. PHP moves the rows of its tables into
 * sections, before React renders the screen. They stay the same elements, with the
 * same names, IDs and classes, so what the form sends is the same, and the scripts of
 * WordPress and plugins work with it. A layout only says in which section a row shows,
 * and with which texts. Rows that no layout mentions show in a section of their own.
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Returns the layout of the form on a screen.
 *
 * @param string $file The name of the file, such as `profile.php`.
 * @return array {
 *     The layout. Empty for a form that shows in the order of its markup.
 *
 *     @type string  $description Optional. What the screen is for.
 *     @type array   $link        Optional. A link to more information, with a `text` and a `url`.
 *     @type array[] $sections    The sections. Each has an `id`, a `title`, a `description`, an optional
 *                                `link`, and `fields`. A field is the name of a control, or the class of
 *                                a table row. With a dot in front of it, it is the class of any element.
 *                                An array of two fields shows them side by side.
 *     @type array[] $fields      Optional. What is different from the markup, keyed by the name of the
 *                                field: `label`, `description`, `placeholder`, `unit` for what a number
 *                                counts, such as "pixels", `control` for a checkbox
 *                                that looks like a `toggle`, `options` with new labels keyed by value, or
 *                                arrays with a `label` and a `description`, and `visible_when`, an array with
 *                                a `field` and a `value`.
 *     @type bool    $is_new      Optional. Whether the form creates something, so that its button does not
 *                                wait for changes. Default false.
 *     @type WP_User $person      Optional. Who the form is about. Shows above the sections.
 * }
 */
function wp_get_admin_app_form_layout( $file ) {
	$layout = array();

	switch ( $file ) {
		case 'user-new.php':
			$layout = wp_admin_app_get_new_user_form_layout();
			break;
		case 'profile.php':
		case 'user-edit.php':
			$layout = wp_admin_app_get_user_form_layout( defined( 'IS_PROFILE_PAGE' ) && IS_PROFILE_PAGE );
			break;
		case 'term.php':
			$layout = wp_admin_app_get_term_form_layout();
			break;
		case 'comment.php':
			$layout = wp_admin_app_get_comment_form_layout();
			break;
		default:
			$layout = array( ...wp_admin_app_get_settings_form_layout( $file ), ...wp_admin_app_get_network_form_layout( $file ) );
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
		'is_new'      => true,
		'description' => __( 'Create an account for someone and choose what they can do on the site.' ),
		'link'        => array(
			'text' => __( 'Learn more' ),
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
				'fields'      => array( 'role', 'user-pass1-wrap', 'user-pass2-wrap', 'pw-weak', 'send_user_notification', 'noconfirmation' ),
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
		'person'   => $GLOBALS['profile_user'] ?? null,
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
				'fields'      => array( 'user-profile-picture', 'description' ),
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
				'fields'      => array( 'user-pass1-wrap', 'user-pass2-wrap', 'pw-weak', 'user-generate-reset-link-wrap', 'user-sessions-wrap', 'user-connected-apps-wrap', 'user-assistant-requests-wrap' ),
			),
		),
		'fields'   => array(
			'display_name'       => array( 'label' => __( 'Display name' ) ),
			'description'        => array( 'label' => __( 'Biographical info' ) ),
			'comment_shortcuts'  => array(
				'label'   => __( 'Use keyboard shortcuts to moderate comments' ),
				'control' => 'toggle',
			),
			'admin_bar_front'    => array(
				'label'   => __( 'Show the toolbar when viewing the site' ),
				'control' => 'toggle',
			),
			'infinite_scrolling' => array(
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

/**
 * Returns the layout of the form of a comment.
 *
 * @return array The layout.
 */
function wp_admin_app_get_comment_form_layout() {
	return array(
		'sections' => array(
			array(
				'id'          => 'comment',
				'title'       => __( 'Comment' ),
				'description' => __( 'What visitors read. Some HTML works too, such as links.' ),
				'fields'      => array( 'comment-content' ),
			),
			array(
				'id'          => 'author',
				'title'       => __( 'Author' ),
				'description' => __( 'Who wrote it. The email address does not show on the site.' ),
				'fields'      => array( 'comment-author', array( 'comment-email', 'comment-url' ) ),
			),
			array(
				'id'          => 'details',
				'title'       => __( 'Details' ),
				'description' => __( 'Whether it shows on the site, and where.' ),
				'fields'      => array( 'comment-status', 'comment-date', 'comment-post', 'comment-parent', 'comment-link' ),
			),
		),
	);
}

/**
 * Makes table rows of the boxes in the form of a comment, for wp_admin_app_arrange_form().
 *
 * The elements stay the same ones, because scripts look for them.
 *
 * @param Element $form The form.
 */
function wp_admin_app_prepare_comment_form( $form ) {
	$post = $form->querySelector( '#poststuff' );
	if ( ! $post || ! $form->querySelector( '#comment-status-radio' ) ) {
		return;
	}
	$document = $form->ownerDocument;
	$body     = $document->createElement( 'tbody' );
	$add      = static function ( $name, $label, ...$elements ) use ( $document, $body ) {
		$elements = array_filter( $elements );
		if ( ! $elements ) {
			return;
		}
		$holder = $document->createElement( 'div' );
		$holder->append( ...$elements );
		$row            = wp_admin_app_create_form_row( $document, $label, $holder );
		$row->className = $name;
		$body->append( $row );
	};
	// What opens a control that shows right away here.
	$hide = static function ( $selector ) use ( $form ) {
		foreach ( $form->querySelectorAll( $selector ) as $element ) {
			// Many styles are stronger than the `hidden` attribute.
			$element->setAttribute( 'style', 'display: none' );
		}
	};

	$add( 'comment-content', '', $form->querySelector( '#postdiv' ) );
	foreach ( array(
		'comment-author' => 'name',
		'comment-email'  => 'email',
		'comment-url'    => 'newcomment_author_url',
	) as $name => $id ) {
		$add( $name, $form->querySelector( "label[for=\"$id\"]" ), $form->querySelector( "#$id" ) );
	}

	$hide( '#comment-status-display, #timestamp, .edit-timestamp, #timestampdiv > p, #comment-parent-display, .edit-comment-parent, #comment-parent-div p, #comment-parent-div label' );
	$add( 'comment-status', __( 'Status' ), $form->querySelector( '#comment-status-radio' ) );

	$date = $form->querySelector( '.misc-pub-curtime' );
	$date?->querySelector( '#timestampdiv' )?->classList->remove( 'hide-if-js' );
	$add( 'comment-date', __( 'Submitted on' ), ...( $date ? WP_Admin_App_Screen::get_children( $date ) : array() ) );

	$add( 'comment-post', __( 'In response to' ), $form->querySelector( '.misc-pub-response-to b' )?->firstChild );

	$parent = $form->querySelector( '.misc-pub-reply-to' );
	$choice = $parent?->querySelector( '#comment-parent-div' );
	$choice?->classList->remove( 'hide-if-js' );
	// Without threads, it is only text.
	$add( 'comment-parent', __( 'In reply to' ), ...( $choice ? WP_Admin_App_Screen::get_children( $parent ) : array( $parent?->querySelector( 'b' )?->firstChild ) ) );

	$link = $form->querySelector( '#sample-permalink a' );
	$add( 'comment-link', __( 'Permalink' ), $link );

	$table = $document->createElement( 'table' );
	$table->setAttribute( 'class', 'form-table' );
	$table->append( $body );

	$footer            = $document->createElement( 'p' );
	$footer->className = 'submit';
	$delete            = $form->querySelector( '#delete-action a' );
	if ( $delete ) {
		$holder     = $document->createElement( 'span' );
		$holder->id = 'delete-link';
		$delete->setAttribute( 'class', 'delete' );
		$holder->append( $delete );
		$footer->append( $holder );
	}
	$footer->append( ...array_filter( array( $form->querySelector( '#save' ) ) ) );

	// What plugins add: their boxes, and what the filter for the box with the button returns.
	$more = $document->createElement( 'div' );
	foreach ( $form->querySelectorAll( '#minor-publishing > *, #postbox-container-2 > *' ) as $element ) {
		foreach ( $element->querySelectorAll( '.misc-pub-comment-status, .misc-pub-curtime, .misc-pub-response-to, .misc-pub-reply-to' ) as $moved ) {
			$moved->remove();
		}
		if ( '' !== trim( $element->textContent ) || $element->querySelector( 'input, select, textarea, img' ) ) {
			$more->append( $element );
		}
	}

	$hidden = iterator_to_array( $post->querySelectorAll( 'input[type="hidden"]' ) );
	$post->replaceWith( ...array_values( array_filter( $hidden, static fn ( $input ) => ! $table->contains( $input ) && ! $more->contains( $input ) ) ), ...array( $table ), ...( $more->hasChildNodes() ? array( $more ) : array() ), ...array( $footer ) );
	// The script of the screen puts the cursor into the name, which is not what the screen is for.
	foreach ( $form->ownerDocument->querySelectorAll( 'script:not([src])' ) as $script ) {
		if ( str_contains( $script->textContent, 'document.post.name.focus' ) ) {
			$script->remove();
		}
	}
}

/**
 * Moves the rows of a form into sections.
 *
 * A row can be in a section of the layout. The others stay in the order of the form,
 * with a section for each heading.
 *
 * @param Element $form   The form.
 * @param array   $layout The layout. See wp_get_admin_app_form_layout().
 */
function wp_admin_app_arrange_form( $form, $layout ) {
	wp_admin_app_prepare_comment_form( $form );
	wp_admin_app_shorten_term_descriptions( $form );
	wp_admin_app_shorten_texts( $form );
	// A screen with meta boxes has its own columns.
	if ( ! $form->querySelector( 'table.form-table' ) || $form->querySelector( '#poststuff' ) ) {
		return;
	}
	$document = $form->ownerDocument;

	// Controls that do not show have to stay, and scripts can look for them.
	$rest    = array();
	$footer  = array();
	$scripts = array();
	$empty   = array();
	$current = null;
	$add     = static function ( $title = '' ) use ( &$rest, &$current ) {
		$rest[]  = array(
			'title'   => $title,
			'intro'   => array(),
			'content' => array(),
		);
		$current = array_key_last( $rest );
	};
	$add();
	$visit = static function ( $element ) use ( &$visit, &$rest, &$footer, &$scripts, &$empty, &$current, $add ) {
		if ( $element->matches( '.submit, .edit-tag-actions' ) ) {
			$footer[] = $element;
		} elseif ( $element->matches( 'script' ) ) {
			$scripts[] = $element;
		} elseif ( $element->matches( 'h2, h3' ) ) {
			$add( WP_Admin_App_Screen::get_text( $element ) );
			$rest[ $current ]['heading'] = $element;
		} elseif ( $element->matches( 'div' ) && ! WP_Admin_App_Screen::has_child( $element, '.form-wrap' ) && WP_Admin_App_Screen::has_child( $element, 'h2, h3, table.form-table, .submit, .edit-tag-actions' ) ) {
			foreach ( WP_Admin_App_Screen::get_children( $element ) as $child ) {
				$visit( $child );
			}
			$empty[] = $element;
		} elseif ( $element->matches( 'div' ) && WP_Admin_App_Screen::has_child( $element, 'h2, h3' ) ) {
			// Its script looks for the rest in the element.
			foreach ( WP_Admin_App_Screen::get_children( $element ) as $child ) {
				if ( ! $child->matches( 'h2, h3, p' ) ) {
					break;
				}
				$visit( $child );
			}
			$rest[ $current ]['content'][] = $element;
		} elseif ( $element->matches( 'p, ul' ) && ! $rest[ $current ]['content'] && ! $element->querySelector( 'input, select, textarea, button' ) ) {
			$rest[ $current ]['intro'][] = $element;
		} elseif ( $element->matches( 'p' ) && '' === trim( $element->textContent ) && ! $element->querySelector( ':not(input[type="hidden"])' ) ) {
			$empty[] = $element;
		} elseif ( ! $element->matches( 'input[type="hidden"], style, template, br, .clear' ) ) {
			$rest[ $current ]['content'][] = $element;
		}
	};
	foreach ( WP_Admin_App_Screen::get_children( $form ) as $child ) {
		$visit( $child );
	}

	$holder = $document->createElement( 'div' );
	$holder->setAttribute( 'class', 'admin-app__sections' );
	foreach ( $layout['sections'] ?? array() as $section ) {
		$body    = $document->createElement( 'tbody' );
		$classes = 'form-table';
		foreach ( $section['fields'] as $names ) {
			$rows = array();
			foreach ( (array) $names as $name ) {
				$row = wp_admin_app_take_form_row( $form, $holder, $name, $layout['fields'][ $name ] ?? array() );
				if ( $row ) {
					$rows[] = $row;
				}
			}
			foreach ( $rows as $row ) {
				if ( count( $rows ) > 1 ) {
					$row->classList->add( 'admin-app__half' );
				}
				// Scripts look for the class of the table.
				$classes = $row->getAttribute( 'data-admin-app-table' ) ?? $classes;
				$row->removeAttribute( 'data-admin-app-table' );
				$body->append( $row );
			}
		}
		if ( $body->childElementCount ) {
			$table = $document->createElement( 'table' );
			$table->setAttribute( 'class', $classes );
			$table->setAttribute( 'role', 'presentation' );
			$table->append( $body );
			$holder->append( wp_admin_app_create_form_section( $document, $section, array(), array( $table ) ) );
		}
	}

	$has_layout = (bool) $holder->childElementCount;
	if ( $has_layout && ! empty( $layout['person'] ) ) {
		$holder->prepend( wp_admin_app_create_form_person( $document, $layout['person'] ) );
	}
	foreach ( $rest as $section ) {
		$content = array();
		foreach ( $section['content'] as $element ) {
			if ( $holder->contains( $element ) ) {
				// A control without a table, which is in a section of the layout.
				continue;
			}
			foreach ( iterator_to_array( $element->querySelectorAll( 'tr' ) ) as $row ) {
				// The layout has moved the controls of the row.
				if ( $row->hasAttribute( 'data-admin-app-taken' ) && ! $row->querySelector( 'input:not([type="hidden"]), select, textarea, button, a.button' ) ) {
					$row->setAttribute( 'hidden', '' );
				}
			}
			if ( ! $element->matches( 'table.form-table' ) || $element->querySelector( 'tr:not([hidden], .hide-if-js)' ) ) {
				$content[] = $element;
			} else {
				$element->setAttribute( 'hidden', '' );
			}
		}
		if ( isset( $section['heading'] ) ) {
			$section['heading']->remove();
		}
		// A section can also only say why it has no settings.
		if ( ! $content && ( $has_layout || ! $section['intro'] ) ) {
			foreach ( $section['intro'] as $intro ) {
				$intro->remove();
			}
			continue;
		}
		if ( '' === $section['title'] && $has_layout ) {
			$section['title']       = __( 'More settings' );
			$section['description'] = __( 'Added to this screen by your plugins.' );
			$section['id']          = 'more';
			foreach ( $section['intro'] as $intro ) {
				$intro->remove();
			}
			$section['intro'] = array();
		}
		$holder->append( wp_admin_app_create_form_section( $document, $section, $section['intro'], $content ) );
	}
	$form->append( $holder );
	$form->classList->add( 'admin-app__form' );
	if ( ! empty( $layout['is_new'] ) && $form->previousElementSibling?->matches( 'p' ) ) {
		// The header says it.
		$form->previousElementSibling->remove();
	}

	if ( $footer ) {
		$bar = $document->createElement( 'div' );
		$bar->setAttribute( 'class', 'admin-app__form-footer' );
		$bar->append( ...$footer );
		$form->append( $bar );
		if ( empty( $layout['is_new'] ) ) {
			wp_admin_app_prepare_save_button( $bar );
		}
		// What removes the item is away from the button that saves, which is the last one.
		$bar->prepend( ...array_filter( array( $bar->querySelector( '#delete-link' ) ) ) );
	}
	foreach ( $empty as $element ) {
		// It can have a margin or a padding.
		if ( ! $element->querySelector( ':not(input[type="hidden"], br, .clear, style, template, [hidden], [hidden] *)' ) ) {
			$element->setAttribute( 'hidden', '' );
		}
	}
	wp_admin_app_hide_form_rows( $form );
	// They run after the elements that were in front of them.
	$form->append( ...$scripts );
}

/**
 * Hides the rows that depend on the value of another field, as `updateRows()` does in the
 * browser. Without this, everything below them would move when the scripts are there.
 *
 * @param Element $form The form.
 */
function wp_admin_app_hide_form_rows( $form ) {
	foreach ( $form->querySelectorAll( '[data-visible-when]' ) as $row ) {
		list( $name, $value ) = json_decode( $row->getAttribute( 'data-visible-when' ), true );

		$is_field = false;
		$is_shown = false;
		foreach ( $form->querySelectorAll( '[name]:not([type="hidden"])' ) as $control ) {
			if ( $name !== $control->getAttribute( 'name' ) ) {
				continue;
			}
			$is_field = true;
			if ( in_array( $control->getAttribute( 'type' ), array( 'radio', 'checkbox' ), true ) ) {
				$is_match = $control->hasAttribute( 'checked' ) && ( true === $value || $control->getAttribute( 'value' ) === $value );
			} elseif ( 'SELECT' === $control->nodeName ) {
				$option   = $control->querySelector( 'option[selected]' ) ?? $control->querySelector( 'option' );
				$is_match = ( $option?->getAttribute( 'value' ) ?? $option?->textContent ) === $value;
			} else {
				$is_match = $control->getAttribute( 'value' ) === $value;
			}
			$is_shown = $is_shown || $is_match;
		}
		// A plugin can remove the field.
		if ( $is_field && ! $is_shown ) {
			$row->setAttribute( 'hidden', '' );
		}
	}
}

/**
 * Makes the help texts in the forms of terms shorter.
 *
 * Those of core say in many words what the labels already say. A text that a plugin changed
 * stays.
 *
 * @global string $taxonomy The taxonomy.
 *
 * @param Element $form The form.
 */
function wp_admin_app_shorten_term_descriptions( $form ) {
	$labels = get_taxonomy( $GLOBALS['taxonomy'] ?? '' )->labels ?? null;
	if ( ! $labels ) {
		return;
	}
	$defaults = WP_Taxonomy::get_default_labels();
	foreach ( array(
		'name'   => '',
		'slug'   => __( 'The last part of its address. Without one, it comes from the name.' ),
		'parent' => '',
		'desc'   => __( 'Some themes show it.' ),
	) as $name => $text ) {
		$id      = ( 'desc' === $name ? 'description' : $name ) . '-description';
		$element = $form->querySelector( "#$id" );
		// Categories have a text of their own for the parent, which nobody can change.
		if ( ! $element || ( ! in_array( $labels->{"{$name}_field_description"}, $defaults[ "{$name}_field_description" ], true ) && 'parent' !== $name ) ) {
			continue;
		}
		if ( $text ) {
			$element->textContent = $text;
		} else {
			$form->querySelector( "[aria-describedby=\"$id\"]" )?->removeAttribute( 'aria-describedby' );
			$element->remove();
		}
	}
}

/**
 * Makes the long texts of WordPress in the settings and the profile shorter, with the same facts.
 *
 * Only a text that is exactly the one of WordPress changes, so those of plugins stay. In other languages, all of
 * them stay, because they have a translation and the short ones do not.
 *
 * @param Element $form The form.
 */
function wp_admin_app_shorten_texts( $form ) {
	if ( ! str_starts_with( determine_locale(), 'en' ) ) {
		return;
	}
	// The long ones are not translated here, so a text that a plugin or a site has changed with a filter stays.
	$texts = array(
		// The general settings.
		'The Site Icon is what you see in browser tabs, bookmark bars, and within the WordPress mobile apps. It should be square and at least 512 by 512 pixels.' => __( 'For browser tabs, bookmarks and the WordPress apps. A square image, at least 512 by 512 pixels.' ),
		// The discussion settings.
		'For users without a custom avatar of their own, you can either display a generic logo or a generated one based on their email address.' => __( 'For people without a picture of their own. A generated one comes from their email address.' ),
		// The profile.
		'If you change this, an email will be sent at your new address to confirm it. The new address will not become active until confirmed.' => __( 'A new address has to be confirmed first, with an email that goes there.' ),
		'Share a little biographical information to fill out your profile. This may be shown publicly.' => __( 'A few sentences about you. Visitors may see them.' ),
		'Did you lose your phone or leave your account logged in at a public computer? You can log out everywhere else, and stay logged in here.' => __( 'For a lost phone or a public computer. You stay logged in here.' ),
		'Application passwords allow authentication via non-interactive systems, such as XML-RPC or the REST API, without providing your actual password. Application passwords can be easily revoked. They cannot be used for traditional logins to your website.' => __( 'For apps that use the REST API or XML-RPC, so that they never get your real password. You can revoke each one. Nobody can log in to the site with them.' ),
		'Required to create an Application Password, but not to update the user.' => __( 'Only for a new application password, such as the name of the app.' ),
	);
	foreach ( $form->querySelectorAll( 'p' ) as $element ) {
		$new_text = $texts[ WP_Admin_App_Screen::get_text( $element ) ] ?? null;
		if ( $new_text ) {
			$element->textContent = $new_text;
		}
	}

	// This one has the address of the site in it. Its fields are those of plugins, because the others are in the layout.
	$optional = $form->querySelector( '.permalink-structure-optional-description' );
	$text     = $optional ? WP_Admin_App_Screen::get_text( $optional ) : '';
	if (
		str_starts_with( $text, 'If you like, you may enter custom structures for your category and tag URLs here. For example, using topics as your category base would make your category links like ' ) &&
		str_ends_with( $text, '/topics/uncategorized/. If you leave these blank the defaults will be used.' )
	) {
		$optional->textContent = __( 'The first word in the addresses of other content. Leave it empty for the default.' );
		$heading               = $form->querySelector( '#wp-settings-section-optional' );
		if ( $heading && 'Optional' === WP_Admin_App_Screen::get_text( $heading ) ) {
			$heading->textContent = __( 'Other addresses' );
		}
	}
}

/**
 * Arranges the form that adds a term, next to the list.
 *
 * Its button is in a footer, like in every other form.
 *
 * @param Element[] $parts The form, and what is below it.
 * @return Element[] The parts.
 */
function wp_admin_app_arrange_side_form( $parts ) {
	$form   = $parts[0]?->querySelector( 'form' );
	$button = $form ? array_find( WP_Admin_App_Screen::get_children( $form ), static fn ( $child ) => $child->matches( '.submit' ) ) : null;
	if ( ! $button ) {
		return $parts;
	}
	$button->classList->add( 'admin-app__form-footer' );
	foreach ( $parts as $index => $part ) {
		// It is about the terms, and not about what saves the form.
		if ( $part->matches( '.edit-term-notes' ) ) {
			$button->before( $part );
			unset( $parts[ $index ] );
		}
	}

	wp_admin_app_shorten_term_descriptions( $form );
	return array_values( $parts );
}

/**
 * Moves the privacy settings into sections. The classic screen has a form in each row.
 *
 * @param Element $body   The content of the screen.
 * @param array   $layout The layout. See wp_get_admin_app_form_layout().
 */
function wp_admin_app_arrange_privacy_settings( $body, $layout ) {
	$content = $body->querySelector( '.privacy-settings-body' );
	if ( ! $content || ! $layout ) {
		return;
	}
	$content->querySelector( 'hr' )?->remove();
	$content->querySelector( '#create-page' )?->setAttribute( 'value', __( 'Create a privacy policy page' ) );

	$button = $content->querySelector( '#set-page' );
	$form   = $button?->closest( 'form' );
	if ( $form ) {
		$form->id = 'admin-app-privacy-page';
		$button->setAttribute( 'form', $form->id );
		$footer            = $content->ownerDocument->createElement( 'p' );
		$footer->className = 'submit';
		$footer->append( $button );
		$content->append( $footer );
	}
	wp_admin_app_arrange_form( $content, $layout );
}

/**
 * Prepares the screen for the background or the header of a theme. Its first table is around several
 * forms, and the heading of the last form is in front of it.
 *
 * @param Element $body The content of the screen.
 */
function wp_admin_app_prepare_theme_image( $body ) {
	foreach ( iterator_to_array( $body->querySelectorAll( 'h2 + :is(table.form-table, form)' ) ) as $element ) {
		$heading = $element->previousElementSibling;
		if ( $element->matches( 'form' ) ) {
			$element->prepend( $heading );
			continue;
		}
		if ( $element->closest( 'form' ) ) {
			continue;
		}
		$sections = $body->ownerDocument->createElement( 'div' );
		$section  = array(
			'title'   => WP_Admin_App_Screen::get_text( $heading ),
			'heading' => $heading,
		);
		$sections->setAttribute( 'class', 'admin-app__sections' );
		$element->replaceWith( $sections );
		$sections->append( wp_admin_app_create_form_section( $body->ownerDocument, $section, array(), array( $element ) ) );
	}
}

/**
 * Makes the button of a form say what it does: "Save" once something is different, and
 * "Saved" afterwards. `watchChanges()` in the app does the rest.
 *
 * @param Element $bar The bar at the end of the form.
 */
function wp_admin_app_prepare_save_button( $bar ) {
	$buttons = $bar->querySelectorAll( ':is(input, button)[type="submit"]' );
	// With several, only the plugin knows what each of them does.
	if ( 1 !== count( $buttons ) || ! $buttons[0]->matches( 'input' ) ) {
		return;
	}
	$buttons[0]->setAttribute( 'value', __( 'Save' ) );
	// Not `disabled`, because the button would lose the focus after saving.
	$buttons[0]->setAttribute( 'aria-disabled', 'true' );
	$buttons[0]->setAttribute( 'data-admin-app-save', '' );

	$status = $bar->ownerDocument->createElement( 'span' );
	$status->setAttribute( 'class', 'admin-app__form-status' );
	$status->setAttribute( 'role', 'status' );
	$bar->prepend( $status );
}

/**
 * Creates what is above the sections of the form of a user: the picture, and the names.
 *
 * @param Dom\HTMLDocument $document The document.
 * @param WP_User          $user     The user.
 * @return Element The element.
 */
function wp_admin_app_create_form_person( $document, $user ) {
	$element = $document->createElement( 'div' );
	$element->setAttribute( 'class', 'admin-app__person' );
	// Nothing, when the site has no profile pictures.
	$element->innerHTML = (string) get_avatar( $user->ID, 64 );

	$names = $document->createElement( 'div' );
	foreach ( array( 'name', 'login' ) as $part ) {
		$text = $document->createElement( 'p' );
		$text->setAttribute( 'class', "admin-app__person-$part" );
		// The database has it with entities.
		$text->textContent = html_entity_decode( 'name' === $part ? $user->display_name : $user->user_login, ENT_QUOTES, 'UTF-8' );
		$names->append( $text );
	}
	$element->append( $names );
	return $element;
}

/**
 * Creates a section of a form: what it is about, and its content.
 *
 * @param Dom\HTMLDocument $document The document.
 * @param array            $section  The section, with a `title`, and an optional `id`, `heading`, `description` and `link`.
 * @param Element[]        $intro    The elements below the title.
 * @param Element[]        $content  The content.
 * @return Element The section.
 */
function wp_admin_app_create_form_section( $document, $section, $intro, $content ) {
	$element = $document->createElement( 'section' );
	$element->setAttribute( 'class', 'admin-app__section' );
	$about = $document->createElement( 'div' );
	$about->setAttribute( 'class', 'admin-app__section-about' );

	if ( $section['title'] ) {
		$heading = $section['heading'] ?? $document->createElement( 'h2' );
		if ( ! isset( $section['heading'] ) ) {
			$heading->textContent = $section['title'];
		}
		if ( ! $heading->id ) {
			$heading->id = 'admin-app-section-' . ( $section['id'] ?? sanitize_title( $section['title'] ) );
		}
		$element->setAttribute( 'aria-labelledby', $heading->id );
		$about->append( $heading );
	}
	if ( ! empty( $section['description'] ) ) {
		$text              = $document->createElement( 'p' );
		$text->textContent = html_entity_decode( $section['description'], ENT_QUOTES, 'UTF-8' );
		if ( isset( $section['link'] ) ) {
			$link              = $document->createElement( 'a' );
			$link->textContent = $section['link']['text'];
			$link->setAttribute( 'href', $section['link']['url'] );
			$link->setAttribute( 'target', '_blank' );
			$text->append( ' ', $link );
		}
		$about->append( $text );
	}
	$about->append( ...$intro );

	$fields = $document->createElement( 'div' );
	$fields->setAttribute( 'class', 'admin-app__section-fields' );
	$fields->append( ...$content );
	$element->append( $about, $fields );
	return $element;
}

/**
 * Takes a row out of a form, for a section of the layout.
 *
 * @param Element $form    The form.
 * @param Element $holder  The element with the rows that are in a section.
 * @param string  $name    The name of the control, or the class or ID of the row. With a dot in front, the
 *                         class of any element.
 * @param array   $changes What is different from the markup. See wp_get_admin_app_form_layout().
 * @return Element|null The table row, or null when the form does not have it.
 */
function wp_admin_app_take_form_row( $form, $holder, $name, $changes ) {
	$document = $form->ownerDocument;
	$controls = array();
	if ( str_starts_with( $name, '.' ) ) {
		$element = $form->querySelector( $name );
		if ( ! $element ) {
			return null;
		}
		$table = $element->closest( 'table.form-table' );
		$element->closest( 'tr' )?->setAttribute( 'data-admin-app-taken', '' );
		$row = $element->matches( 'tr' ) ? $element : wp_admin_app_create_form_row( $document, '', $element );
	} else {
		$row   = str_contains( $name, '[' ) ? null : $form->querySelector( "tr.$name, tr#$name" );
		$table = $row?->closest( 'table.form-table' );
		if ( ! $row ) {
			$controls = iterator_to_array( $form->querySelectorAll( sprintf( ':is(input, select, textarea)[name="%s"]:not([type="hidden"])', $name ) ) );
			$row      = $controls ? $controls[0]->closest( 'tr' ) : null;
			if ( ! $row && 1 === count( $controls ) && isset( $changes['label'] ) && ! $controls[0]->matches( '[type="checkbox"], [type="radio"]' ) ) {
				// It is not in a table, and its label can be a whole paragraph. The layout has a short one.
				if ( ! $controls[0]->id ) {
					$controls[0]->id = 'admin-app-' . sanitize_html_class( $name );
				}
				$label = $document->createElement( 'label' );
				$label->setAttribute( 'for', $controls[0]->id );
				$row = wp_admin_app_create_form_row( $document, $label, $controls[0] );
			}
			if ( ! $row ) {
				return null;
			}
			$table = $row->closest( 'table.form-table' );
			foreach ( $row->querySelectorAll( ':is(input, select, textarea)[name]:not([type="hidden"])' ) as $control ) {
				if ( ! str_starts_with( $control->getAttribute( 'name' ), $name ) ) {
					// The row has other controls, too. Not one such as `date_format_custom`, which belongs to `date_format`.
					$row->setAttribute( 'data-admin-app-taken', '' );
					$row = wp_admin_app_take_form_control( $form, $controls );
					break;
				}
			}
			if ( $row->hasAttribute( 'data-admin-app-taken' ) ) {
				// It is the last control in the row, whose texts are for all of them.
				$row = wp_admin_app_take_form_control( $form, $controls );
			}
		}
	}

	wp_admin_app_change_form_row( $row, $changes );
	if ( $table ) {
		$row->setAttribute( 'data-admin-app-table', $table->getAttribute( 'class' ) );
	}
	return $row;
}

/**
 * Creates a table row for an element.
 *
 * @param Dom\HTMLDocument $document The document.
 * @param string|Element   $label    The label, or an empty string.
 * @param Element          $element  The element.
 * @return Element The table row.
 */
function wp_admin_app_create_form_row( $document, $label, $element ) {
	$row  = $document->createElement( 'tr' );
	$cell = $document->createElement( 'td' );
	$cell->append( $element );
	if ( $label ) {
		$head = $document->createElement( 'th' );
		$head->setAttribute( 'scope', 'row' );
		$head->append( $label );
		$row->append( $head );
	}
	$row->append( $cell );
	return $row;
}

/**
 * Takes a control out of a row with several.
 *
 * @param Element   $form     The form.
 * @param Element[] $controls The control, or the radio buttons with its name.
 * @return Element The new table row.
 */
function wp_admin_app_take_form_control( $form, $controls ) {
	$document = $form->ownerDocument;
	$control  = $controls[0];
	$old_row  = $control->closest( 'tr' );
	$is_check = in_array( $control->getAttribute( 'type' ), array( 'checkbox', 'radio' ), true );
	$labels   = array();
	foreach ( $controls as $input ) {
		$labels[] = $input->closest( 'label' ) ?? ( $input->id ? $form->querySelector( "label[for=\"{$input->id}\"]" ) : null );
	}

	if ( $is_check ) {
		$element = $document->createElement( 'fieldset' );
		foreach ( $controls as $index => $input ) {
			$label = $labels[ $index ];
			if ( ! $label ) {
				$element->append( $input );
			} elseif ( $label->contains( $input ) ) {
				$element->append( $label );
			} else {
				$label->prepend( $input, ' ' );
				$element->append( $label );
			}
			// Such as the address that a permalink structure makes.
			$text = $input->hasAttribute( 'aria-describedby' ) ? $old_row->querySelector( sprintf( '[id="%s"]', $input->getAttribute( 'aria-describedby' ) ) ) : null;
			if ( $text && ! $element->contains( $text ) ) {
				$text = $text->closest( 'p' ) ?? $text;
				$text->classList->add( 'description' );
				$element->append( $text );
			}
		}
		$row = wp_admin_app_create_form_row( $document, count( $controls ) > 1 ? WP_Admin_App_Screen::get_text( $old_row->querySelector( 'th' ) ) : '', $element );
	} else {
		$label = $labels[0] ?? $document->createElement( 'label' );
		$row   = wp_admin_app_create_form_row( $document, $label, $control );
		if ( $control->id ) {
			$label->setAttribute( 'for', $control->id );
		}
	}
	// Such as the ones that a script shows with a setting.
	$row->className = $old_row->className;
	return $row;
}

/**
 * Changes a row like the layout says.
 *
 * @param Element $row     The table row.
 * @param array   $changes What is different from the markup. See wp_get_admin_app_form_layout().
 */
function wp_admin_app_change_form_row( $row, $changes ) {
	$document = $row->ownerDocument;
	$control  = $row->querySelector( ':is(input, select, textarea):not([type="hidden"])' );
	$cell     = $row->querySelector( 'td' );
	$heading  = $row->querySelector( 'th' );
	$is_check = 'checkbox' === $control?->getAttribute( 'type' ) && 1 === count( $row->querySelectorAll( ':is(input, select, textarea):not([type="hidden"])' ) );

	$label = $is_check ? ( $control->closest( 'label' ) ?? $cell->querySelector( 'label' ) ) : ( $heading?->querySelector( 'label' ) ?? $heading );
	if ( $is_check && ! empty( $changes['control'] ) && $label ) {
		// The heading would say the same again.
		$control->classList->add( 'admin-app__toggle' );
		$label->prepend( $control );
		$label->classList->add( 'admin-app__toggle-label' );
		$cell?->classList->add( 'has-toggle' );
		$heading?->classList->add( 'screen-reader-text' );
	}
	if ( isset( $changes['label'] ) && $label ) {
		if ( $label->contains( $control ) ) {
			$label->replaceChildren( $control, ' ' . $changes['label'] );
		} else {
			$label->textContent = $changes['label'];
			$label->classList->remove( 'screen-reader-text' );
		}
	}
	if ( isset( $changes['description'] ) ) {
		$description = $cell->querySelector( '.description' );
		$old_label   = $is_check || ! $control?->id ? null : $cell->querySelector( "p > label[for=\"{$control->id}\"]" );
		if ( $old_label && ! $old_label->parentElement->contains( $control ) ) {
			// It is the old description. The heading takes its place.
			$old_label->parentElement->remove();
			$old_label->textContent = $heading->textContent;
			$heading->replaceChildren( $old_label );
		}
		if ( ! $description ) {
			$description            = $document->createElement( 'p' );
			$description->className = 'description';
			$cell->append( $description );
		}
		$description->textContent = html_entity_decode( $changes['description'], ENT_QUOTES, 'UTF-8' );
	}
	if ( isset( $changes['unit'] ) && $control ) {
		$unit              = $document->createElement( 'span' );
		$unit->className   = 'admin-app__unit';
		$unit->id          = $control->id . '-unit';
		$unit->textContent = $changes['unit'];
		$control->setAttribute( 'aria-describedby', trim( $control->getAttribute( 'aria-describedby' ) . ' ' . $unit->id ) );
		$control->after( ' ', $unit );
	}
	if ( isset( $changes['placeholder'] ) && $control ) {
		$control->setAttribute( 'placeholder', $changes['placeholder'] );
	}
	foreach ( $changes['options'] ?? array() as $value => $change ) {
		$text   = is_array( $change ) ? $change['label'] : $change;
		$option = $row->querySelector( sprintf( 'option[value="%s"]', $value ) );
		$radio  = $option ? null : $row->querySelector( sprintf( 'input[type="radio"][value="%s"]', $value ) );
		if ( $option ) {
			$option->textContent = $text;
		} elseif ( $radio?->closest( 'label' ) ) {
			$radio->closest( 'label' )->replaceChildren( $radio, ' ' . $text );
			if ( isset( $change['description'] ) ) {
				$description              = $document->createElement( 'p' );
				$description->className   = 'description';
				$description->id          = "admin-app-option-$value";
				$description->textContent = $change['description'];
				$radio->setAttribute( 'aria-describedby', $description->id );
				$radio->closest( 'label' )->after( $description );
			}
		}
	}
	$is_fixed = $control?->matches( 'input:is([type="text"], [type="email"], [type="url"]):is([disabled], [readonly])' );
	if ( $is_fixed && '' !== (string) $control->getAttribute( 'value' ) ) {
		// Nobody can change it here. The control stays for the scripts that read it.
		$value              = $document->createElement( 'p' );
		$value->className   = 'admin-app__value';
		$value->textContent = $control->getAttribute( 'value' );
		$control->setAttribute( 'hidden', '' );
		$control->after( $value );
	}
	if ( isset( $changes['visible_when'] ) ) {
		$row->setAttribute( 'data-visible-when', wp_json_encode( array( $changes['visible_when']['field'], $changes['visible_when']['value'] ) ) );
	}
}
