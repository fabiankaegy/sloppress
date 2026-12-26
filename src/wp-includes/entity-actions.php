<?php
/**
 * Entity actions API.
 *
 * An action definition is the serializable subset of the DataViews Action
 * API: every property that is plain data (`id`, `label`, `isPrimary`,
 * `supportsBulk`, `context`, `modalHeader`, …). Properties that are
 * JavaScript callbacks, components, or elements (`callback`, `RenderModal`,
 * `isEligible`, `icon`, a `label` that depends on the items, …) cannot be
 * declared here. They are provided by a script module registered for the
 * entity along with its actions: its default export maps action ids to the
 * properties of each action that are JavaScript. An entity can have several
 * modules. Each module applies to the actions it was registered with, see
 * {@see wp_get_registered_entity_action_modules()}.
 *
 * Actions are registered on the `wp_entity_actions_api_init` action, and only there,
 * with {@see wp_register_entity_actions()} and {@see wp_unregister_entity_actions()}. The
 * other functions read the registry. WordPress core registers its own
 * actions the same way, from packages/core-actions.
 *
 * @package WordPress
 * @subpackage Entity Actions
 * @since 7.2.0
 */

/**
 * Registers actions for an entity, see
 * {@see WP_Entity_Actions_Registry::register()}.
 *
 * It only runs on the `wp_entity_actions_api_init` action.
 *
 * @since 7.2.0
 *
 * @param string      $origin        Who registers the actions: `core`, or
 *                                   the slug of the plugin or theme.
 * @param string      $kind          The entity kind (e.g. `postType`).
 * @param string      $name          The entity name (e.g. `page`).
 * @param array[]     $actions {
 *     The list of action definitions, each with an `id`. Next to the properties
 *     of DataViews:
 *
 *     @type callable $permission_callback Optional. Returns whether the current user can use the
 *                                         action. Otherwise, the browser does not get it. What the
 *                                         action does on the server has to check it again.
 *     @type string   $href                Optional. Only with the context `page-header`: the action
 *                                         is a link, and needs no script. An address of the web, or a
 *                                         file of the admin such as `tools.php?page=acme`.
 *     @type string   $icon                Optional. Only with the context `page-header`: the name of
 *                                         an icon, see wp_get_icon().
 * }
 * @param string|null $script_module The id of the script module providing
 *                                   the JavaScript parts of the actions, if any.
 * @return string[] The ids of the actions registered, in the order of the
 *                  call. Empty when none is.
 */
function wp_register_entity_actions( $origin, $kind, $name, $actions, $script_module = null ) {
	return WP_Entity_Actions_Registry::get_instance()->register( $origin, $kind, $name, $actions, $script_module );
}

/**
 * Unregisters actions of an entity, see
 * {@see WP_Entity_Actions_Registry::unregister()}.
 *
 * It only runs on the `wp_entity_actions_api_init` action.
 *
 * @since 7.2.0
 *
 * @param string        $kind The entity kind (e.g. `postType`).
 * @param string        $name The entity name (e.g. `page`).
 * @param string[]|null $ids  The ids of the actions to unregister. Default
 *                            null, every action of the entity.
 * @return array[] The list of the definitions unregistered, in
 *                 registration order. Empty when none is.
 */
function wp_unregister_entity_actions( $kind, $name, $ids = null ) {
	return WP_Entity_Actions_Registry::get_instance()->unregister( $kind, $name, $ids );
}

/**
 * Registers actions for the header of a screen of the admin.
 *
 * It is wp_register_entity_actions() for a screen: the actions are in the same
 * registry, and have the same format and the same script modules. They are always
 * for the header (`page-header`), in its menu. With `isPrimary`, an action is a button
 * next to it.
 *
 * It only runs on the `wp_entity_actions_api_init` action.
 *
 * @since 7.3.0
 *
 * @param string      $origin        Who registers the actions: the slug of the plugin or theme.
 * @param string      $screen_id     The ID of the screen, see WP_Screen (e.g. `edit-comments`).
 * @param array[]     $actions       The list of action definitions, see wp_register_entity_actions().
 * @param string|null $script_module The id of the script module providing the JavaScript parts of
 *                                   the actions. One that has an `href` needs none.
 * @return string[] The ids of the actions registered, in the order of the
 *                  call. Empty when none is.
 */
function wp_register_screen_actions( $origin, $screen_id, $actions, $script_module = null ) {
	if ( is_array( $actions ) ) {
		$actions = array_map( static fn( $action ) => is_array( $action ) ? array( 'context' => 'page-header' ) + $action : $action, $actions );
	}
	return wp_register_entity_actions( $origin, 'screen', $screen_id, $actions, $script_module );
}

/**
 * Unregisters actions for the header of a screen, see wp_unregister_entity_actions().
 *
 * @since 7.3.0
 *
 * @param string        $screen_id The ID of the screen (e.g. `edit-comments`).
 * @param string[]|null $ids       The ids of the actions to unregister. Default null, every
 *                                 action of the screen.
 * @return array[] The list of the definitions unregistered, in registration order. Empty when none is.
 */
function wp_unregister_screen_actions( $screen_id, $ids = null ) {
	return wp_unregister_entity_actions( 'screen', $screen_id, $ids );
}

/**
 * Returns the actions registered for the given entity that the current user can use, as
 * the browser gets them.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $kind The entity kind (e.g. `postType`).
 * @param string $name The entity name (e.g. `page`).
 * @return array[] The list of action definitions, without their `permission_callback`, and
 *                 with a safe `href`.
 */
function _wp_get_allowed_entity_actions( $kind, $name ) {
	$allowed = array();
	foreach ( wp_get_registered_entity_actions( $kind, $name ) as $action ) {
		if ( array_key_exists( 'permission_callback', $action ) ) {
			try {
				$is_allowed = is_callable( $action['permission_callback'] ) ? call_user_func( $action['permission_callback'] ) : false;
			} catch ( Throwable $error ) {
				// One plugin does not break the screen.
				error_log( (string) $error );
				$is_allowed = false;
			}
			if ( ! $is_allowed || is_wp_error( $is_allowed ) ) {
				continue;
			}
			unset( $action['permission_callback'] );
		}
		if ( array_key_exists( 'href', $action ) ) {
			$action['href'] = is_string( $action['href'] ) ? sanitize_url( $action['href'], array( 'http', 'https' ) ) : '';
		}
		$allowed[] = $action;
	}
	return $allowed;
}

/**
 * Returns the actions registered for the given entity.
 *
 * @since 7.2.0
 *
 * @param string $kind The entity kind (e.g. `postType`).
 * @param string $name The entity name (e.g. `page`).
 * @return array[] The list of registered action definitions, in
 *                 registration order. Empty until the `init` action has
 *                 completed: a read before then is refused.
 */
function wp_get_registered_entity_actions( $kind, $name ) {
	return WP_Entity_Actions_Registry::get_instance()->get_registered( $kind, $name );
}

/**
 * Returns the script modules registered for the given entity.
 *
 * @since 7.2.0
 *
 * @param string $kind The entity kind (e.g. `postType`).
 * @param string $name The entity name (e.g. `page`).
 * @return array[] {
 *     The script modules, in registration order. Empty until the `init`
 *     action has completed: a read before then is refused.
 *
 *     @type array ...$0 {
 *         @type string   $id      The id of the script module.
 *         @type string[] $actions The ids of the actions the module applies
 *                                 to, in registration order.
 *     }
 * }
 */
function wp_get_registered_entity_action_modules( $kind, $name ) {
	return WP_Entity_Actions_Registry::get_instance()->get_registered_action_modules( $kind, $name );
}

/**
 * Returns the ids of all script modules registered for any entity.
 *
 * @since 7.2.0
 *
 * @return array<string, array<string, string[]>> The lists of module ids,
 *                                                keyed by kind, then by
 *                                                name. Empty until the
 *                                                `init` action has
 *                                                completed: a read before
 *                                                then is refused.
 */
function wp_get_all_registered_entity_action_modules() {
	return WP_Entity_Actions_Registry::get_instance()->get_all_registered_action_modules();
}

/**
 * Declares the script modules of the entity actions as dependencies of the
 * editor script, see _wp_add_entity_modules_to_editor_script().
 *
 * The actions are loaded by `usePostActions()` of the editor script, so every
 * screen showing them loads it.
 *
 * The `admin_footer` action passes it no argument, so the global registry is
 * used. In other scenarios (tests), the scripts are given directly.
 *
 * @since 7.2.0
 * @access private
 *
 * @param WP_Scripts|null $scripts The scripts registry. Defaults to the global one.
 */
function _wp_add_entity_action_modules_to_editor_script( $scripts = null ) {
	// The ones of screens are for the header of the admin, see wp_register_screen_actions().
	_wp_add_entity_modules_to_editor_script( $scripts, static fn() => array_diff_key( wp_get_all_registered_entity_action_modules(), array( 'screen' => true ) ) );
}

/**
 * Preloads the actions of the post types the editors list.
 *
 * The editors read them from the `/wp/v2/entity-actions` route as they load,
 * see `useEntityActions()` in
 * packages/editor/src/dataviews/entity-actions-loader.ts in Gutenberg. The
 * post editor reads those of the edited post in its actions menu. The site
 * editor reads those of the edited post, if any, and of the post types of the
 * screen it opens on, whose lists show the actions of their items. A path must
 * match the request of the `getEntityActionsConfig` core data resolver, see
 * packages/core-data/src/resolvers.js in Gutenberg.
 *
 * @since 7.2.0
 * @access private
 *
 * @param mixed $paths   REST API paths to preload.
 * @param mixed $context Optional. Block editor context. Default null.
 * @return mixed Filtered preload paths. See _wp_add_entity_preload_paths().
 */
function _wp_preload_entity_actions( $paths, $context = null ) {
	return _wp_add_entity_preload_paths( $paths, $context, '/wp/v2/entity-actions' );
}
