import type { ComponentType } from 'react';
import { AssistantRequestsScreen } from './assistant-requests/assistant-requests-screen';
import { ExampleScreen } from './example/example-screen';
import { SiteFactsScreen } from './site-facts/site-facts-screen';

/**
 * The components of the screens that only exist in the app, by the slug that
 * `wp_register_admin_app_page()` gives them. See `README.md`.
 */
export const pages: Record< string, ComponentType< { screen: any } > > = {
	'admin-app-example': ExampleScreen,
	assistant: AssistantRequestsScreen,
	'site-facts': SiteFactsScreen,
};
