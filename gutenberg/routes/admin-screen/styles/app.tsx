import { useMemo } from '@wordpress/element';
import {
	getChoices,
	getCurrentChoice,
} from '../../../packages/editor/src/components/styles-screen/choices';
import { StylesScreen } from './styles-screen';
import type { ChoiceKind, ChoicesData, StylesData } from './types';

function useChoices( kind: ChoiceKind, data: ChoicesData ) {
	return useMemo( () => {
		const choices = getChoices( kind, data.variations, data.base );
		return {
			current: getCurrentChoice( kind, choices, data.user ),
			choices,
		};
	}, [ kind, data ] );
}

/**
 * The styles of the site, at `themes.php?page=styles`.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_styles_screen()` returned.
 */
export function Styles( {
	screen,
}: {
	screen: StylesData & { choices: ChoicesData };
} ) {
	return (
		<StylesScreen
			screen={ screen }
			colors={ useChoices( 'colors', screen.choices ) }
			fonts={ useChoices( 'fonts', screen.choices ) }
		/>
	);
}
