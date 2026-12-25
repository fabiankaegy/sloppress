import { useMemo } from '@wordpress/element';
import { getPatterns } from './items';
import { PatternsScreen } from './patterns-screen';
import type { PatternItem, PatternsData } from './types';

/**
 * All patterns of the site, at `themes.php?page=patterns`.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_patterns_screen()` returned.
 */
export function Patterns( {
	screen,
}: {
	screen: Omit< PatternsData, 'items' > & { items: PatternItem[] };
} ) {
	const data = useMemo(
		() => ( { ...screen, items: getPatterns( screen.items ) } ),
		[ screen ]
	);
	return <PatternsScreen key={ screen.search.group ?? '' } screen={ data } />;
}
