import type { Screen } from './types';

/**
 * Returns the tabs below the title: the views of a list, or the parts of a screen.
 *
 * @param screen      The data of the screen.
 * @param screen.tabs
 */
export function getNavigation( { tabs }: Pick< Screen, 'tabs' > ) {
	return tabs.length > 1
		? {
				items: tabs.map( ( { label, href, count } ) => ( {
					label,
					href,
					count,
				} ) ),
				currentHref: tabs.find( ( { isCurrent } ) => isCurrent )?.href,
			}
		: undefined;
}
