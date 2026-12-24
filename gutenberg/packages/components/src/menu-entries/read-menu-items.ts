import type { MenuEntryGroup, MenuEntryItem } from './types';

const ITEMS = 'button, a[href], [role^="menuitem"]';

// What a list of items cannot show.
const OTHER_CONTROLS =
	'input, select, textarea, iframe, [contenteditable], [role="slider"], [role="listbox"]';

function getText( element: Element | null ) {
	return element?.textContent?.trim() || undefined;
}

/**
 * Returns whether the content is a list of items, and nothing else.
 *
 * @param container
 */
export function isListOfMenuItems( container: Element ) {
	return (
		!! container.querySelector( ITEMS ) &&
		! container.querySelector( OTHER_CONTROLS )
	);
}

/**
 * Reads the items of a menu from the page. Plugins fill menus with components
 * of their own, so the elements are the only thing that all items have in
 * common.
 *
 * @param container Element with the items. It does not have to be visible.
 */
export function readMenuItems( container: Element ): MenuEntryGroup[] {
	const groups = new Map< Element | null, MenuEntryGroup >();

	container
		.querySelectorAll< HTMLElement >( ITEMS )
		.forEach( ( element, index ) => {
			// An item with more information has its text in a second one inside.
			const texts = element.querySelectorAll(
				'.components-menu-item__item'
			);
			const label =
				getText( texts[ texts.length - 1 ] ?? null ) ??
				element.getAttribute( 'aria-label' )?.trim() ??
				getText( element );
			if ( ! label ) {
				return;
			}

			const info = element.querySelector( '.components-menu-item__info' );
			const checked = element.getAttribute( 'aria-checked' );
			const item: MenuEntryItem = {
				id: `${ index }-${ label }`,
				label,
				description: getText( info ),
				shortcut: getText(
					element.querySelector( '.components-menu-item__shortcut' )
				),
				icon: element.querySelector( 'svg, .dashicon' ) ?? undefined,
				isChecked: checked === null ? undefined : checked === 'true',
				isRadio: element.getAttribute( 'role' ) === 'menuitemradio',
				isDisabled:
					element.getAttribute( 'aria-disabled' ) === 'true' ||
					element.hasAttribute( 'disabled' ),
				section: element.dataset.menuSection,
				// The element has everything that the item does, such as the
				// listeners of a clipboard button, or the address of a link.
				onSelect: () => element.click(),
			};

			const parent = element.closest( '.components-menu-group' );
			let group = groups.get( parent );
			if ( ! group ) {
				group = {
					id: `group-${ groups.size }`,
					label: getText(
						parent?.querySelector(
							'.components-menu-group__label'
						) ?? null
					),
					items: [],
				};
				groups.set( parent, group );
			}
			group.items.push( item );
		} );

	return Array.from( groups.values() );
}
