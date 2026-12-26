<?php
/**
 * Admin app: the actions of plugins in the header of a screen.
 *
 * They are registered with wp_register_screen_actions(), or for the screen that lists a post type, with
 * wp_register_entity_actions() and the context `page-header`. The app draws them in `plugin-actions.ts` in
 * `gutenberg/routes/admin-app/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns the actions of plugins for the header of the current screen, which the current user can use.
 *
 * @param string $post_type Optional. The post type that the screen lists. Default is the one of a list of posts.
 * @return array[] The actions. See `PluginAction` in `gutenberg/routes/admin-app/plugin-actions.ts`.
 */
function wp_admin_app_get_header_actions( $post_type = '' ) {
	$screen = get_current_screen();
	if ( ! $post_type && 'edit' === $screen?->base ) {
		$post_type = $screen->post_type;
	}
	$actions = array();
	foreach ( array_filter(
		array(
			'postType' => $post_type,
			'screen'   => $screen?->id,
		)
	) as $kind => $name ) {
		$registered = wp_list_filter( _wp_get_allowed_entity_actions( $kind, $name ), array( 'context' => 'page-header' ) );
		$modules    = wp_get_registered_entity_action_modules( $kind, $name );
		foreach ( $registered as $action ) {
			$ids = array_column( array_filter( $modules, static fn( $module ) => in_array( $action['id'], $module['actions'], true ) ), 'id' );
			// One with an address that is not allowed shows nowhere.
			if ( isset( $action['href'] ) ? '' !== $action['href'] : $ids ) {
				$actions[] = array_filter(
					array(
						'id'        => $action['id'],
						'label'     => (string) ( $action['label'] ?? $action['id'] ),
						'icon'      => is_string( $action['icon'] ?? null ) ? wp_get_icon( $action['icon'] ) : '',
						'href'      => $action['href'] ?? '',
						'isPrimary' => ! empty( $action['isPrimary'] ),
						'disabled'  => ! empty( $action['disabled'] ),
						'modules'   => isset( $action['href'] ) ? array() : $ids,
					)
				) + array_intersect_key( $action, array_flip( array( 'modalHeader', 'hideModalHeader', 'modalSize', 'modalFocusOnMount' ) ) );
			}
		}
	}
	return $actions;
}

/**
 * Prepares the script modules for the actions of all screens.
 *
 * The import map of the page can not change when another screen opens, so it has all of them. A module only loads
 * when someone uses an action.
 */
function wp_admin_app_enqueue_header_actions() {
	$ids = array();
	foreach ( wp_get_all_registered_entity_action_modules()['screen'] ?? array() as $name => $modules ) {
		$allowed = array_column( _wp_get_allowed_entity_actions( 'screen', $name ), 'id' );
		foreach ( wp_get_registered_entity_action_modules( 'screen', $name ) as $module ) {
			if ( array_intersect( $module['actions'], $allowed ) ) {
				$ids[] = $module['id'];
			}
		}
	}
	if ( $ids ) {
		wp_register_script( 'wp-admin-app-header-actions', false );
		wp_script_add_data( 'wp-admin-app-header-actions', 'module_dependencies', array_values( array_unique( $ids ) ) );
		wp_enqueue_script( 'wp-admin-app-header-actions' );
	}
	if ( array_filter( array_column( wp_admin_app_get_header_actions(), 'modules' ) ) ) {
		// What an action gets, and its dialog.
		wp_enqueue_script( 'wp-core-data' );
		wp_enqueue_script( 'wp-notices' );
		wp_enqueue_script( 'wp-components' );
	}
}
