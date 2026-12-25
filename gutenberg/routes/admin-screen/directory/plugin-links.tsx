import {
	getRegisteredBundle,
	loadBundle,
	showMessage,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { useEffect, useState, type ComponentType } from '@wordpress/element';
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

/**
 * Returns the plugin that a link shows the details of.
 *
 * @param link The link.
 */
export function getLinkedPlugin( link: HTMLAnchorElement ) {
	const { origin, pathname, searchParams } = new URL( link.href );
	const slug = searchParams.get( 'plugin' );
	return origin === window.location.origin &&
		pathname.endsWith( '/plugin-install.php' ) &&
		searchParams.get( 'tab' ) === 'plugin-information' &&
		slug
		? { slug, section: searchParams.get( 'section' ) ?? undefined }
		: undefined;
}

/**
 * Opens the details of a plugin next to the screen, for all links to them, also in the markup of
 * WordPress and of plugins. Their scripts would open the classic page in a frame.
 *
 * @param props
 * @param props.admin What `useAdminScreen()` returned.
 */
export function PluginLinks( { admin }: { admin: AdminScreenState } ) {
	const [ plugin, setPlugin ] =
		useState< ReturnType< typeof getLinkedPlugin > >();
	const [ busy, run ] = usePluginActions( admin );
	useEffect( () => {
		const onClick = ( event: MouseEvent ) => {
			const link = (
				event.target as Element | null
			 )?.closest?.< HTMLAnchorElement >(
				'a[href*="plugin-information"]'
			);
			const linked = link && getLinkedPlugin( link );
			if (
				! linked ||
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey
			) {
				return;
			}
			event.preventDefault();
			event.stopPropagation();
			setPlugin( linked );
		};
		// Before the scripts of WordPress and of plugins.
		document.addEventListener( 'click', onClick, true );
		return () => document.removeEventListener( 'click', onClick, true );
	}, [] );

	const [ DetailsComponent, setDetailsComponent ] = useState<
		ComponentType< any > | undefined
	>( () => getRegisteredBundle( 'plugin-details' ) );
	useEffect( () => {
		if ( plugin && ! DetailsComponent ) {
			loadBundle( 'plugin-details' )
				.then( ( comp ) => setDetailsComponent( () => comp ) )
				.catch( () => {
					setPlugin( undefined );
					showMessage(
						__(
							'The details could not be loaded. Check your connection and try again.'
						)
					);
				} );
		}
	}, [ plugin, DetailsComponent ] );

	if ( ! plugin || ! DetailsComponent ) {
		return null;
	}

	return (
		<DetailsComponent
			slug={ plugin.slug }
			section={ plugin.section }
			isBusy={ busy.includes( plugin.slug ) }
			onRun={ run }
			onClose={ () => setPlugin( undefined ) }
		/>
	);
}
