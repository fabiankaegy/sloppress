import type { PageData } from './page';

type Settings = Pick< PageData, 'basePath' | 'screens' >;

/** The query arguments that belong to the name of a screen. */
const NAME_ARGS = [ 'taxonomy', 'post_type' ];

/**
 * Returns the path that a link leads to, when it is one of the app's screens.
 *
 * @param link     The link.
 * @param settings The screens of the app.
 * @return The path, such as `/wp-admin/edit.php?post_type=page`, or undefined when
 *         the link leads elsewhere.
 */
export function getLinkedPath(
	link: HTMLAnchorElement,
	settings: Settings
): string | undefined {
	const { basePath } = settings;
	if (
		link.origin !== window.location.origin ||
		( link.target && link.target !== '_self' ) ||
		link.hasAttribute( 'download' ) ||
		! link.pathname.startsWith( `${ basePath }/` )
	) {
		return undefined;
	}
	const path = link.pathname + link.search;
	const names = Array.from( new URLSearchParams( link.search ).keys() );
	const args = getScreenArgs( path, settings );
	return args && names.every( ( name ) => args.includes( name ) )
		? path
		: undefined;
}

/**
 * Returns the query arguments that the screen of a path can have.
 *
 * @param path     The path.
 * @param settings The screens of the app.
 * @return The names of the arguments, or undefined for a screen that needs a page load.
 */
export function getScreenArgs(
	path: string,
	settings: Settings
): string[] | undefined {
	const screen = getScreen( path, settings );
	return (
		settings.screens[ screen ] ??
		( screen.includes( '?taxonomy=' )
			? settings.screens[ screen.split( '?' )[ 0 ] ]
			: undefined )
	);
}

/**
 * Returns the screen that a path is on, whatever it shows of it.
 *
 * @param path     The path, such as `/wp-admin/edit.php?post_type=page&paged=2`.
 * @param settings The screens of the app.
 * @return The screen, such as `/edit.php?post_type=page`.
 */
export function getScreen( path: string, settings: Settings ): string {
	const [ file, query ] = path.slice( settings.basePath.length ).split( '?' );
	const args = new URLSearchParams( query );
	const name = NAME_ARGS.map( ( key ) => [ key, args.get( key ) ] )
		.filter( ( [ , value ] ) => value && value !== 'post' )
		.map( ( [ key, value ] ) => `${ key }=${ value }` )
		.join( '&' );
	return name ? `${ file }?${ name }` : file;
}

/**
 * Marks the current screen in the admin menu, like `_wp_menu_output()` does when
 * WordPress renders the menu. The menu items stay in place, because scripts have
 * listeners on them.
 *
 * @param menu     The admin menu.
 * @param screen   The current screen.
 * @param settings The screens of the app.
 */
export function setCurrentMenuItem(
	menu: HTMLElement,
	screen: string,
	settings: Settings
) {
	const links = Array.from(
		menu.querySelectorAll< HTMLAnchorElement >( 'a[href]' )
	).filter(
		( link ) =>
			link.pathname.startsWith( `${ settings.basePath }/` ) &&
			link.pathname.slice( settings.basePath.length ) + link.search ===
				screen
	);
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
