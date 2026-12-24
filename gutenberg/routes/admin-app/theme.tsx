'use client';

import { ThemeProvider } from '@wordpress/theme';
import type { ReactNode } from 'react';
import { ADMIN_THEME_COLORS } from '../../packages/admin-ui/src/admin-theme-colors';

/**
 * The colors of the design system for an admin color scheme.
 *
 * PHP also renders it without content for the start of the page. See `wp_admin_app_print_theme()`.
 *
 * @param props
 * @param props.colorScheme The name of the admin color scheme.
 * @param props.children    The content.
 */
export function AdminTheme( {
	colorScheme,
	children,
}: {
	colorScheme: string;
	children?: ReactNode;
} ) {
	const { primary } = ( ADMIN_THEME_COLORS.get( colorScheme ) ??
		ADMIN_THEME_COLORS.get( 'modern' ) )!;
	return (
		<ThemeProvider isRoot color={ { primary } }>
			{ children }
		</ThemeProvider>
	);
}
