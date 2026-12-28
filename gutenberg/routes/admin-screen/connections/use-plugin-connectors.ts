import { useMemo, useSyncExternalStore } from '@wordpress/element';
import { unlock } from '@wordpress/routes-lock-unlock';
import type { ConnectorConfig } from '../../../packages/connectors/src/types';

declare global {
	interface Window {
		/** The private APIs of the module `@wordpress/connectors`. PHP sets it when it is there. */
		wpConnectors?: object;
		wp?: any;
	}
}

const EVENT = 'wp-connectors';

const NONE: ConnectorConfig[] = [];

/** The store with the connectors that plugins registered in JavaScript. */
const getStore = () =>
	window.wpConnectors &&
	unlock( window.wpConnectors as Record< string, never > ).store;

function subscribe( onChange: () => void ) {
	let stop: ( () => void ) | undefined;
	const start = () => {
		if ( ! stop && getStore() ) {
			stop = window.wp.data.subscribe( onChange, getStore() );
			onChange();
		}
	};
	start();
	window.addEventListener( EVENT, start );
	return () => {
		window.removeEventListener( EVENT, start );
		stop?.();
	};
}

/**
 * Returns the connectors that plugins registered in JavaScript, by their name. Their scripts load after
 * the screen. One that is also registered in PHP only has what is different.
 */
export function usePluginConnectors() {
	const connectors: ConnectorConfig[] = useSyncExternalStore(
		subscribe,
		() => {
			const store = getStore();
			return store
				? unlock( window.wp.data.select( store ) ).getConnectors()
				: NONE;
		},
		() => NONE
	);
	return useMemo(
		() =>
			new Map(
				connectors.map( ( connector ) => [ connector.slug, connector ] )
			),
		[ connectors ]
	);
}
