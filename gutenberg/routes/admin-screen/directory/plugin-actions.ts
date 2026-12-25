import { type AdminScreenState } from '@wordpress/routes-admin-app';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { canRunUpdates, runUpdate } from '../updates';
import type { Run } from './item-button';

/** What to say after an action. */
const DONE = {
	install: ( name: string ) =>
		/* translators: %s: The name of a plugin. */
		sprintf( __( 'Installed %s.' ), name ),
	update: ( name: string ) =>
		/* translators: %s: The name of a plugin. */
		sprintf( __( 'Updated %s.' ), name ),
	activate: ( name: string ) =>
		/* translators: %s: The name of a plugin. */
		sprintf( __( 'Activated %s.' ), name ),
};

/**
 * Installs, updates and activates plugins.
 *
 * @param admin        What `useAdminScreen()` returned.
 * @param admin.submit
 * @param admin.change
 * @return The slugs of the plugins whose action runs, and what runs one.
 */
export function usePluginActions( {
	submit,
	change,
}: AdminScreenState ): [ string[], Run ] {
	const [ busy, setBusy ] = useState< string[] >( [] );
	const run: Run = ( slug, name, { type, plugin, url } ) => {
		if ( type !== 'activate' && ! canRunUpdates() ) {
			// The server needs credentials, and this screen asks for them.
			window.location.assign( url! );
			return;
		}
		setBusy( ( current ) => [ ...current, slug ] );
		change( async () => {
			try {
				await runUpdate( `${ type! }-plugin`, { slug, name, plugin } );
				// A plugin can add to the menu, and its card has another button now.
				await submit( ( send ) => send( window.location.href ) );
			} finally {
				setBusy( ( current ) =>
					current.filter( ( other ) => other !== slug )
				);
			}
			return DONE[ type! ]( name );
		} );
	};
	return [ busy, run ];
}
