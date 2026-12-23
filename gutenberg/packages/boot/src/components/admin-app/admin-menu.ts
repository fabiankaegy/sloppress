import type { AdminAppSettings } from './settings';

/**
 * Returns the screen of the app that a link leads to.
 *
 * @param link     The link.
 * @param settings The settings of the app.
 * @return The screen, such as `/edit.php?post_type=page`, or undefined when the
 *         link leads elsewhere.
 */
export function getLinkedScreen(
	link: HTMLAnchorElement,
	settings: AdminAppSettings
): string | undefined {
	const { basePath, screens } = settings;
	if (
		link.origin !== window.location.origin ||
		( link.target && link.target !== '_self' ) ||
		! link.pathname.startsWith( `${ basePath }/` )
	) {
		return undefined;
	}
	const screen = link.pathname.slice( basePath.length ) + link.search;
	return screens.includes( screen ) ? screen : undefined;
}

/**
 * Returns the screen of the app that a URL is on, whatever it shows of it.
 *
 * @param url The URL below the admin, such as `/edit.php?paged=2`.
 * @return The screen, such as `/edit.php?post_type=page`.
 */
export function getScreen( url: string ): string {
	const [ path, query ] = url.split( '?' );
	const postType = new URLSearchParams( query ).get( 'post_type' );
	return postType && postType !== 'post'
		? `${ path }?post_type=${ postType }`
		: path;
}

/**
 * Marks the current screen in the admin menu, like `_wp_menu_output()` does when
 * WordPress renders the menu. The menu items stay in place, because scripts have
 * listeners on them.
 *
 * @param menu     The admin menu.
 * @param screen   The current screen.
 * @param settings The settings of the app.
 */
export function setCurrentMenuItem(
	menu: HTMLElement,
	screen: string,
	settings: AdminAppSettings
) {
	const links = Array.from(
		menu.querySelectorAll< HTMLAnchorElement >( 'a[href]' )
	).filter( ( link ) => getLinkedScreen( link, settings ) === screen );
	const topItem = links[ 0 ]?.closest( 'li.menu-top' );
	if ( ! topItem ) {
		return;
	}

	menu.querySelectorAll( '.current' ).forEach( ( element ) => {
		element.classList.remove( 'current' );
		element.removeAttribute( 'aria-current' );
	} );

	menu.querySelectorAll( 'li.menu-top' ).forEach( ( item ) => {
		const isCurrent = item === topItem;
		const hasSubmenu = item.classList.contains( 'wp-has-submenu' );
		const link = item.querySelector( ':scope > a' );
		for ( const element of [ item, link ] ) {
			element?.classList.toggle(
				'wp-has-current-submenu',
				isCurrent && hasSubmenu
			);
			element?.classList.toggle(
				'wp-menu-open',
				isCurrent && hasSubmenu
			);
			element?.classList.toggle( 'wp-not-current-submenu', ! isCurrent );
		}
		item.classList.remove( 'opensub' );
		if ( isCurrent && ! hasSubmenu ) {
			item.classList.add( 'current' );
			link?.classList.add( 'current' );
			link?.setAttribute( 'aria-current', 'page' );
		}
	} );

	const subLink = links.find( ( link ) => link.closest( '.wp-submenu' ) );
	subLink?.classList.add( 'current' );
	subLink?.setAttribute( 'aria-current', 'page' );
	subLink?.parentElement?.classList.add( 'current' );
}
