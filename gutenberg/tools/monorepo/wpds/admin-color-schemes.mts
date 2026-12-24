/**
 * Calculates what `ThemeProvider` needs for the admin color schemes.
 */

import {
	buildAccentRamp,
	buildBgRamp,
	DEFAULT_SEED_COLORS,
} from '../../../packages/theme/src/color-ramps/index.ts';
import { shadowTokensCSS } from '../../../packages/theme/src/shadow.ts';
import { legacyAccentCSS } from '../../../packages/theme/src/use-theme-provider-styles.ts';
import { ADMIN_THEME_COLORS } from '../../../packages/admin-ui/src/admin-theme-colors/index.ts';

export function buildAdminColorSchemes() {
	const bgRamp = buildBgRamp( DEFAULT_SEED_COLORS.background );
	return {
		schemes: Object.fromEntries(
			[ ...ADMIN_THEME_COLORS.values() ].map( ( { primary } ) => {
				const ramp = buildAccentRamp( 'primary', primary, bgRamp );
				return [
					primary,
					// The color of text on the brand fill is `fgFill` of the ramp.
					{
						ramp,
						accent: legacyAccentCSS( primary, ramp.ramp.fgFill ),
					},
				];
			} )
		),
		shadows: shadowTokensCSS( bgRamp.ramp.surface2 ),
	};
}
