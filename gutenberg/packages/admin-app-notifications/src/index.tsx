import { createRoot } from '@wordpress/element';
import { Deck } from './deck';
import { createStore } from './store';

export { showMessage } from './message';

/** An answer that is this new does not have to be asked for again, in milliseconds. */
const FRESH_TIME = 10000;

/**
 * Shows what waits for the user. `admin-notifications.js` calls it in a quiet moment, or when someone gets close
 * to the bell.
 *
 * @param element  Where to show it.
 * @param tray     The box, which is there already.
 * @param hasItems Whether something waits. Otherwise, it only asks the server when the box opens.
 */
export function mount(
	element: HTMLElement,
	tray: HTMLElement,
	hasItems: boolean
) {
	const isOpen = () => tray.matches( ':popover-open' );
	const store = createStore(
		( number, isBroken ) =>
			tray.dispatchEvent(
				new CustomEvent( 'wp-notifications-number', {
					detail: { number, isBroken },
				} )
			),
		isOpen,
		() => isOpen() && tray.focus( { preventScroll: true } ),
		hasItems
	);
	let time = 0;
	const refresh = () => {
		time = Date.now();
		void store.refresh();
	};
	tray.addEventListener( 'wp-notifications-open', () => {
		store.reset();
		if ( Date.now() - time > FRESH_TIME || store.getState().error ) {
			refresh();
		}
	} );
	tray.addEventListener( 'wp-notifications-changed', refresh );
	if ( hasItems || isOpen() ) {
		refresh();
	}
	createRoot( element ).render( <Deck store={ store } tray={ tray } /> );
}
