import { refreshStyles } from './actions';
import { StylesScreen } from './styles-screen';
import type { StylesData } from './types';

/**
 * The styles of the site, at `themes.php?page=styles`. This part runs on the server only.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_styles_screen()` returned.
 */
export function Styles( { screen }: { screen: StylesData } ) {
	return <StylesScreen screen={ screen } refreshStyles={ refreshStyles } />;
}
