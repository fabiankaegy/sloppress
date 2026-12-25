import { NavigationScreen } from './navigation-screen';
import type { NavigationData } from './types';

/**
 * The site menu, at `themes.php?page=navigation`.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_navigation_screen()` returned.
 */
export function Navigation( { screen }: { screen: NavigationData } ) {
	// Another menu starts from the beginning, with a preview of its own.
	return <NavigationScreen key={ screen.key } screen={ screen } />;
}
