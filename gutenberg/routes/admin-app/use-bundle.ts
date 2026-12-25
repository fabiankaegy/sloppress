import {
	createElement,
	useEffect,
	useSyncExternalStore,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getRegisteredBundle, loadBundle, subscribeBundles } from './bundles';
import { showMessage } from './messages';

/**
 * Returns the component of another file of the app, and loads the file when it is not there yet.
 *
 * @param name     The name that the file registers.
 * @param isNeeded Whether the component is going to show.
 * @return The component, or undefined until the file is there.
 */
export function useBundle( name: string, isNeeded = true ) {
	const component = useSyncExternalStore( subscribeBundles, () =>
		getRegisteredBundle( name )
	);
	useEffect( () => {
		if ( isNeeded && ! component ) {
			loadBundle( name ).catch( ( error ) => {
				// eslint-disable-next-line no-console
				console.error( error );
				showMessage(
					__(
						'A part of the screen could not be loaded. Check your connection, reload the page and try again.'
					)
				);
			} );
		}
	}, [ name, isNeeded, component ] );
	return component;
}

/**
 * Shows the component of another file of the app, once the file is there.
 *
 * @param options
 * @param options.name  The name that the file registers.
 * @param options.props The props of the component.
 */
export function Bundle( {
	name,
	props,
}: {
	name: string;
	props: Record< string, any >;
} ) {
	const component = useBundle( name );
	return component ? createElement( component, props ) : null;
}
