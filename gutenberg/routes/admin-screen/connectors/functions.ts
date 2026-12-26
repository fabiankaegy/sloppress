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
 * @return For a service, the state of its connection.
 */
export const saveConnector = ( id: string, value: Credentials ) =>
	callFunction< string | null >( 'connectors/save', id, value );

/**
 * Asks services if they still answer.
 *
 * @param ids The IDs of the connectors.
 */
export const checkConnectors = ( ids: string[] ) =>
	callFunction< void >( 'connectors/check', ids );

/**
 * Chooses the service for something that the site does.
 *
 * @param use The name of the use.
 * @param id  The ID of the connector.
 */
export const chooseConnector = ( use: string, id: string ) =>
	callFunction< void >( 'connectors/choose', use, id );
