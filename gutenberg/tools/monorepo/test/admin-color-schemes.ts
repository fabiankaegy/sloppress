/**
 * Checks that the prebuilt colors of the admin color schemes are what
 * calculating them gives. `ThemeProvider` uses them instead.
 *
 * When this fails, run `npm run wpds:admin-color-schemes
 * --workspace=@wordpress/monorepo-tools`.
 */

import { expect, it } from 'vitest';
import {
	ADMIN_COLOR_SCHEMES,
	DEFAULT_SHADOWS,
} from '../../../packages/theme/src/color-ramps/lib/admin-color-schemes.ts';
import { buildAdminColorSchemes } from '../wpds/admin-color-schemes.mts';

it( 'has the colors of every admin color scheme', () => {
	const { schemes, shadows } = buildAdminColorSchemes();

	expect( ADMIN_COLOR_SCHEMES ).toEqual( schemes );
	expect( DEFAULT_SHADOWS ).toEqual( shadows );
} );
