import { addQueryArgs } from '@wordpress/url';

/**
 * Returns the address of the screen that has a part of the Site Editor now. The redirects of
 * `site-editor.php` lead to the same ones, see `wp_get_site_editor_replacement()`.
 *
 * @param page The page of the Site Editor. The extensible one keeps its own addresses.
 * @param args The arguments of the old address.
 */
export function getScreenURL(
	page: string,
	args: { p: string } & Record< string, string | undefined >
): string {
	if ( page !== 'site-editor.php' ) {
		return addQueryArgs( page, args );
	}
	const [ , type, id ] = args.p.match( /^\/([^/]+)(?:\/(.+))?$/ ) ?? [];
	if ( id ) {
		return addQueryArgs( 'post.php', {
			...( Number.isNaN( Number( id ) )
				? { post_type: type, template: id }
				: { post: id } ),
			action: 'edit',
		} );
	}
	if ( type === 'template' || args.postType === 'wp_template_part' ) {
		return addQueryArgs( 'themes.php', {
			page: 'templates',
			type: args.postType,
		} );
	}
	return addQueryArgs( 'themes.php', {
		page: type === 'pattern' ? 'patterns' : type,
		section: args.section,
	} );
}
