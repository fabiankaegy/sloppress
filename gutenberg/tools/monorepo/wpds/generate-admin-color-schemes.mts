#!/usr/bin/env node
/**
 * Prebuilds what `ThemeProvider` needs for the admin color schemes.
 *
 * It takes these colors instead of calculating them on every page. Neither
 * `@wordpress/theme` nor `@wordpress/admin-ui` knows the other one, so this is
 * not one of the scripts of the theme.
 *
 * Usage: npm run wpds:admin-color-schemes --workspace=@wordpress/monorepo-tools
 */

import { writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { buildAdminColorSchemes } from './admin-color-schemes.mts';

const { schemes, shadows } = buildAdminColorSchemes();

writeFileSync(
	fileURLToPath(
		new URL(
			'../../../packages/theme/src/color-ramps/lib/admin-color-schemes.ts',
			import.meta.url
		)
	),
	`import type { RampResult } from './types.ts';

/**
 * The ramps and the legacy variables for the primary colors of the admin color
 * schemes, on the default background.
 *
 * GENERATED FILE. Do not edit. Regenerate with:
 *
 *     npm run wpds:admin-color-schemes --workspace=@wordpress/monorepo-tools
 */
export const ADMIN_COLOR_SCHEMES: Record<
	string,
	{ ramp: RampResult; accent: [ string, string ][] }
> = ${ JSON.stringify( schemes ) };

/**
 * The shadows on the default background.
 */
export const DEFAULT_SHADOWS: [ string, string ][] = ${ JSON.stringify(
		shadows
	) };
`
);
