import { callFunction } from '@wordpress/routes-admin-app';

/*
 * The functions of PHP for the fonts. They are in `wp-admin/includes/admin-app-fonts.php`.
 */

/**
 * Sets which styles of fonts the site uses.
 *
 * @param changes The keys of the styles, by the ID of the font.
 */
export const saveFonts = ( changes: Record< string, string[] > ) =>
	callFunction< void >( 'fonts/save', changes );

export const deleteFont = ( id: string ) =>
	callFunction< void >( 'fonts/delete', id );

export const allowCollection = ( slug: string, isAllowed: boolean ) =>
	callFunction< void >( 'fonts/allow-collection', slug, isAllowed );
