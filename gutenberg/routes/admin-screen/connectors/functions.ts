import { callFunction } from '@wordpress/routes-admin-app';
import type { Credentials } from './types';

/*
 * The functions of PHP for the connectors. They are in `wp-admin/includes/admin-app-connectors.php`.
 */

/**
 * Saves the key of a connector, or removes it.
 *
 * @param id    The ID of the connector.
 * @param value The key, or an empty one.
 */
export const saveConnector = ( id: string, value: Credentials ) =>
	callFunction< void >( 'connectors/save', id, value );

/**
 * Lets apps connect to the site, or stops all of them.
 *
 * @param isOn Whether they may.
 */
export const turnOnApps = ( isOn: boolean ) =>
	callFunction< void >( 'connectors/turn-on-apps', isOn );
