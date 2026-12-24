import { useCommandLoader } from '@wordpress/commands';
import { __ } from '@wordpress/i18n';
import { external } from '@wordpress/icons';
import { useMemo } from '@wordpress/element';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import type { CommandConfig } from '@wordpress/commands';
import type { BaseEntityRecords } from '@wordpress/core-data';
import { getIndexCommands } from './index-commands';
import { useCommandIndex } from './command-index';

function useViewSiteCommand() {
	const homeUrl = useSelect( ( select ) => {
		// Site index.
		return select( coreStore ).getEntityRecord<
			BaseEntityRecords.Base< 'edit' >
		>( 'root', '__unstableBase' )?.home;
	}, [] );

	const commands = useMemo< CommandConfig[] >( () => {
		if ( ! homeUrl ) {
			return [];
		}

		return [
			{
				name: 'core/view-site',
				label: __( 'View site' ),
				icon: external,
				category: 'view',
				callback: ( { close } ) => {
					close();
					window.open( homeUrl, '_blank' );
				},
			},
		];
	}, [ homeUrl ] );

	return {
		isLoading: false,
		commands,
	};
}

/**
 * Reads the index on its own, because the palette does not render its loaders again when the
 * component that has added them gets something new.
 */
function useIndexCommands() {
	const index = useCommandIndex();
	const commands = useMemo(
		() => index && getIndexCommands( index.commands, index.icons ),
		[ index ]
	);
	return { commands, isLoading: ! index };
}

/**
 * Adds everything in the admin that has an address.
 *
 * They come from a loader and not from `useCommands()`, because there can be hundreds of them, and
 * nobody needs them before the palette opens.
 */
export function useAdminNavigationCommands() {
	useCommandLoader( {
		name: 'core/admin-index',
		category: 'view',
		hook: useIndexCommands,
	} );

	useCommandLoader( {
		name: 'core/view-site',
		hook: useViewSiteCommand,
	} );
}
