import * as serverFunctions from './actions';
import { TemplatesScreen } from './templates-screen';
import type { TemplatesData } from './types';

/**
 * The lists of templates and template parts, at `themes.php?page=templates`. This part runs
 * on the server only.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_templates_screen()` returned.
 */
export function Templates( { screen }: { screen: TemplatesData } ) {
	return (
		<TemplatesScreen
			key={ screen.postType }
			screen={ screen }
			serverFunctions={ { ...serverFunctions } }
		/>
	);
}
