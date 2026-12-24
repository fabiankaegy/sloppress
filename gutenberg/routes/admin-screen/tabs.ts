import { getTabName } from './list-changes';
import type { Screen } from './types';

/**
 * Returns the tabs below the title: the views of a list, or the parts of a screen.
 *
 * @param screen      The data of the screen.
 * @param screen.tabs
 * @param counts      The number of items by the name of the tab, with changes that the server has not made yet.
 */
export function getNavigation(
	{ tabs }: Pick< Screen, 'tabs' >,
	counts?: Record< string, number | null | undefined >
) {
	return tabs.length > 1
		? {
				items: tabs.map( ( { label, href, count } ) => ( {
					label,
					href,
					count: counts?.[ getTabName( href ) ] ?? count,
				} ) ),
				currentHref: tabs.find( ( { isCurrent } ) => isCurrent )?.href,
			}
		: undefined;
}
