import { useEffect, useLayoutEffect } from '@wordpress/element';
import {
	privateApis as routePrivateApis,
	type AnyRouter,
} from '@wordpress/route';
import { unlock } from '../../lock-unlock';
import { getLinkedScreen, getScreen, setCurrentMenuItem } from './admin-menu';
import {
	connectApp,
	needsPageLoad,
	preloadScreen,
	updatePage,
	type Screen,
} from './screens';
import { getAdminAppSettings } from './settings';

const { useRouter } = unlock( routePrivateApis );

/** How long the pointer is on a link before its screen loads. */
const INTENT_DELAY = 80;

/**
 * Opens the screens of the app from links in the admin, such as the admin menu,
 * without a page load, and keeps the page around the app up to date.
 *
 * A screen starts to load when the pointer rests on its link, so it is usually
 * ready by the time of the click.
 *
 * @param screen The screen that the app shows. Undefined on other pages.
 */
export default function useAdminApp( screen: Screen | undefined ) {
	const router: AnyRouter = useRouter();

	// Before the browser paints the new screen.
	useLayoutEffect( () => {
		if ( screen ) {
			updatePage( screen );
		}
	}, [ screen ] );

	useEffect( () => {
		const settings = getAdminAppSettings();
		const menu = document.getElementById( 'adminmenu' );
		if ( ! settings || ! menu ) {
			return;
		}
		const getTarget = ( event: Event ) => {
			const link = ( event.target as Element ).closest?.( 'a' );
			const name = link && getLinkedScreen( link, settings );
			if ( ! name || needsPageLoad( name ) ) {
				return undefined;
			}
			const [ to, search ] = name.split( '?' );
			return {
				name,
				to,
				search: Object.fromEntries( new URLSearchParams( search ) ),
			};
		};

		let timeout: ReturnType< typeof setTimeout >;
		const onIntent = ( event: Event ) => {
			clearTimeout( timeout );
			const target = getTarget( event );
			if ( target ) {
				timeout = setTimeout(
					() =>
						void preloadScreen( target.name )
							.then( async ( isReady ) => {
								if ( isReady ) {
									await router.preloadRoute( {
										to: target.to,
										search: target.search,
									} );
								}
							} )
							.catch( () => {} ),
					event.type === 'pointerover' ? INTENT_DELAY : 0
				);
			}
		};

		const onClick = ( event: MouseEvent ) => {
			const target = getTarget( event );
			if (
				! target ||
				// Such as the first tap on a menu with a submenu on a phone.
				event.defaultPrevented ||
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey
			) {
				return;
			}
			event.preventDefault();
			setCurrentMenuItem( menu, target.name, settings );
			document
				.getElementById( 'wpwrap' )
				?.classList.remove( 'wp-responsive-open' );
			void router.navigate( { to: target.to, search: target.search } );
		};

		connectApp( {
			refresh: () => void router.invalidate(),
			open: ( url ) => {
				const [ to, search ] = url.split( '?' );
				void router.navigate( {
					to,
					search: Object.fromEntries( new URLSearchParams( search ) ),
				} );
			},
			openLink: onClick,
		} );

		// The back and forward buttons change the screen without a click.
		const unsubscribe = router.subscribe( 'onResolved', () => {
			const { pathname, searchStr } = router.state.location;
			setCurrentMenuItem(
				menu,
				getScreen( pathname + searchStr ),
				settings
			);
		} );

		const intents = [ 'pointerover', 'pointerdown', 'focusin' ];
		intents.forEach( ( type ) =>
			document.addEventListener( type, onIntent, { passive: true } )
		);
		// On the document, so the listeners of the menu run first.
		document.addEventListener( 'click', onClick );
		return () => {
			clearTimeout( timeout );
			unsubscribe();
			intents.forEach( ( type ) =>
				document.removeEventListener( type, onIntent )
			);
			document.removeEventListener( 'click', onClick );
		};
	}, [ router ] );
}
