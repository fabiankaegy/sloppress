/** The styles that show what is selected, in each page. */
const sheets = new WeakMap< Document, CSSStyleSheet >();

const getSelector = ( uid: string ) =>
	`[data-menu-item=${ JSON.stringify( uid ) }]`;

const getMenu = ( doc: Document ) =>
	doc.querySelector( '[data-wp-router-region^="site-menu-"]' );

/**
 * Returns the ID of the item of the menu that an element of the page is in.
 *
 * @param target An element of the page.
 */
export const getItemId = ( target: EventTarget | null ) =>
	( target as Element | null )
		?.closest?.( '[data-menu-item]' )
		?.getAttribute( 'data-menu-item' );

/**
 * Marks an item in the page of the site, and opens the submenus that it is in.
 *
 * @param frame   The frame with the page.
 * @param path    The IDs of the item and of those that it is in, with the item first.
 * @param isStrip Whether only the header with the menu shows.
 */
export function showSelection(
	frame: HTMLIFrameElement,
	path: string[],
	isStrip: boolean
) {
	const { contentDocument: doc, contentWindow } = frame;
	if ( ! isStrip ) {
		// `showHeader()` has moved it.
		frame.style.insetBlockStart = '';
	}
	if ( ! doc || ! contentWindow ) {
		return;
	}
	let sheet = sheets.get( doc );
	if ( ! sheet ) {
		sheet = new (
			contentWindow as Window & typeof globalThis
		 ).CSSStyleSheet();
		sheets.set( doc, sheet );
		// The router does not turn these off, as it does with elements that the next page does not have.
		doc.adoptedStyleSheets.push( sheet );
	}
	const [ item, ...parents ] = path.map( getSelector );
	const color = window.getComputedStyle( frame ).outlineColor;
	sheet.replaceSync(
		[
			isStrip &&
				'html { overflow: hidden !important; scroll-behavior: auto !important; }',
			item &&
				`${ item } > :is( .wp-block-navigation-item__content, a ),
				${ item }:not( :has( > :is( .wp-block-navigation-item__content, a ) ) ) {
					outline: 2px solid ${ color };
					outline-offset: 4px;
					border-radius: 1px;
				}`,
			// Themes hide the submenus of classic menus in different ways.
			...parents.map(
				( parent ) =>
					`${ parent } > .sub-menu {
						display: block !important;
						inset-inline-start: auto !important;
						clip-path: none !important;
						transform: none !important;
					}
					${ parent } > :is( .wp-block-navigation__submenu-container, .sub-menu ) {
						visibility: visible !important;
						overflow: visible !important;
						width: auto !important;
						min-width: 200px !important;
						height: auto !important;
						opacity: 1 !important;
					}`
			),
		]
			.filter( Boolean )
			.join( '\n' )
	);
}

/**
 * Scrolls to the header with the menu, and returns the height that shows all of it with the
 * submenus that are open.
 *
 * @param frame The frame with the page.
 * @return The height in the admin, or null while it is not there or does not show. 0 for a page without the menu.
 */
export function showHeader( frame: HTMLIFrameElement ) {
	const { contentDocument: doc, contentWindow } = frame;
	const menu = doc && getMenu( doc );
	const box = frame.parentElement;
	if ( ! doc || ! contentWindow || ! box?.clientWidth ) {
		return null;
	}
	if ( ! menu ) {
		// The page is not there yet, or it has no menu.
		return doc.URL === 'about:blank' || doc.readyState !== 'complete'
			? null
			: 0;
	}
	const header =
		menu.closest( 'header, footer, .wp-block-template-part' ) ?? menu;
	contentWindow.scrollTo(
		0,
		header.getBoundingClientRect().top + contentWindow.scrollY
	);
	const { top, bottom } = header.getBoundingClientRect();
	const scale = box.clientWidth / contentWindow.innerWidth;
	// The last part of a page can not get to the top, so the frame moves up by the rest.
	frame.style.insetBlockStart = `${ -top * scale }px`;
	const submenus = Array.from(
		menu.querySelectorAll(
			'.wp-block-navigation__submenu-container, .sub-menu'
		)
	)
		.filter(
			( element ) =>
				contentWindow.getComputedStyle( element ).visibility ===
				'visible'
		)
		.map( ( element ) => element.getBoundingClientRect().bottom + 16 );
	return Math.ceil( ( Math.max( bottom, ...submenus ) - top ) * scale );
}
