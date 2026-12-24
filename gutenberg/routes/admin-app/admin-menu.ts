import type { PageData } from './page';

type Settings = Pick< PageData, 'basePath' | 'screens' >;

/** The query arguments that belong to the name of a screen. */
const NAME_ARGS = [ 'taxonomy', 'post_type', 'page' ];

/**
 * The query arguments of WordPress that only say what to show. Some plugins change
 * something when a link with an argument of their own opens.
 */
const SAFE_ARGS = [
	...NAME_ARGS,
	'action',
	'attachment-filter',
	'author',
	'browse',
	'c',
	'cat_id',
	'comment_status',
	'comment_type',
	'features',
	'file',
	'from',
	'gutenberg',
	'id',
	'item',
	'link_id',
	'm',
	'menu',
	'order',
	'orderby',
	'p',
	'paged',
	'plugin_status',
	'post',
	'post_mime_type',
	'post_status',
	'revision',
	'role',
	's',
	'search',
	'status',
	'tab',
	'tag_ID',
	'theme',
	'theme_status',
	'to',
	'type',
	'user_id',
	'view',
	'wp_http_referer',
];

/**
 * Checks whether a path can load before someone opens it.
 *
 * @param path The path.
 */
export const canPreload = ( path: string ) =>
	// It locks the post for other users.
	! path.includes( '/post.php?' ) &&
	Array.from(
		new URL( path, window.location.href ).searchParams.keys()
	).every( ( name ) => SAFE_ARGS.includes( name ) );

/**
 * Checks whether a link or a form opens in the window that it is in. The links of the
 * screens that update something have `_parent`, because they can be in a frame.
 *
 * @param target The `target` attribute.
 */
export const isSameWindow = ( target: string | null ) =>
	[ '', '_self', '_parent', '_top' ].includes( target ?? '' );

/**
 * Returns the path that a link leads to, when it is one of the app's screens.
 *
 * @param link     The link.
 * @param settings The screens of the app.
 * @return The path, such as `/wp-admin/edit.php?post_type=page`, or undefined when
 *         the link leads elsewhere, or changes something.
 */
export function getLinkedPath(
	link: HTMLAnchorElement,
	settings: Settings
): string | undefined {
	const { basePath } = settings;
	if (
		link.origin !== window.location.origin ||
		! isSameWindow( link.target ) ||
		link.hasAttribute( 'download' ) ||
		link.getAttribute( 'href' )!.startsWith( '#' ) ||
		! link.pathname.startsWith( `${ basePath }/` )
	) {
		return undefined;
	}
	const path = link.pathname + link.search;
	const actions = getScreenActions( path, settings );
	return actions &&
		Array.from( new URLSearchParams( link.search ) ).every(
			( [ name, value ] ) =>
				! /nonce/i.test( name ) &&
				( name !== 'action' || actions.includes( value ) )
		)
		? path + link.hash
		: undefined;
}

/**
 * Returns the actions of a screen that only show something.
 *
 * @param path     The path.
 * @param settings The screens of the app.
 * @return The values of the `action` argument, or undefined for a screen that is not
 *         in the app.
 */
function getScreenActions(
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
 * Returns the links of the admin menu that lead to a screen.
 *
 * @param menu     The admin menu.
 * @param screen   The screen.
 * @param settings The screens of the app.
 */
const getMenuLinks = ( menu: Element, screen: string, settings: Settings ) =>
	Array.from(
		menu.querySelectorAll< HTMLAnchorElement >(
			// A page that the user pinned is in its section, too.
			'li:not(.menu-pinned) > a[href]'
		)
	).filter(
		( link ) =>
			link.pathname.startsWith( `${ settings.basePath }/` ) &&
			link.pathname.slice( settings.basePath.length ) + link.search ===
				screen
	);

/**
 * Returns where a screen is in the admin menu. One without a link of its own is a part of
 * the item that the server marks, such as the form of a term.
 *
 * @param menu     The admin menu that the server sent with the screen.
 * @param screen   The screen.
 * @param settings The screens of the app.
 */
export const getMenuPlace = (
	menu: Element,
	screen: string,
	settings: Settings
) => ( {
	item: menu.querySelector(
		'.menu-top:is(.current, .wp-has-current-submenu)'
	)?.id,
	isPart: ! getMenuLinks( menu, screen, settings ).length,
} );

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
	const links = getMenuLinks( menu, screen, settings );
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
		// Where `common.js` put it while it was next to the menu.
		item.querySelector< HTMLElement >(
			':scope > .wp-submenu'
		)?.style.removeProperty( 'margin-top' );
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
