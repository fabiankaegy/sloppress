<?php
/**
 * Administration API: The logo of the site in the general settings
 *
 * It is the setting of the Site Logo block, `site_logo`, which stays the same as the
 * `custom_logo` of the theme. `src/wp-includes/blocks/site-logo.php` keeps both in sync.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Prints the row with the logo, in the form of the general settings.
 *
 * Only themes with a place for a logo have it: block themes, and those with `custom-logo`.
 */
function wp_site_logo_setting_row() {
	if ( ! current_user_can( 'upload_files' ) || ( ! wp_is_block_theme() && ! current_theme_supports( 'custom-logo' ) ) ) {
		return;
	}
	wp_enqueue_image_chooser();
	wp_enqueue_script( 'site-logo' );

	// A classic theme can have a logo without the option of the block.
	$logo_id = (int) get_theme_mod( 'custom_logo' );
	$url     = $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium_large' ) : '';
	$labels  = array(
		'choose' => __( 'Choose a site logo' ),
		'change' => __( 'Change site logo' ),
	);

	// Many logos are only visible on the background that they are made for.
	$background = wp_is_block_theme() ? wp_get_site_logo_background() : '#' . ltrim( (string) get_background_color(), '#' );
	?>
<tr class="hide-if-no-js site-logo-section">
<th scope="row"><?php _e( 'Site Logo' ); ?></th>
<td>
	<div id="site-logo-preview" class="site-logo-preview<?php echo $url ? '' : ' hidden'; ?>" style="<?php echo esc_attr( is_string( $background ) ? safecss_filter_attr( "background-color: $background" ) : '' ); ?>">
		<img src="<?php echo esc_url( $url ); ?>" alt="<?php esc_attr_e( 'The current logo' ); ?>" style="display: block; max-width: 100%; max-height: 96px" />
	</div>
	<input type="hidden" name="site_logo" id="site_logo" value="<?php echo $logo_id ? $logo_id : ''; ?>" />
	<div class="site-icon-action-buttons">
		<button type="button" id="choose-site-logo" class="button" data-choose="<?php echo esc_attr( $labels['choose'] ); ?>" data-change="<?php echo esc_attr( $labels['change'] ); ?>" data-select="<?php esc_attr_e( 'Set as Site Logo' ); ?>">
			<?php echo esc_html( $labels[ $url ? 'change' : 'choose' ] ); ?>
		</button>
		<button type="button" id="remove-site-logo" class="button button-secondary reset remove-site-icon<?php echo $url ? '' : ' hidden'; ?>">
			<?php _e( 'Remove site logo' ); ?>
		</button>
	</div>
	<p class="description"><?php _e( 'Your theme shows it where it has a place for a logo, such as the header. It is not cropped.' ); ?></p>
</td>
</tr>
	<?php
}

/**
 * Returns the background color of the site.
 *
 * It is the same as in wp_get_global_styles(), which reads the styles of all blocks for it. In nearly
 * all themes, this one color is a preset of the theme, or a color that the user picked.
 *
 * @return mixed The color.
 */
function wp_get_site_logo_background() {
	$names = array( 'default', 'blocks', 'theme', 'user' );
	if ( ! is_child_theme() && ! array_any( $names, static fn ( $name ) => has_filter( "wp_theme_json_data_$name" ) ) ) {
		$post  = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$user  = json_decode( $post['post_content'] ?? '', true );
		$user  = ! empty( $user['isGlobalStylesUserThemeJSON'] ) ? $user : array();
		$theme = wp_json_file_decode( get_theme_file_path( 'theme.json' ), array( 'associative' => true ) );
		$color = $user['styles']['color']['background'] ?? $theme['styles']['color']['background'] ?? null;
		// Without changes of the user, or with one that is only another preset of the theme.
		if ( is_string( $color ) && empty( $user['settings'] ) && preg_match( '/^var(?:\(--wp--preset--color--|:preset\|color\|)([\w-]+)\)?$/', $color, $matches ) ) {
			$color = array_column( $theme['settings']['color']['palette'] ?? array(), 'color', 'slug' )[ $matches[1] ] ?? null;
		}
		if ( is_string( $color ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $color ) ) {
			return $color;
		}
	}
	return wp_get_global_styles( array( 'color', 'background' ), array( 'transforms' => array( 'resolve-variables' ) ) );
}

/**
 * Saves the logo that the form of the general settings sent.
 *
 * It is not in the list of options in `options.php`, because WordPress empties those that a
 * form does not have, and the form only has a logo when the theme does. `options.php` has
 * checked the nonce and the user.
 */
function wp_save_site_logo_setting() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- `options.php` checks it.
	$value = $_POST['site_logo'] ?? null;
	if ( ! is_string( $value ) ) {
		return;
	}
	$logo_id = absint( $value );
	if ( (int) get_theme_mod( 'custom_logo' ) === $logo_id ) {
		return;
	}
	if ( ! $logo_id ) {
		delete_option( 'site_logo' );
		remove_theme_mod( 'custom_logo' );
	} elseif ( wp_attachment_is( 'image', $logo_id ) ) {
		update_option( 'site_logo', $logo_id );
	} else {
		add_settings_error( 'general', 'invalid_site_logo', __( 'The logo has to be an image.' ) );
	}
}
