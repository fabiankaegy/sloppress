import {
	getChoices,
	getCurrentChoice,
} from '../../../packages/editor/src/components/styles-screen/choices';
import { refreshStyles } from './actions';
import { StylesScreen } from './styles-screen';
import type { ChoiceKind, ChoicesData, ShownChoice, StylesData } from './types';

/**
 * The styles of the site, at `themes.php?page=styles`. This part runs on the server only.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_styles_screen()` returned.
 */
export function Styles( {
	screen: { choices, ...screen },
}: {
	screen: StylesData & { choices: ChoicesData };
} ) {
	const getList = ( kind: ChoiceKind ) => {
		const all = getChoices( kind, choices.variations, choices.base );
		return {
			current: getCurrentChoice( kind, all, choices.user ),
			choices: all.map( ( { title, swatches, fonts } ): ShownChoice => ( {
				title,
				swatches,
				fonts,
			} ) ),
		};
	};
	return (
		<StylesScreen
			screen={ screen }
			colors={ getList( 'colors' ) }
			fonts={ getList( 'fonts' ) }
			refreshStyles={ refreshStyles }
		/>
	);
}
