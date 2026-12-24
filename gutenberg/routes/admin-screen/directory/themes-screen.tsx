'use client';

import { Modal } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Text } from '@wordpress/ui';
import { ActionDialog } from '../action-dialog';
import { ServerHtml } from '../server-html';
import { getNavigation } from '../tabs';
import type { Screen } from '../types';
import { canRunUpdates, runUpdate } from '../updates';
import { DirectoryFrame, type Query } from './directory-frame';
import { FeatureFilter } from './feature-filter';
import type { Run } from './item-button';
import { ThemeCard } from './theme-card';
import { ThemeDetails } from './theme-details';
import type { ThemeDirectory } from './types';
import { UploadDialog } from './upload-dialog';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/**
 * Returns the URL of a part of the directory. It has the arguments of the classic screen, and
 * two more.
 *
 * @param query            The part.
 * @param query.tab
 * @param query.search
 * @param query.searchType
 * @param query.page
 * @param features         The features to filter by.
 */
function getUrl(
	{ tab, search, searchType = 'term', page = 1 }: Query,
	features: string[]
) {
	const args = new URLSearchParams();
	if ( search ) {
		args.set( 'search', search );
		if ( searchType !== 'term' ) {
			args.set( 'type', searchType );
		}
	} else if ( tab ) {
		args.set( 'browse', tab );
	}
	if ( features.length ) {
		args.set( 'features', features.join( ',' ) );
	}
	if ( page > 1 ) {
		args.set( 'paged', String( page ) );
	}
	return `theme-install.php?${ args }`;
}

/**
 * Shows the themes that the user can install.
 *
 * @param props
 * @param props.screen    The data of the screen.
 * @param props.directory The themes.
 */
export function ThemeDirectoryScreen( {
	screen,
	directory,
}: {
	screen: Screen;
	directory: ThemeDirectory;
} ) {
	const admin = useAdminScreen( screen );
	const { navigate, submit, change } = admin;
	const { items, totalItems, upload, favorites, tab, search, page } =
		directory;
	const [ busy, setBusy ] = useState< string[] >( [] );
	const [ isUploading, setIsUploading ] = useState( false );
	const [ activation, setActivation ] = useState< {
		name: string;
		url: string;
	} >();

	// Someone can pick several features before the server answers.
	const [ features, setFeatures ] = useState( directory.features );
	const [ shownDirectory, setShownDirectory ] = useState( directory );
	if ( shownDirectory !== directory ) {
		setShownDirectory( directory );
		setFeatures( directory.features );
	}
	const query = ( part: Query, replace?: boolean ) =>
		navigate( getUrl( part, features ), { replace } );

	// The address says which theme is open. Not on the server, because a drawer needs the page.
	const [ openSlug, setOpenSlug ] = useState< string >();
	useEffect( () => setOpenSlug( screen.args.theme ), [ screen ] );
	const open = ( slug?: string ) => {
		setOpenSlug( slug );
		const url = new URL( window.location.href );
		if ( slug ) {
			url.searchParams.set( 'theme', slug );
		} else {
			url.searchParams.delete( 'theme' );
		}
		replaceAddress( url.href );
	};
	const openTheme = (
		directory.theme ? [ ...items, directory.theme ] : items
	).find( ( { slug } ) => slug === openSlug );

	const run: Run = ( slug, name, { type, url } ) => {
		if ( type === 'activate' ) {
			// It only lets sites use the theme.
			if ( directory.isNetwork ) {
				void submit( ( send ) => send( url! ) );
			} else {
				setActivation( { name, url: url! } );
			}
			return;
		}
		if ( ! canRunUpdates() ) {
			// The server needs credentials, and this screen asks for them.
			window.location.assign( url! );
			return;
		}
		setBusy( ( current ) => [ ...current, slug ] );
		change( async () => {
			try {
				await runUpdate( 'install-theme', { slug } );
				// The card has another button now.
				await submit( ( send ) => send( window.location.href ) );
			} finally {
				setBusy( ( current ) =>
					current.filter( ( other ) => other !== slug )
				);
			}
			/* translators: %s: The name of a theme. */
			return sprintf( __( 'Installed %s.' ), name );
		} );
	};

	// Another part of the directory starts at the top.
	const ref = useRef< HTMLUListElement >( null );
	useEffect( () => {
		ref.current?.closest( '.admin-app__page' )?.scrollTo( { top: 0 } );
	}, [ tab, search, page ] );

	return (
		<AdminScreen
			admin={ admin }
			navigation={ getNavigation( screen ) }
			count={
				totalItems
					? sprintf(
							/* translators: %s: Number of themes. */
							_n( '%s theme', '%s themes', totalItems ),
							totalItems.toLocaleString()
						)
					: undefined
			}
			actions={
				upload
					? [
							{
								id: 'upload',
								label: __( 'Upload theme' ),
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
				firstTab="popular"
				searchLabel={ __( 'Search themes' ) }
				favoritesHelp={ __(
					'Themes that you marked as favorites on WordPress.org show up here.'
				) }
				filters={
					<FeatureFilter
						groups={ directory.groups }
						value={ features }
						onChange={ ( value ) => {
							setFeatures( value );
							navigate(
								getUrl(
									{
										tab,
										search,
										searchType: directory.searchType,
									},
									value
								),
								{ replace: true }
							);
						} }
					/>
				}
				hasFilters={ features.length > 0 }
				onQuery={ query }
				onFavorites={ ( user ) =>
					navigate(
						`theme-install.php?${ new URLSearchParams( {
							browse: 'favorites',
							user,
							_wpnonce: favorites!.nonce,
						} ) }`
					)
				}
			>
				{ items.length > 0 && (
					<ul
						ref={ ref }
						className="admin-app__cards admin-app__theme-cards"
					>
						{ items.map( ( theme ) => (
							<ThemeCard
								key={ theme.slug }
								theme={ theme }
								isBusy={ busy.includes( theme.slug ) }
								onRun={ run }
								onOpen={ open }
							/>
						) ) }
					</ul>
				) }
			</DirectoryFrame>
			<ThemeDetails
				theme={ openTheme }
				isBusy={ busy.includes( openSlug ?? '' ) }
				onRun={ run }
				onSearchTag={ ( tag ) => {
					setOpenSlug( undefined );
					navigate(
						getUrl( { search: tag, searchType: 'tag' }, [] )
					);
				} }
				onClose={ () => open() }
			/>
			{ activation && (
				<Modal
					title={ sprintf(
						/* translators: %s: The name of a theme. */
						__( 'Activate %s?' ),
						activation.name
					) }
					size="small"
					onRequestClose={ () => setActivation( undefined ) }
				>
					<ActionDialog
						label={ __( 'Activate' ) }
						closeModal={ () => setActivation( undefined ) }
						onConfirm={ () =>
							submit( ( send ) => send( activation.url ) )
						}
					>
						<Text>
							{ __(
								'This changes how the whole site looks to visitors, immediately.'
							) }
						</Text>
					</ActionDialog>
				</Modal>
			) }
			{ isUploading && upload && (
				<UploadDialog
					title={ __( 'Upload theme' ) }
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
