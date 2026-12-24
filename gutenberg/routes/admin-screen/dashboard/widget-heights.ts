import { useLayoutEffect, type RefObject } from '@wordpress/element';

/*
 * Many widgets load what they show after the page, and nobody knows how high they are then. So
 * this browser remembers the height that each one had, and the widgets below do not move the next
 * time. `WP_Admin_App_Dashboard::print_widget_heights()` does the same before the first paint.
 */

const STORAGE_KEY = 'wpAdminAppWidgetHeights';
const STYLE_ID = 'admin-app-widget-heights';

/** How long a visit has to be, in milliseconds, before a widget without much in it is not just loading. */
const LOADING_TIME = 10000;

/** The widgets of plugins, and the one of WordPress that asks another server. */
const WIDGETS =
	'.postbox .admin-app__server-html.inside, #dashboard_primary .inside';

export interface WidgetHeights {
	/** The width of the window, because the widgets are higher when they have less room. */
	width: number;
	heights: Record< string, number >;
}

/**
 * Returns the heights to keep after a visit.
 *
 * @param known      The heights from before, for this width.
 * @param current    The heights now. A widget that is closed has none.
 * @param isComplete Whether the visit was long enough for all widgets to load.
 */
export function mergeHeights(
	known: Record< string, number >,
	current: Record< string, number >,
	isComplete: boolean
) {
	const heights = { ...known };
	for ( const [ id, height ] of Object.entries( current ) ) {
		if ( height && ( isComplete || height > ( heights[ id ] ?? 0 ) ) ) {
			heights[ id ] = height;
		}
	}
	return heights;
}

function readHeights(): Record< string, number > {
	try {
		const { width, heights }: WidgetHeights = JSON.parse(
			window.localStorage.getItem( STORAGE_KEY )!
		);
		return width === window.innerWidth ? heights : {};
	} catch {
		// There are none, or the browser does not allow it.
		return {};
	}
}

/**
 * Keeps room for what the widgets of the dashboard load later.
 *
 * @param ref The element with the widgets.
 */
export function useWidgetHeights( ref: RefObject< HTMLElement | null > ) {
	useLayoutEffect( () => {
		const board = ref.current!;
		const startTime = Date.now();
		const style =
			document.getElementById( STYLE_ID ) ??
			document.head.appendChild( document.createElement( 'style' ) );
		style.id = STYLE_ID;
		style.textContent = Object.entries( readHeights() )
			.map(
				( [ id, height ] ) =>
					`#${ CSS.escape( id ) } .inside{min-height:${ height }px}`
			)
			.join( '' );

		const remember = () => {
			// Without the room that this has kept.
			style.remove();
			const current = Object.fromEntries(
				Array.from(
					board.querySelectorAll< HTMLElement >( WIDGETS ),
					( element ) => [
						element.closest( '.postbox' )!.id,
						element.offsetHeight,
					]
				)
			);
			document.head.appendChild( style );
			try {
				window.localStorage.setItem(
					STORAGE_KEY,
					JSON.stringify( {
						width: window.innerWidth,
						heights: mergeHeights(
							readHeights(),
							current,
							Date.now() - startTime > LOADING_TIME
						),
					} satisfies WidgetHeights )
				);
			} catch {
				// The widgets move the next time, as before.
			}
		};
		window.addEventListener( 'pagehide', remember );
		return () => {
			window.removeEventListener( 'pagehide', remember );
			remember();
			style.remove();
		};
	}, [ ref ] );
}
