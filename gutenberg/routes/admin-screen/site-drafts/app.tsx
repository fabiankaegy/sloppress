import { runAction } from './actions';
import { SiteDraftsScreen } from './site-drafts-screen';
import type { SiteDraftsData } from './types';

/**
 * The site drafts, at `index.php?page=site-drafts`. This part runs on the server only.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_site_drafts_screen()` returned.
 */
export function SiteDrafts( { screen }: { screen: SiteDraftsData } ) {
	return <SiteDraftsScreen screen={ screen } runAction={ runAction } />;
}
