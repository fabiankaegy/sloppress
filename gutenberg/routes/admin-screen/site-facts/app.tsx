import * as serverFunctions from './actions';
import { SiteFacts } from './site-facts';
import type { SiteFactsData } from './types';

/**
 * The Site Facts screen. It renders in PHP, with all facts in the HTML.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function SiteFactsScreen( { screen }: { screen: SiteFactsData } ) {
	return (
		<SiteFacts
			screen={ screen }
			serverFunctions={ { ...serverFunctions } }
		/>
	);
}
