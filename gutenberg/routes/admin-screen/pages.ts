import type { ComponentType } from 'react';
import { Connectors } from './connectors/app';
import { Example } from './example/app';
import { Fonts } from './fonts/app';
import { Navigation } from './navigation/app';
import { Patterns } from './patterns/app';
import { Styles } from './styles/app';
import { Templates } from './templates/app';

/**
 * The components of the screens that only exist in the app, by the slug that
 * `wp_register_admin_app_page()` gives them. They run on the server. See `README.md`.
 */
export const pages: Record< string, ComponentType< { screen: any } > > = {
	'admin-app-example': Example,
	connectors: Connectors,
	fonts: Fonts,
	navigation: Navigation,
	patterns: Patterns,
	styles: Styles,
	templates: Templates,
};
