import {
	createPage,
	deleteMenu,
	findItems,
	getItemFields,
	getPageItems,
	saveMenu,
} from './actions';
import { NavigationScreen } from './navigation-screen';
import type { NavigationData } from './types';

/**
 * The site menu, at `themes.php?page=navigation`. This part runs on the server only.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_navigation_screen()` returned.
 */
export function Navigation( { screen }: { screen: NavigationData } ) {
	return (
		<NavigationScreen
			// Another menu starts from the beginning, with a preview of its own.
			key={ screen.key }
			screen={ screen }
			serverFunctions={ {
				createPage,
				deleteMenu,
				findItems,
				getItemFields,
				getPageItems,
				saveMenu,
			} }
		/>
	);
}
