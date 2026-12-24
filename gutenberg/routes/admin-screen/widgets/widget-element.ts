import type { AvailableWidget } from './types';

/*
 * The element of a widget is the one that WordPress printed. The scripts of widgets, such as
 * those with an editor or an image, look for its classes and listen to what happens to it. So
 * React only knows the place where it is.
 */

const jQuery = () => ( window as any ).jQuery;

/**
 * Tells the scripts of widgets what happened, with the events of the classic script.
 *
 * @param name    The name of the event.
 * @param element The element of the widget.
 */
export const announce = (
	name: 'widget-added' | 'widget-updated',
	element: HTMLElement
) => jQuery()( document ).trigger( name, [ jQuery()( element ) ] );

/**
 * Lets the scripts of widgets know that one is open. They wait for the class, and most of
 * them start with the first click on the title.
 *
 * @param element The element of the widget.
 * @param isOpen  Whether it is open.
 */
export function setOpen( element: HTMLElement, isOpen: boolean ) {
	element.classList.toggle( 'open', isOpen );
	if ( isOpen ) {
		element
			.querySelector( '.widget-top' )
			?.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );
	}
}

/**
 * Makes the element of a new widget.
 *
 * @param widget        What the user has picked.
 * @param widget.id
 * @param widget.number
 * @param widget.html
 * @return The ID of the widget, and its element.
 */
export function createWidget( { id, number, html }: AvailableWidget ) {
	const template = document.createElement( 'template' );
	template.innerHTML =
		number === null
			? html
			: html.replace( /<[^<>]+>/g, ( tag ) =>
					tag.replace( /__i__|%i%/g, String( number ) )
				);
	return {
		id: number === null ? id : `${ id }-${ number }`,
		element: document.importNode(
			template.content.firstElementChild as HTMLElement,
			true
		),
	};
}

/**
 * Returns the request that saves a widget, like the classic script sends it.
 *
 * @param element The element of the widget.
 * @param areaId  The ID of its area.
 * @param nonce   The nonce.
 */
export function getSaveRequest(
	element: HTMLElement,
	areaId: string,
	nonce: string
) {
	const data = new URLSearchParams(
		new FormData( element.querySelector( 'form' )! ) as any
	);
	data.set( 'action', 'save-widget' );
	data.set( 'savewidgets', nonce );
	data.set( 'sidebar', areaId );
	return data;
}

/**
 * Shows the form that the server sent after it saved a widget.
 *
 * @param element The element of the widget.
 * @param html    The form. It is empty when the widget has none.
 * @return What the widget is called now.
 */
export function showSavedForm( element: HTMLElement, html: string ) {
	if ( html ) {
		// jQuery also runs the scripts in it.
		jQuery()( element ).find( '.widget-content' ).html( html );
	}
	announce( 'widget-updated', element );
	return (
		element
			.querySelector< HTMLInputElement >( 'input[id*="-title"]' )
			?.value.trim() ?? ''
	);
}
