import { useCommandLoader } from '@wordpress/commands';
import { __ } from '@wordpress/i18n';
import { external } from '@wordpress/icons';
import { useMemo } from '@wordpress/element';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import type { CommandConfig } from '@wordpress/commands';
import type { BaseEntityRecords } from '@wordpress/core-data';
import { getIndexCommands } from './index-commands';
import type { IndexItem } from './types';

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
 * Adds everything in the admin that has an address.
 *
 * They come from a loader and not from `useCommands()`, because there can be hundreds of them, and
 * nobody needs them before the palette opens.
 *
 * @param items The items.
 * @param icons The icons of the menus.
 */
export function useAdminNavigationCommands(
	items?: IndexItem[] | null,
	icons?: Record< string, string >
) {
	const useIndexCommands = useMemo( () => {
		let commands: CommandConfig[] | undefined;
		return function useIndex() {
			commands ??= getIndexCommands( items ?? [], icons );
			return { commands, isLoading: false };
		};
	}, [ items, icons ] );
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
