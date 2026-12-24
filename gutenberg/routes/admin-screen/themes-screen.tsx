'use client';

import { Modal, Button as WCButton } from '@wordpress/components';
import {
	filterSortAndPaginate,
	type Action,
	type Field,
	type View,
} from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { brush, check, cloud, trash } from '@wordpress/icons';
import {
	AdminScreen,
	replaceAddress,
	useAdminScreen,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { AdminList } from '@wordpress/routes-admin-app/list';
import { Stack, Text } from '@wordpress/ui';
import { ActionDialog } from './action-dialog';
import { Screenshot } from './directory/theme-card';
import { ServerHtml } from './server-html';
import type { Screen, ThemeData } from './types';
import { runUpdates } from './updates';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';

const LAYOUTS = { grid: {}, table: {} };

const DEFAULT_VIEW: View = {
	type: 'grid',
	titleField: 'name',
	mediaField: 'screenshot',
	descriptionField: 'description',
	fields: [ 'status', 'version', 'author' ],
	layout: {
		badgeFields: [ 'status' ],
		previewSize: 290,
		aspectRatio: '4/3',
	},
	page: 1,
	perPage: 100,
	filters: [],
};

const getItemId = ( { id }: ThemeData ) => id;

function Author( { item }: { item: ThemeData } ) {
	return item.authorUrl ? (
		<a href={ item.authorUrl }>{ item.author }</a>
	) : (
		<>{ item.author }</>
	);
}

const fields: Field< ThemeData >[] = [
	{
		id: 'screenshot',
		label: __( 'Screenshot' ),
		enableSorting: false,
		filterBy: false,
		render: ( { item } ) =>
			item.screenshot ? (
				<img src={ item.screenshot } alt="" loading="lazy" />
			) : (
				<Screenshot src="" />
			),
	},
	{
		id: 'name',
		label: __( 'Theme' ),
		enableGlobalSearch: true,
		enableHiding: false,
		filterBy: false,
	},
	{
		id: 'description',
		label: __( 'Description' ),
		enableGlobalSearch: true,
		enableSorting: false,
		filterBy: false,
		render: ( { item } ) => (
			<span className="admin-app__clamped">{ item.description }</span>
		),
	},
	{
		id: 'status',
		label: __( 'Status' ),
		type: 'array',
		getValue: ( { item } ) => [
			...( item.isActive ? [ 'active' ] : [] ),
			...( item.newVersion ? [ 'update' ] : [] ),
		],
		elements: [
			{ value: 'active', label: _x( 'Active', 'theme' ) },
			{ value: 'update', label: __( 'Update available' ) },
		],
		render: ( { item, field } ) => (
			<>
				{ field.elements
					?.filter( ( { value } ) =>
						field.getValue( { item } ).includes( value )
					)
					.map( ( { label } ) => label )
					.join( ', ' ) }
			</>
		),
		filterBy: { operators: [ 'isAny' ] },
	},
	{
		id: 'version',
		label: __( 'Version' ),
		enableSorting: false,
		filterBy: false,
	},
	{
		id: 'author',
		label: __( 'Author' ),
		enableGlobalSearch: true,
		filterBy: false,
		render: Author,
	},
	{
		id: 'tags',
		label: __( 'Tags' ),
		enableGlobalSearch: true,
		enableSorting: false,
		filterBy: false,
	},
];

/**
 * Everything that WordPress knows about a theme.
 *
 * @param props
 * @param props.theme      The theme.
 * @param props.isBusy     Whether the server works on something.
 * @param props.onActivate Activates the theme.
 * @param props.onClose    Closes the dialog.
 */
function ThemeDetails( {
	theme,
	isBusy,
	onActivate,
	onClose,
}: {
	theme: ThemeData;
	isBusy: boolean;
	onActivate: ( url: string ) => void;
	onClose: () => void;
} ) {
	const { activate, customize } = theme.actions;
	return (
		<Modal title={ theme.name } size="large" onRequestClose={ onClose }>
			<div className="admin-app__theme">
				{ theme.screenshot && <img src={ theme.screenshot } alt="" /> }
				<Stack direction="column" gap="lg">
					<Text>{ theme.description }</Text>
					<dl>
						<dt>{ __( 'Version' ) }</dt>
						<dd>{ theme.version }</dd>
						<dt>{ __( 'Author' ) }</dt>
						<dd>
							<Author item={ theme } />
						</dd>
						{ theme.parent && (
							<>
								<dt>{ __( 'Parent theme' ) }</dt>
								<dd>{ theme.parent }</dd>
							</>
						) }
						{ theme.tags && (
							<>
								<dt>{ __( 'Tags' ) }</dt>
								<dd>{ theme.tags }</dd>
							</>
						) }
					</dl>
					{ theme.problem && (
						<Text className="admin-app__theme-problem">
							{ theme.problem }
						</Text>
					) }
					<Stack direction="row" gap="sm">
						{ activate && (
							<WCButton
								__next40pxDefaultSize
								variant="primary"
								isBusy={ isBusy }
								disabled={ isBusy }
								accessibleWhenDisabled
								onClick={ () => onActivate( activate ) }
							>
								{ __( 'Activate' ) }
							</WCButton>
						) }
						{ customize && (
							<WCButton
								__next40pxDefaultSize
								variant="secondary"
								href={ customize }
							>
								{ theme.isActive
									? __( 'Customize' )
									: __( 'Live preview' ) }
							</WCButton>
						) }
					</Stack>
				</Stack>
			</div>
		</Modal>
	);
}

const getThemeActions = (
	submit: AdminScreenState[ 'submit' ]
): Action< ThemeData >[] => [
	{
		id: 'activate',
		label: __( 'Activate' ),
		icon: check,
		isPrimary: true,
		isEligible: ( { actions } ) => !! actions.activate,
		callback: ( [ { actions } ] ) =>
			void submit( ( send ) => send( actions.activate! ) ),
	},
	{
		id: 'customize',
		label: ( [ theme ] ) =>
			theme?.isActive ? __( 'Customize' ) : __( 'Live preview' ),
		icon: brush,
		isEligible: ( { actions } ) => !! actions.customize,
		callback: ( [ { actions } ] ) =>
			window.location.assign( actions.customize! ),
	},
	{
		id: 'update',
		label: ( [ theme ] ) =>
			sprintf(
				/* translators: %s: The number of a version. */
				__( 'Update to version %s' ),
				theme?.newVersion ?? ''
			),
		icon: cloud,
		isEligible: ( { newVersion, canUpdate } ) => !! newVersion && canUpdate,
		callback: ( items ) =>
			void submit( ( send ) =>
				runUpdates( 'update-theme', items, send )
			),
	},
	{
		id: 'auto-update',
		label: ( [ theme ] ) =>
			theme?.isAutoUpdated
				? __( 'Turn off automatic updates' )
				: __( 'Turn on automatic updates' ),
		isEligible: ( { actions } ) => !! actions.autoupdate,
		callback: ( [ { actions } ] ) =>
			void submit( ( send ) => send( actions.autoupdate! ) ),
	},
	{
		id: 'delete',
		label: __( 'Delete' ),
		icon: trash,
		hideModalHeader: true,
		modalHeader: __( 'Delete' ),
		isEligible: ( { actions } ) => !! actions.delete,
		RenderModal: ( { items, closeModal } ) => (
			<ActionDialog
				label={ __( 'Delete' ) }
				isDestructive
				closeModal={ closeModal }
				onConfirm={ () =>
					submit( ( send ) =>
						runUpdates( 'delete-theme', items, send )
					)
				}
			>
				<Text>
					{ sprintf(
						/* translators: %s: Title of an item. */
						__(
							'“%s” will be permanently deleted. This cannot be undone.'
						),
						items[ 0 ].name
					) }
				</Text>
			</ActionDialog>
		),
	},
];

/**
 * Shows the installed themes.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.themes The themes.
 */
export function ThemesScreen( {
	screen,
	themes,
}: {
	screen: Screen;
	themes: ThemeData[];
} ) {
	const admin = useAdminScreen( screen );
	const { submit, isNavigating } = admin;
	const [ view, setView ] = useState< View >( {
		...DEFAULT_VIEW,
		search: screen.args.search ?? '',
	} );
	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( themes, view, fields ),
		[ themes, view ]
	);
	const actions = useMemo( () => getThemeActions( submit ), [ submit ] );

	// The URL has the same argument as on the classic screen.
	const [ openId, setOpenId ] = useState< string >();
	// Not on the server, because a dialog needs the page.
	useEffect( () => setOpenId( screen.args.theme ), [ screen ] );
	const theme = themes.find( ( { id } ) => id === openId );
	const open = ( id?: string ) => {
		setOpenId( id );
		const url = new URL( window.location.href );
		if ( id ) {
			url.searchParams.set( 'theme', id );
		} else {
			url.searchParams.delete( 'theme' );
		}
		replaceAddress( url.href );
	};

	return (
		<AdminScreen admin={ admin }>
			<AdminList
				data={ data }
				fields={ fields }
				view={ view }
				onChangeView={ setView }
				actions={ actions }
				isLoading={ isNavigating }
				allItems={ themes.length }
				emptyTitle={ __( 'No themes found' ) }
				emptyAction={ screen.primaryAction }
				paginationInfo={ paginationInfo }
				defaultLayouts={ LAYOUTS }
				getItemId={ getItemId }
				onClickItem={ ( { id } ) => open( id ) }
				isItemClickable={ () => true }
			/>
			{ screen.html && (
				<div className="admin-app__content is-page">
					<ServerHtml html={ screen.html } />
				</div>
			) }
			{ theme && (
				<ThemeDetails
					theme={ theme }
					isBusy={ isNavigating }
					onActivate={ ( url ) =>
						void submit( ( send ) => send( url ) )
					}
					onClose={ () => open() }
				/>
			) }
		</AdminScreen>
	);
}
