'use client';

import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { ServerHtml } from '../server-html';
import { getNavigation } from '../tabs';
import type { Screen } from '../types';
import { DirectoryFrame, type Query } from './directory-frame';
import { PluginCard } from './plugin-card';
import { PluginDetails } from './plugin-details';
import { getLinkedPlugin, usePluginActions } from './plugin-links';
import type { PluginDirectory } from './types';
import { UploadDialog } from './upload-dialog';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/**
 * Returns the URL of a part of the directory. It has the same arguments as on the classic
 * screen.
 *
 * @param query            The part.
 * @param query.tab
 * @param query.search
 * @param query.searchType
 * @param query.page
 */
function getUrl( { tab, search, searchType, page = 1 }: Query ) {
	const args = new URLSearchParams();
	if ( tab ) {
		args.set( 'tab', tab );
	}
	if ( search ) {
		args.set( 's', search );
		args.set( 'type', searchType ?? 'term' );
	}
	if ( page > 1 ) {
		args.set( 'paged', String( page ) );
	}
	return `plugin-install.php?${ args }`;
}

/**
 * Shows the plugins that the user can install.
 *
 * @param props
 * @param props.screen    The data of the screen.
 * @param props.directory The plugins.
 */
export function PluginsScreen( {
	screen,
	directory,
}: {
	screen: Screen;
	directory: PluginDirectory;
} ) {
	const admin = useAdminScreen( screen );
	const { navigate, submit } = admin;
	const { items, totalItems, upload, favorites } = directory;
	const [ isUploading, setIsUploading ] = useState( false );

	// The address says which plugin is open. Not on the server, because a drawer needs the page.
	const [ openSlug, setOpenSlug ] = useState< string >();
	useEffect( () => setOpenSlug( screen.args.plugin ), [ screen ] );
	const open = useCallback( ( slug?: string ) => {
		setOpenSlug( slug );
		const url = new URL( window.location.href );
		if ( slug ) {
			url.searchParams.set( 'plugin', slug );
		} else {
			url.searchParams.delete( 'plugin' );
			url.searchParams.delete( 'section' );
		}
		replaceAddress( url.href );
	}, [] );

	const [ busy, run ] = usePluginActions( admin );

	// Another part of the directory starts at the top.
	const ref = useRef< HTMLUListElement >( null );
	const { tab, search, page } = directory;
	useEffect( () => {
		ref.current?.closest( '.admin-app__page' )?.scrollTo( { top: 0 } );
	}, [ tab, search, page ] );

	const firstTab =
		new URLSearchParams(
			screen.tabs
				.find( ( { href } ) => ! href.includes( 'tab=search' ) )
				?.href.split( '?' )[ 1 ]
		).get( 'tab' ) ?? 'featured';

	return (
		<AdminScreen
			admin={ admin }
			navigation={ getNavigation( screen ) }
			count={
				totalItems
					? sprintf(
							/* translators: %s: Number of plugins. */
							_n( '%s plugin', '%s plugins', totalItems ),
							totalItems.toLocaleString()
						)
					: undefined
			}
			actions={
				upload
					? [
							{
								id: 'upload',
								label: __( 'Upload plugin' ),
								isPrimary: true,
								onClick: () => setIsUploading( true ),
							},
						]
					: []
			}
		>
			<DirectoryFrame
				admin={ admin }
				directory={ directory }
				firstTab={ firstTab }
				searchLabel={ __( 'Search plugins' ) }
				favoritesHelp={ __(
					'Plugins that you marked as favorites on WordPress.org show up here.'
				) }
				onQuery={ ( query, replace ) =>
					navigate( getUrl( query ), { replace } )
				}
				onFavorites={ ( user ) =>
					navigate(
						`plugin-install.php?${ new URLSearchParams( {
							tab: 'favorites',
							user,
							_wpnonce: favorites!.nonce,
						} ) }`
					)
				}
			>
				{ items.length > 0 && (
					// eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-noninteractive-element-interactions -- For the links in the markup of the server.
					<ul
						ref={ ref }
						className="admin-app__cards"
						onClick={ ( event ) => {
							const link = ( event.target as Element ).closest(
								'a'
							);
							const slug = link && getLinkedPlugin( link )?.slug;
							if ( slug ) {
								event.preventDefault();
								event.stopPropagation();
								open( slug );
							}
						} }
					>
						{ items.map( ( plugin ) => (
							<PluginCard
								key={ plugin.slug }
								plugin={ plugin }
								isBusy={ busy.includes( plugin.slug ) }
								onRun={ run }
								onOpen={ open }
							/>
						) ) }
					</ul>
				) }
			</DirectoryFrame>
			<PluginDetails
				slug={ openSlug }
				section={ screen.args.section }
				plugin={ items.find( ( { slug } ) => slug === openSlug ) }
				isBusy={ busy.includes( openSlug ?? '' ) }
				onRun={ run }
				onClose={ () => open() }
			/>
			{ isUploading && upload && (
				<UploadDialog
					title={ __( 'Upload plugin' ) }
					upload={ upload }
					submit={ submit }
					onClose={ () => setIsUploading( false ) }
				/>
			) }
			{ screen.html && (
				<div hidden>
					<ServerHtml html={ screen.html } />
				</div>
			) }
		</AdminScreen>
	);
}
