import type { ComponentType } from 'react';
import { Example } from './example/app';
import { Navigation } from './navigation/app';
import { Patterns } from './patterns/app';
import { SiteDrafts } from './site-drafts/app';
import { Styles } from './styles/app';
import { Templates } from './templates/app';

/**
 * The components of the screens that only exist in the app, by the slug that
 * `wp_register_admin_app_page()` gives them. They run on the server. See `README.md`.
 */
export const pages: Record< string, ComponentType< { screen: any } > > = {
	'admin-app-example': Example,
	navigation: Navigation,
	patterns: Patterns,
	'site-drafts': SiteDrafts,
	styles: Styles,
	templates: Templates,
};
