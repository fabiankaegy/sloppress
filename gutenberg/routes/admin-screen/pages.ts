import type { ComponentType } from 'react';
import { ConnectedAppsScreen } from './connected-apps/connected-apps-screen';
import { ExampleScreen } from './example/example-screen';
import { SiteFactsScreen } from './site-facts/site-facts-screen';
import { TwoFactorScreen } from './two-factor/two-factor-screen';

/**
 * The components of the screens that only exist in the app, by the slug that
 * `wp_register_admin_app_page()` gives them. See `README.md`.
 */
export const pages: Record< string, ComponentType< { screen: any } > > = {
	'admin-app-example': ExampleScreen,
	'connected-apps': ConnectedAppsScreen,
	'site-facts': SiteFactsScreen,
	'two-factor': TwoFactorScreen,
};
