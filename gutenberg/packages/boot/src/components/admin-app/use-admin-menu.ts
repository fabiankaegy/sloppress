import { useEffect } from '@wordpress/element';
import {
	privateApis as routePrivateApis,
	type AnyRouter,
} from '@wordpress/route';
import { unlock } from '../../lock-unlock';
import { getLinkedScreen, setCurrentMenuItem } from './admin-menu';
import { getAdminAppSettings } from './settings';

const { useRouter } = unlock( routePrivateApis );

/**
 * Opens the screens of the app from the admin menu without a page load.
 *
 * A screen starts to load when the pointer or the focus reaches its link, so it
 * is usually ready by the time of the click.
 */
export default function useAdminMenu() {
	const router: AnyRouter = useRouter();

	useEffect( () => {
		const settings = getAdminAppSettings();
		const menu = document.getElementById( 'adminmenu' );
		if ( ! settings || ! menu ) {
			return;
		}

		const getTarget = ( event: Event ) => {
			const link = ( event.target as Element ).closest( 'a' );
			const screen = link && getLinkedScreen( link, settings );
			if ( ! screen ) {
				return undefined;
			}
			const [ to, search ] = screen.split( '?' );
			return {
				screen,
				to,
				search: Object.fromEntries( new URLSearchParams( search ) ),
			};
		};

		const onIntent = ( event: Event ) => {
			const target = getTarget( event );
			if ( target ) {
				router
					.preloadRoute( { to: target.to, search: target.search } )
					.catch( () => {} );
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
			setCurrentMenuItem( menu, target.screen, settings );
			document
				.getElementById( 'wpwrap' )
				?.classList.remove( 'wp-responsive-open' );
			void router.navigate( { to: target.to, search: target.search } );
		};

		// The back and forward buttons change the screen without a click.
		const unsubscribe = router.subscribe( 'onResolved', () => {
			const { pathname, search } = router.state.location;
			const postType = ( search as { post_type?: string } ).post_type;
			setCurrentMenuItem(
				menu,
				postType ? `${ pathname }?post_type=${ postType }` : pathname,
				settings
			);
		} );

		menu.addEventListener( 'pointerover', onIntent );
		menu.addEventListener( 'focusin', onIntent );
		// On the document, so the listeners of the menu run first.
		document.addEventListener( 'click', onClick );
		return () => {
			unsubscribe();
			menu.removeEventListener( 'pointerover', onIntent );
			menu.removeEventListener( 'focusin', onIntent );
			document.removeEventListener( 'click', onClick );
		};
	}, [ router ] );
}
