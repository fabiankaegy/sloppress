const getPosition = ( { screenX, screenY }: MouseEvent ) =>
	`${ screenX } ${ screenY }`;

/** Where the pointer is. The browser only sends `mousemove` when it moves. */
let position: string | undefined;

/** Whether an item moved under the pointer since then. */
let hasIgnored = false;

/**
 * Lets a flyout of the admin menu only open when the pointer moves.
 *
 * When a screen opens, its submenu does too, and the items below it move. The browser then
 * says that the pointer entered the item that is now under it, and `common.js` would open
 * its flyout over the new screen.
 *
 * @param menu The admin menu.
 * @return Stops that.
 */
export function ignoreMovedItems( menu: HTMLElement ) {
	const onOver = ( event: MouseEvent ) => {
		if (
			event.isTrusted &&
			( ! position || position === getPosition( event ) )
		) {
			event.stopPropagation();
			hasIgnored = true;
		}
	};
	const onMove = ( event: MouseEvent ) => {
		position = getPosition( event );
		if ( hasIgnored ) {
			hasIgnored = false;
			// Now the pointer is there on purpose.
			event.target?.dispatchEvent(
				new MouseEvent( 'mouseover', {
					bubbles: true,
					clientX: event.clientX,
					clientY: event.clientY,
					screenX: event.screenX,
					screenY: event.screenY,
				} )
			);
		}
	};

	// Before the listeners of the items.
	menu.addEventListener( 'mouseover', onOver, true );
	document.addEventListener( 'mousemove', onMove, {
		capture: true,
		passive: true,
	} );
	return () => {
		menu.removeEventListener( 'mouseover', onOver, true );
		document.removeEventListener( 'mousemove', onMove, true );
	};
}
