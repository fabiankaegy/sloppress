'use client';

import { Button as WCButton } from '@wordpress/components';
import { DataViews } from '@wordpress/dataviews';
import type { Field, View } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	getItemCount,
	RequestError,
	useAdminScreen,
	type HeaderAction,
} from '@wordpress/routes-admin-app';
import { EmptyState } from '@wordpress/ui';
import type { ReactNode } from 'react';
import { NameCell, StylesPanel } from './font-parts';
import { downloadFiles, installFont } from './install';
import { getNavigation } from './navigation';
import type { Font, FontCollection, FontsData } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/** Where the font library of the editor keeps the same permission. */
const PERMISSION = 'wp-font-library-google-fonts-permission';

const getItemId = ( { id }: Font ) => id;

const getCategory = ( view: View ): string =>
	view.filters?.find( ( { field } ) => field === 'category' )?.value ?? '';

/**
 * Returns the URL of a page of a collection.
 *
 * @param screen     The data of the screen.
 * @param collection The collection.
 * @param view       What to show of it.
 */
function getViewUrl(
	screen: FontsData,
	collection: FontCollection,
	view: View
) {
	const args = new URLSearchParams( { collection: collection.slug } );
	if ( view.search ) {
		args.set( 's', view.search );
	}
	if ( getCategory( view ) ) {
		args.set( 'category', getCategory( view ) );
	}
	if ( view.perPage && view.perPage !== 20 ) {
		args.set( 'per_page', String( view.perPage ) );
	}
	if ( view.page && view.page > 1 ) {
		args.set( 'paged', String( view.page ) );
	}
	return `${ screen.url }?${ args }`;
}

/**
 * The fonts of a collection, next to the styles of one of them, to install some. The server
 * searches the collection, because it can have thousands of fonts.
 *
 * @param props
 * @param props.screen          The data of the screen.
 * @param props.collection      The page of the collection.
 * @param props.serverFunctions The functions of `actions.ts`.
 */
export function CollectionScreen( {
	screen,
	collection,
	serverFunctions,
}: {
	screen: FontsData;
	collection: FontCollection;
	serverFunctions: typeof import( './actions' );
} ) {
	const { nonce } = screen;
	const { slug, name, fonts, total } = collection;
	const admin = useAdminScreen( screen );
	const { change, navigate, isChanging, isNavigating } = admin;
	const [ openId, setOpenId ] = useState< string | null >( null );
	const [ isOpen, setIsOpen ] = useState( false );
	const [ selected, setSelected ] = useState< string[] >( [] );

	const { search, category, page, perPage } = collection.view;
	const view = useMemo(
		(): View => ( {
			type: 'list',
			titleField: 'name',
			search,
			page,
			perPage,
			filters: category
				? [ { field: 'category', operator: 'is', value: category } ]
				: [],
		} ),
		[ search, category, page, perPage ]
	);
	// What someone types shows before the server has the answer.
	const [ shown, setShown ] = useState( { view, saved: view } );
	if ( shown.saved !== view ) {
		setShown( { view, saved: view } );
	}
	const onChangeView = ( changed: View ) => {
		setShown( { view: changed, saved: view } );
		const url = getViewUrl( screen, collection, changed );
		if ( url !== getViewUrl( screen, collection, view ) ) {
			setOpenId( null );
			setSelected( [] );
			void navigate( url, { replace: changed.search !== view.search } );
		}
	};

	const { categories } = collection;
	const fields = useMemo(
		(): Field< Font >[] => [
			{
				id: 'name',
				label: __( 'Name' ),
				enableHiding: false,
				enableSorting: false,
				enableGlobalSearch: true,
				filterBy: false,
				getValue: ( { item } ) => item.name,
				render: NameCell,
			},
			{
				id: 'category',
				label: __( 'Category' ),
				enableSorting: false,
				elements: categories.map(
					( { name: label, slug: value } ) => ( {
						label,
						value,
					} )
				),
				filterBy: { operators: [ 'is' ], isPrimary: true },
			},
		],
		[ categories ]
	);

	const open = fonts.find( ( { id } ) => id === openId ) ?? fonts[ 0 ];
	const installed = screen.fonts.find(
		( font ) => font.source === 'custom' && font.slug === open?.slug
	);
	const fixed = installed?.faces.map( ( { key } ) => key ) ?? [];

	const install = () =>
		change( async () => {
			const faces = await Promise.all(
				open.faces
					.filter( ( { key } ) => selected.includes( key ) )
					.map( async ( { src, style, weight, preview } ) => ( {
						fontFamily: open.fontFamily,
						fontStyle: style,
						fontWeight: weight,
						...( preview && { preview } ),
						files: src.length ? await downloadFiles( src ) : [],
					} ) )
			);
			const result = await installFont(
				{
					name: open.name,
					slug: open.slug,
					fontFamily: open.fontFamily,
					...( open.preview && { preview: open.preview } ),
					// A font of the system only has a name.
					faces: faces.filter( ( { files } ) => files.length ),
				},
				screen.fonts.filter( ( { postId } ) => postId )
			);
			const error = await serverFunctions.saveFonts( nonce, {
				[ `custom/${ result.slug }` ]: Array.from(
					new Set( [
						...( installed?.active ?? [] ),
						...( result.keys.length ? result.keys : selected ),
					] )
				),
			} );
			setSelected( [] );
			if ( error || result.errors.length ) {
				throw new RequestError(
					[ ...result.errors, error ].filter( Boolean ).join( ' ' )
				);
			}
			return {
				/* translators: %s: Name of a font. */
				content: sprintf( __( '“%s” installed.' ), open.name ),
				actions: [
					{
						label: __( 'View' ),
						url: `${ screen.url }?font=${ encodeURIComponent(
							`custom/${ result.slug }`
						) }`,
					},
				],
			};
		}, __( 'The font could not be installed.' ) );

	const allow = ( isAllowed: boolean ) => {
		window.localStorage.setItem( PERMISSION, String( isAllowed ) );
		change( () =>
			serverFunctions.allowCollection( nonce, slug, isAllowed )
		);
	};

	const headerActions: HeaderAction[] =
		slug === 'google-fonts' && collection.isAllowed
			? [
					{
						id: 'revoke',
						label: __( 'Revoke access to Google Fonts' ),
						onClick: () => allow( false ),
					},
				]
			: [];

	let content: ReactNode;
	if ( ! collection.isAllowed ) {
		content = (
			<EmptyState.Root className="admin-app__fonts-access">
				<EmptyState.Title>
					{ __( 'Connect to Google Fonts' ) }
				</EmptyState.Title>
				<EmptyState.Description>
					{ __(
						'To install a font, your browser downloads it from the servers of Google. It is then stored on your site, so visitors do not connect to Google. You can also upload files in the library instead.'
					) }
				</EmptyState.Description>
				<EmptyState.Actions>
					<WCButton
						variant="primary"
						__next40pxDefaultSize
						isBusy={ isChanging }
						onClick={ () => allow( true ) }
					>
						{ __( 'Allow access to Google Fonts' ) }
					</WCButton>
				</EmptyState.Actions>
			</EmptyState.Root>
		);
	} else if ( collection.error ) {
		content = (
			<EmptyState.Root className="admin-app__fonts-access">
				<EmptyState.Title>
					{ __( 'The fonts could not be loaded' ) }
				</EmptyState.Title>
				<EmptyState.Description>
					{ collection.error }
				</EmptyState.Description>
			</EmptyState.Root>
		);
	} else {
		content = (
			<DataViews
				data={ fonts }
				fields={ fields }
				view={ shown.view }
				onChangeView={ onChangeView }
				isLoading={ isNavigating }
				paginationInfo={ {
					totalItems: total,
					totalPages: Math.ceil( total / perPage ),
				} }
				defaultLayouts={ { list: {} } }
				config={ { perPageSizes: [ 20, 50, 100 ] } }
				getItemId={ getItemId }
				selection={ open ? [ open.id ] : [] }
				onChangeSelection={ ( [ id ] ) => {
					if ( id ) {
						if ( id !== open?.id ) {
							setSelected( [] );
						}
						setOpenId( id );
						setIsOpen( true );
					}
				} }
				searchLabel={ __( 'Search fonts' ) }
				empty={ __( 'No fonts found.' ) }
			/>
		);
	}

	return (
		<AdminScreen
			admin={ admin }
			navigation={ getNavigation( screen ) }
			actions={ headerActions }
			count={ total ? getItemCount( fonts.length, total ) : undefined }
			width={ open ? 'list' : 'fill' }
			panels={
				open && (
					<StylesPanel
						font={ open }
						hint={ sprintf(
							/* translators: %s: Name of a collection of fonts. */
							__(
								'Choose the styles to install from %s. Each one makes your site a little slower.'
							),
							name
						) }
						selected={ selected }
						fixed={ fixed }
						onChange={ setSelected }
						isOpen={ isOpen }
						onClose={ () => setIsOpen( false ) }
						footer={
							<>
								<span aria-live="polite">
									{ sprintf(
										/* translators: %d: Number of styles of a font. */
										_n(
											'%d style selected',
											'%d styles selected',
											selected.length
										),
										selected.length
									) }
								</span>
								<WCButton
									variant="primary"
									__next40pxDefaultSize
									disabled={ ! selected.length || isChanging }
									accessibleWhenDisabled
									isBusy={ isChanging }
									onClick={ install }
								>
									{ __( 'Install' ) }
								</WCButton>
							</>
						}
					/>
				)
			}
		>
			<div className="admin-app__fonts">{ content }</div>
		</AdminScreen>
	);
}
