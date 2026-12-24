const CONTROLS =
	'input:not([type="hidden"]), select, textarea, [role="combobox"], [role="radiogroup"], [role="slider"], button';

const getText = ( element: Element | null | undefined ) =>
	element?.textContent?.trim() ?? '';

function getLabel( element: HTMLElement ) {
	// The name of the group says more than the one of each choice in it.
	const group = element.closest( 'fieldset, .components-base-control' );
	const own =
		( element as HTMLInputElement ).labels?.[ 0 ] ??
		element.ownerDocument.getElementById(
			element.getAttribute( 'aria-labelledby' )?.split( ' ' )[ 0 ] ?? ''
		);
	return (
		getText(
			group?.querySelector( 'legend, .components-base-control__label' )
		) ||
		getText( own ) ||
		element.getAttribute( 'aria-label' ) ||
		( element.tagName === 'BUTTON' ? getText( element ) : '' )
	);
}

/**
 * Reads the names of the controls in a panel from the page. Plugins fill panels
 * with components of their own, so the elements are the only thing that all of
 * them have in common.
 *
 * @param container
 */
export function readControls( container: Element ) {
	const controls = new Map< string, HTMLElement >();
	container
		.querySelectorAll< HTMLElement >( CONTROLS )
		.forEach( ( element ) => {
			if (
				element.closest( '.components-panel__body-title' ) ||
				// A panel in this one is a section of its own.
				element.closest( '[data-section]' ) !==
					container.closest( '[data-section]' )
			) {
				return;
			}
			const label = getLabel( element );
			if ( label && ! controls.has( label ) ) {
				controls.set( label, element );
			}
		} );
	return Array.from( controls, ( [ label, element ] ) => ( {
		label,
		element,
	} ) );
}

/**
 * Moves the focus to a setting, as soon as it is on the page.
 *
 * @param getElement Returns the setting, or something around it.
 */
export function focusSetting(
	getElement: () => HTMLElement | null | undefined
) {
	let tries = 0;
	const focus = () => {
		const element = getElement();
		const target = element?.matches( CONTROLS )
			? element
			: // A field, and not the small buttons next to its label.
				( element?.querySelector< HTMLElement >(
					'input, select, textarea'
				) ??
				element?.querySelector< HTMLElement >(
					'button:not([data-setting]), [tabindex="0"]'
				) );
		if ( target ) {
			target.scrollIntoView?.( { block: 'nearest' } );
			target.focus();
		} else if ( tries++ < 10 ) {
			window.requestAnimationFrame( focus );
		}
	};
	window.requestAnimationFrame( focus );
}
