import { useSyncExternalStore } from '@wordpress/element';
import { unlock } from '@wordpress/routes-lock-unlock';
import type { ComponentType } from 'react';
import type { StylesScreenProps } from '../../../packages/editor/src/components/styles-screen';

declare global {
	interface Window {
		/** The private APIs of the editor, when all of its scripts have run. PHP sets it. */
		wpStylesControls?: object;
	}
}

export type { StylesScreenState } from '../../../packages/editor/src/components/styles-screen';

const EVENT = 'wp-styles-controls';

function subscribe( onChange: () => void ) {
	window.addEventListener( EVENT, onChange );
	return () => window.removeEventListener( EVENT, onChange );
}

/**
 * Returns the parts of the screen that need the editor. The scripts of the editor are large, so
 * the screen does not wait for them.
 *
 * @return The component in `StylesScreen`, or null until the scripts are there.
 */
export function useControls(): {
	StylesScreen: ComponentType< StylesScreenProps >;
} | null {
	const apis = useSyncExternalStore(
		subscribe,
		() => window.wpStylesControls,
		() => undefined
	);
	return apis ? unlock( apis ) : null;
}
