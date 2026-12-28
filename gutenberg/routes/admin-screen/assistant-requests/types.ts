import type { ConversationSummary } from '@wordpress/runs';
import type { ScreenData } from '@wordpress/routes-admin-app';

/** What `wp_admin_app_get_assistant_requests_screen()` returned. */
export interface AssistantRequestsData extends ScreenData {
	requests: ConversationSummary[];
	canAsk: boolean;
}
