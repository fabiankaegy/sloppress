import { Component, createRoot } from '@wordpress/element';
import {
	readData,
	scheduleIdleBundles,
	showData,
	takePrinted,
	useLocation,
	type AppData,
} from '@wordpress/routes-admin-app';
import type { ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { AdminApp } from './app';

/**
 * Opens the classic screen when the app can not show the current one, such as because of a value of a
 * plugin that it does not know. When the script does not load at all, `wp_admin_app_get_scripts()` does that.
 */
class ClassicFallback extends Component<
	{ data: AppData; children: ReactNode },
	{ hasFailed: boolean }
> {
	state = { hasFailed: false };

	static getDerivedStateFromError() {
		return { hasFailed: true };
	}

	componentDidCatch() {
		const { classicUrl } = this.props.data.screen;
		if ( classicUrl ) {
			const url = new URL( classicUrl, window.location.href );
			// Only for this request. The user has not chosen the classic screen.
			url.searchParams.delete( 'posts_list' );
			url.searchParams.delete( 'admin_screen' );
			url.searchParams.set( 'admin_app', 'off' );
			window.location.replace( url );
		}
	}

	render() {
		return this.state.hasFailed ? null : this.props.children;
	}
}

function Root() {
	return (
		<ClassicFallback data={ useLocation().data }>
			<AdminApp />
		</ClassicFallback>
	);
}

/**
 * Draws the screen. The script is right after its data, so this is before the scripts of plugins, and
 * they find the page as it is on the classic screen.
 */
export function start() {
	const element = document.getElementById( 'wp-admin-app-root' );
	const data = readData( document );
	if ( ! element || ! data ) {
		return;
	}
	const { pathname, search, hash } = window.location;
	takePrinted();
	const wrap = document.getElementById( 'wpwrap' )!;
	wrap.addEventListener(
		'error',
		( { target } ) =>
			target instanceof HTMLImageElement &&
			target.setAttribute( 'data-is-missing', '' ),
		true
	);
	wrap.addEventListener(
		'load',
		( { target } ) =>
			target instanceof HTMLImageElement &&
			target.removeAttribute( 'data-is-missing' ),
		true
	);
	wrap.querySelectorAll( 'img' ).forEach( ( image ) => {
		if ( image.complete && ! image.naturalWidth && image.currentSrc ) {
			image.setAttribute( 'data-is-missing', '' );
		}
	} );
	showData( pathname + search + hash, data );
	flushSync( () => createRoot( element ).render( <Root /> ) );
	// The sheet that was there until now.
	document.documentElement.classList.remove( 'wp-admin-app-page' );
	scheduleIdleBundles();
}
