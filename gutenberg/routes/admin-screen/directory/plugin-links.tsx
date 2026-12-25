import { Bundle, type AdminScreenState } from '@wordpress/routes-admin-app';
import { useEffect, useState } from '@wordpress/element';

/**
 * Returns the plugin that a link shows the details of.
 *
 * @param link The link.
 */
export function getLinkedPlugin( link: HTMLAnchorElement ) {
	const { origin, pathname, searchParams } = new URL( link.href );
	const slug = searchParams.get( 'plugin' );
	return origin === window.location.origin &&
		pathname.endsWith( '/plugin-install.php' ) &&
		searchParams.get( 'tab' ) === 'plugin-information' &&
		slug
		? { slug, section: searchParams.get( 'section' ) ?? undefined }
		: undefined;
}

/**
 * Opens the details of a plugin next to the screen, for all links to them, also in the markup of
 * WordPress and of plugins. Their scripts would open the classic page in a frame.
 *
 * @param props
 * @param props.admin What `useAdminScreen()` returned.
 */
export function PluginLinks( { admin }: { admin: AdminScreenState } ) {
	const [ plugin, setPlugin ] =
		useState< ReturnType< typeof getLinkedPlugin > >();
	useEffect( () => {
		const onClick = ( event: MouseEvent ) => {
			const link = (
				event.target as Element | null
			 )?.closest?.< HTMLAnchorElement >(
				'a[href*="plugin-information"]'
			);
			const linked = link && getLinkedPlugin( link );
			if (
				! linked ||
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey
			) {
				return;
			}
			event.preventDefault();
			event.stopPropagation();
			setPlugin( linked );
		};
		// Before the scripts of WordPress and of plugins.
		document.addEventListener( 'click', onClick, true );
		return () => document.removeEventListener( 'click', onClick, true );
	}, [] );

	if ( ! plugin ) {
		return null;
	}

	return (
		<Bundle
			name="plugin-details"
			props={ {
				slug: plugin.slug,
				section: plugin.section,
				admin,
				onClose: () => setPlugin( undefined ),
			} }
		/>
	);
}
