import { buildQueryString } from '@wordpress/url';
import { getAdminAppSettings, type AdminAppSettings } from './settings';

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
	const { basePath, screens, files } = settings;
	if (
		link.origin !== window.location.origin ||
		( link.target && link.target !== '_self' ) ||
		! link.pathname.startsWith( `${ basePath }/` )
	) {
		return undefined;
	}
	const path = link.pathname
		.slice( basePath.length )
		.replace( /^\/$/, '/index.php' );
	const screen = path + link.search;
	if ( screens.includes( screen ) ) {
		return screen;
	}

	// The document of a link loads before the click, so it must not do anything.
	const args = new URLSearchParams( link.search );
	const isAction =
		args.has( '_wpnonce' ) ||
		[ 'action', 'action2' ].some( ( name ) => {
			const action = args.get( name );
			return action && ! files[ path ]?.includes( action );
		} );
	// The editor of the other posts is a page of its own.
	const isOtherPost =
		path === '/post.php' && args.get( 'post_type' ) !== 'attachment';
	const isSamePage =
		link.hash &&
		link.href.split( '#' )[ 0 ] === window.location.href.split( '#' )[ 0 ];
	return files[ path ] && ! isAction && ! isOtherPost && ! isSamePage
		? getScreen( path + link.search )
		: undefined;
}

/**
 * Returns the screen of the app that a URL is on, whatever it shows of it.
 *
 * @param url The URL below the admin, such as `/edit.php?paged=2`.
 * @return The screen, such as `/edit.php?post_type=page`. For a file that renders
 *         everything on the server, it is the whole URL.
 */
export function getScreen( url: string ): string {
	const [ path, query ] = url.split( '#' )[ 0 ].split( '?' );
	if ( getAdminAppSettings()?.files[ path ] ) {
		// The server decides what each of its URLs shows.
		const args = Object.fromEntries( new URLSearchParams( query ) );
		const normalized = buildQueryString( args );
		return normalized ? `${ path }?${ normalized }` : path;
	}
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
	const appLinks = Array.from(
		menu.querySelectorAll< HTMLAnchorElement >( 'a[href]' ),
		( link ) => ( { link, linked: getLinkedScreen( link, settings ) } )
	);
	// The item of a list stays current when the list is filtered or sorted.
	const [ path, query ] = screen.split( '?' );
	const args = new URLSearchParams( query );
	const isPartOf = ( linked: string | undefined ) => {
		const [ linkedPath, linkedQuery ] = linked?.split( '?' ) ?? [];
		return (
			linkedPath === path &&
			Array.from( new URLSearchParams( linkedQuery ) ).every(
				( [ name, value ] ) => args.get( name ) === value
			)
		);
	};
	const current =
		appLinks.find( ( { linked } ) => linked === screen ) ??
		( settings.files[ path ]
			? appLinks.find( ( { linked } ) => isPartOf( linked ) )
			: undefined );
	const links = appLinks
		.filter( ( { linked } ) => linked && linked === current?.linked )
		.map( ( { link } ) => link );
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
