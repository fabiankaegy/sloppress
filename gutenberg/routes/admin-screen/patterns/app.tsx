import * as serverFunctions from './actions';
import { getPatterns } from './items';
import { PatternsScreen } from './patterns-screen';
import type { PatternItem, PatternsData } from './types';

/**
 * All patterns of the site, at `themes.php?page=patterns`. This part runs on the server only.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_patterns_screen()` returned.
 */
export function Patterns( {
	screen,
}: {
	screen: Omit< PatternsData, 'items' > & { items: PatternItem[] };
} ) {
	return (
		<PatternsScreen
			key={ screen.search.group ?? '' }
			screen={ { ...screen, items: getPatterns( screen.items ) } }
			serverFunctions={ { ...serverFunctions } }
		/>
	);
}
