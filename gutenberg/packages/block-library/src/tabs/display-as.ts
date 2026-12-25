import { createContext } from '@wordpress/element';

/**
 * The form of the Tabs block on the canvas: `tabs`, or `accordion` where it has less space.
 */
export const TabsFormContext = createContext< string | undefined >( 'tabs' );
