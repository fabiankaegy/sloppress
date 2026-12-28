import type { ConversationSummary } from '@wordpress/runs';
import type { ScreenData } from '@wordpress/routes-admin-app';

/** A request in the list. */
export interface AssistantRequest extends ConversationSummary {
	/** How many suggestions wait for the person. */
	decide: number;
}

/** What `wp_admin_app_get_assistant_requests_screen()` returned. */
export interface AssistantRequestsData extends ScreenData {
	requests: AssistantRequest[];
	canAsk: boolean;
}
