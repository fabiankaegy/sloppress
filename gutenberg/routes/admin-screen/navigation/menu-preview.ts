import type { MenuItem, MenuState } from './types';

declare global {
	interface Window {
		/** Replaces the menu with the one in the HTML of a page. See `wp_enqueue_menu_preview_script()`. */
		wpShowMenu?: ( html: string ) => Promise< void >;
	}
}

/**
 * Returns what PHP needs to know about the items.
 *
 * @param items The items.
 */
export const getStored = ( items: MenuItem[] ): Omit< MenuItem, 'info' >[] =>
	items.map( ( { info, children, ...item } ) => ( {
		...item,
		children: getStored( children ) as MenuItem[],
	} ) );

/**
 * Returns the elements that show the menu in a page.
 *
 * @param doc The page.
 */
const getMenus = ( doc: Document ) =>
	Array.from(
		doc.querySelectorAll( '[data-wp-router-region^="site-menu-"]' )
	);

/**
 * Whether the router of the site has to replace the menu, so that its scripts work.
 *
 * @param menus The elements of the menu.
 */
const isInteractive = ( menus: Element[] ) =>
	menus.some( ( menu ) => menu.hasAttribute( 'data-wp-interactive' ) );

/**
 * Moves the elements of the menu to where they belong now. The page from the server replaces them a
 * moment later, so this does not have to know how each block looks.
 *
 * @param doc   The page of the site.
 * @param items The menu.
 */
export function moveMenuElements( doc: Document, items: MenuItem[] ) {
	for ( const menu of getMenus( doc ) ) {
		const elements = new Map< string, Element >();
		for ( const element of menu.querySelectorAll( '[data-menu-item]' ) ) {
			elements.set(
				element.getAttribute( 'data-menu-item' )!,
				// Some blocks have a list item around them.
				element.closest( 'li' ) ?? element
			);
		}
		const list = elements.values().next().value?.parentElement;
		const link = menu.querySelector(
			'li[data-menu-item] > a'
		)?.parentElement;
		if ( ! list || ! link ) {
			continue;
		}
		// The theme decides about the markup of a classic menu.
		const isClassic = ! link.classList.contains(
			'wp-block-navigation-item'
		);
		const [ submenuClass, parentClass ] = isClassic
			? [ 'sub-menu', 'menu-item-has-children' ]
			: [ 'wp-block-navigation__submenu-container', 'has-child' ];

		const createElement = ( item: MenuItem ) => {
			const element = link.cloneNode( true ) as Element;
			element.setAttribute( 'data-menu-item', item.uid );
			element.classList.remove( 'current-menu-item', parentClass );
			for ( const child of Array.from( element.children ).slice( 1 ) ) {
				child.remove();
			}
			element.firstElementChild!.removeAttribute( 'aria-current' );
			return element;
		};
		const place = ( parent: Element, children: MenuItem[] ) => {
			for ( const item of children ) {
				if ( item.info.status && ! elements.has( item.uid ) ) {
					// Most likely, visitors do not see a draft in the menu.
					continue;
				}
				const element =
					elements.get( item.uid ) ?? createElement( item );
				const label = element.querySelector(
					isClassic
						? ':scope > a:not( :has( * ) )'
						: ':scope > .wp-block-navigation-item__content .wp-block-navigation-item__label'
				);
				// A label can have formats, which stay when nobody changes it.
				if ( label && label.textContent !== item.info.label ) {
					label.textContent = item.info.label;
				}
				elements.delete( item.uid );
				parent.append( element );

				let submenu = element.querySelector(
					`:scope > .${ submenuClass }`
				);
				if ( item.children.length && ! submenu ) {
					submenu = doc.createElement( 'ul' );
					submenu.className = submenuClass;
					element.append( submenu );
				}
				element.classList.toggle(
					parentClass,
					item.children.length > 0
				);
				if ( submenu ) {
					// The items of an empty one are somewhere else now.
					( submenu as HTMLElement ).hidden = ! item.children.length;
					place( submenu, item.children );
				}
			}
		};
		place( list, items );
		elements.forEach( ( element ) => element.remove() );
	}
}

/**
 * Shows a menu that is not saved in the page of the site.
 *
 * @param frame  The window with the page.
 * @param menu   The menu.
 * @param nonce  The nonce for the preview.
 * @param signal Stops when there is a newer menu.
 */
export async function showMenu(
	frame: Window,
	menu: Pick< MenuState, 'items' | 'locations' >,
	nonce: string,
	signal: AbortSignal
) {
	const { items, locations } = menu;
	moveMenuElements( frame.document, items );
	// Someone who types a name needs no page for each letter.
	await new Promise( ( resolve ) => window.setTimeout( resolve, 150 ) );
	if ( signal.aborted ) {
		return;
	}

	const body = new FormData();
	body.append(
		'menu',
		JSON.stringify( { items: getStored( items ), locations } )
	);
	body.append( 'nonce', nonce );
	const response = await window.fetch( frame.location.href, {
		method: 'POST',
		body,
		signal,
	} );
	const html = await response.text();
	if ( signal.aborted ) {
		return;
	}
	const oldMenus = getMenus( frame.document );
	const newMenus = getMenus(
		new window.DOMParser().parseFromString( html, 'text/html' )
	);
	if ( oldMenus.length !== newMenus.length ) {
		// The menu is somewhere else now.
		frame.location.reload();
	} else if ( frame.wpShowMenu && isInteractive( oldMenus ) ) {
		await frame.wpShowMenu( html );
	} else {
		oldMenus.forEach( ( oldMenu, index ) =>
			oldMenu.replaceWith(
				frame.document.importNode( newMenus[ index ], true )
			)
		);
	}
}
