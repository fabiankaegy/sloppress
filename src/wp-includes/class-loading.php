<?php
/**
 * Loads classes when something uses them.
 *
 * WordPress reads all of its files for each request. Most classes of this fork are only for the admin, for apps or for
 * long work, so a visitor needs none of them. A file with nothing but a class belongs here, and not in `wp-settings.php`.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * The files of the classes, from `wp-includes`.
 *
 * @since 7.3.0
 * @access private
 */
const _WP_CLASS_FILES = array(
	'WP_Abilities_Block_Catalog'         => '/abilities/class-wp-abilities-block-catalog.php',
	'WP_Abilities_Block_Markup'          => '/abilities/class-wp-abilities-block-markup.php',
	'WP_Abilities_Changes'               => '/abilities/class-wp-abilities-changes.php',
	'WP_Abilities_Content_Blocks'        => '/abilities/class-wp-abilities-content-blocks.php',
	'WP_Abilities_Content_Many'          => '/abilities/class-wp-abilities-content-many.php',
	'WP_Abilities_Content_Preview'       => '/abilities/class-wp-abilities-content-preview.php',
	'WP_Abilities_Design_Content'        => '/abilities/class-wp-abilities-design-content.php',
	'WP_Abilities_Many_Items'            => '/abilities/class-wp-abilities-many-items.php',
	'WP_Abilities_Media_Files'           => '/abilities/class-wp-abilities-media-files.php',
	'WP_Abilities_Pattern_Create'        => '/abilities/class-wp-abilities-pattern-create.php',
	'WP_Abilities_Styles'                => '/abilities/class-wp-abilities-styles.php',
	'WP_Abilities_Uses'                  => '/abilities/class-wp-abilities-uses.php',
	'WP_Ability_Approval'                => '/class-wp-ability-approval.php',
	'WP_Ability_Content_Check'           => '/class-wp-ability-content-check.php',
	'WP_Ability_Question'                => '/class-wp-ability-question.php',
	'WP_Access_Token_Guard'              => '/class-wp-access-token-guard.php',
	'WP_AI_Client_Decision'              => '/ai-client/class-wp-ai-client-decision.php',
	'WP_AI_Client_Decision_Builder'      => '/ai-client/class-wp-ai-client-decision-builder.php',
	'WP_AI_Client_Response_Stream'       => '/ai-client/adapters/class-wp-ai-client-response-stream.php',
	'WP_AI_Client_Run_Agent'             => '/ai-client/class-wp-ai-client-run-agent.php',
	'WP_AI_Client_Run_Answer'            => '/ai-client/class-wp-ai-client-run-answer.php',
	'WP_Bits_Processor'                  => '/class-wp-bits-processor.php',
	'WP_Block_Footnotes'                 => '/class-wp-block-footnotes.php',
	'WP_Block_Markup'                    => '/class-wp-block-markup.php',
	'WP_Block_Menu'                      => '/class-wp-block-menu.php',
	'WP_Block_Width'                     => '/class-wp-block-width.php',
	'WP_Change_Log'                      => '/class-wp-change-log.php',
	'WP_Classic_Menu'                    => '/class-wp-classic-menu.php',
	'WP_Connected_Apps'                  => '/class-wp-connected-apps.php',
	'WP_Content_Change_Question'         => '/abilities/class-wp-content-change-question.php',
	'WP_Editable_Menu'                   => '/class-wp-editable-menu.php',
	'WP_Login_Email_Code'                => '/class-wp-login-email-code.php',
	'WP_Login_Limit'                     => '/class-wp-login-limit.php',
	'WP_OAuth_Clients'                   => '/class-wp-oauth-clients.php',
	'WP_Pending_Login'                   => '/class-wp-pending-login.php',
	'WP_Public_Request'                  => '/class-wp-public-request.php',
	'WP_Removed_Html'                    => '/class-wp-removed-html.php',
	'WP_REST_Admin_Search_Controller'    => '/rest-api/endpoints/class-wp-rest-admin-search-controller.php',
	'WP_REST_Bits_Controller'            => '/rest-api/endpoints/class-wp-rest-bits-controller.php',
	'WP_REST_Notices_Controller'         => '/rest-api/endpoints/class-wp-rest-notices-controller.php',
	'WP_REST_Notifications_Controller'   => '/rest-api/endpoints/class-wp-rest-notifications-controller.php',
	'WP_REST_Runs_Controller'            => '/rest-api/endpoints/class-wp-rest-runs-controller.php',
	'WP_REST_Synced_Patterns_Controller' => '/rest-api/endpoints/class-wp-rest-synced-patterns-controller.php',
	'WP_Run'                             => '/runs/class-wp-run.php',
	'WP_Run_Host_Check'                  => '/runs/class-wp-run-host-check.php',
	'WP_Run_Owner'                       => '/runs/class-wp-run-owner.php',
	'WP_Run_Pause'                       => '/runs/class-wp-run-pause.php',
	'WP_Run_Record'                      => '/runs/class-wp-run-record.php',
	'WP_Run_Request'                     => '/runs/class-wp-run-request.php',
	'WP_Run_Store'                       => '/runs/class-wp-run-store.php',
	'WP_Run_Types_Registry'              => '/runs/class-wp-run-types-registry.php',
	'WP_Run_Worker'                      => '/runs/class-wp-run-worker.php',
	'WP_Unchanged_Global_Styles'         => '/class-wp-unchanged-global-styles.php',
	'WP_Uses_Finder'                     => '/class-wp-uses-finder.php',
	'WP_Uses_Index'                      => '/class-wp-uses-index.php',
	'WP_Viewport_Sizes'                  => '/class-wp-viewport-sizes.php',
);

spl_autoload_register(
	static function ( $class_name ) {
		if ( isset( _WP_CLASS_FILES[ $class_name ] ) ) {
			require ABSPATH . WPINC . _WP_CLASS_FILES[ $class_name ];
		}
	}
);
