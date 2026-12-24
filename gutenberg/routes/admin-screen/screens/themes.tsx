import { Page } from '@wordpress/admin-ui';
import { Modal, Button as WCButton } from '@wordpress/components';
import {
	DataViews,
	filterSortAndPaginate,
	type Action,
	type Field,
	type View,
} from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { brush, check, cloud, trash } from '@wordpress/icons';
import { useNavigate } from '@wordpress/route';
import { Stack, Text } from '@wordpress/ui';
import { useRun } from '../actions';
import { DomContent } from '../dom';
import {
	AdminNotices,
	getTitle,
	getTitleActions,
	HeaderActions,
} from '../header';
import { ModalActions } from '../modal-actions';
import styles from '../style.module.css';
import type { AdminScreen, ThemeData } from '../types';
import { runUpdates } from '../updates';
import { parseUrl } from '../url';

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
			) : null,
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
			<span className={ styles[ 'theme-description' ] }>
				{ item.description }
			</span>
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

/** Everything that WordPress knows about a theme. */
function ThemeDetails( {
	theme,
	screen,
	onClose,
}: {
	theme: ThemeData;
	screen: AdminScreen;
	onClose: () => void;
} ) {
	const { run, isBusy } = useRun( onClose );
	const { activate, customize } = theme.actions;
	return (
		<Modal title={ theme.name } size="large" onRequestClose={ onClose }>
			<div className={ styles[ 'theme-details' ] }>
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
						<Text className={ styles[ 'theme-problem' ] }>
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
								onClick={ () =>
									run( () => screen.submit( activate ) )
								}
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

function getThemeActions(
	screen: AdminScreen,
	run: ( callback: () => Promise< unknown > ) => void
): Action< ThemeData >[] {
	const update = ( action: string, items: ThemeData[] ) =>
		runUpdates(
			action,
			items.map( ( { id } ) => ( { data: { slug: id } } ) ),
			screen
		);
	return [
		{
			id: 'activate',
			label: __( 'Activate' ),
			icon: check,
			isPrimary: true,
			isEligible: ( { actions } ) => !! actions.activate,
			callback: ( [ { actions } ] ) =>
				run( () => screen.submit( actions.activate as string ) ),
		},
		{
			id: 'customize',
			label: ( [ theme ] ) =>
				theme?.isActive ? __( 'Customize' ) : __( 'Live preview' ),
			icon: brush,
			isEligible: ( { actions } ) => !! actions.customize,
			callback: ( [ { actions } ] ) =>
				window.location.assign( actions.customize as string ),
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
			isEligible: ( { newVersion, canUpdate } ) =>
				!! newVersion && canUpdate,
			callback: ( items ) => run( () => update( 'update-theme', items ) ),
		},
		{
			id: 'auto-update',
			label: ( [ theme ] ) =>
				theme?.isAutoUpdated
					? __( 'Turn off automatic updates' )
					: __( 'Turn on automatic updates' ),
			isEligible: ( { actions } ) => !! actions.autoupdate,
			callback: ( [ { actions } ] ) =>
				run( () => screen.submit( actions.autoupdate as string ) ),
		},
		{
			id: 'delete',
			label: __( 'Delete' ),
			icon: trash,
			modalSize: 'small',
			isEligible: ( { actions } ) => !! actions.delete,
			RenderModal: function DeleteTheme( { items, closeModal } ) {
				const { run: start, isBusy } = useRun( closeModal );
				return (
					<Stack direction="column" gap="xl">
						<Text>
							{ sprintf(
								/* translators: %s: The name of a theme. */
								__(
									'You are about to delete %s. This cannot be undone.'
								),
								items[ 0 ].name
							) }
						</Text>
						<ModalActions
							label={ __( 'Delete' ) }
							isBusy={ isBusy }
							isDestructive
							onCancel={ closeModal }
							onConfirm={ () =>
								start( () => update( 'delete-theme', items ) )
							}
						/>
					</Stack>
				);
			},
		},
	];
}

/**
 * Shows the installed themes.
 *
 * @param props
 * @param props.screen The screen.
 */
export function ThemesScreen( { screen }: { screen: AdminScreen } ) {
	const { path, args } = useMemo( () => parseUrl( screen.name ), [ screen ] );
	const navigate = useNavigate();
	const { run, isBusy } = useRun();
	const [ view, setView ] = useState< View >( {
		...DEFAULT_VIEW,
		search: args.search ?? '',
	} );
	const themes = useMemo(
		() => Object.values( screen.data.items ?? {} ) as ThemeData[],
		[ screen ]
	);
	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( themes, view, fields ),
		[ themes, view ]
	);
	const actions = useMemo(
		() => getThemeActions( screen, run ),
		// `run` only uses functions that stay the same.
		// eslint-disable-next-line react-hooks/exhaustive-deps
		[ screen ]
	);
	const broken = useMemo(
		() =>
			screen.content.querySelector< HTMLElement >( '.broken-themes' ) ??
			undefined,
		[ screen ]
	);

	// The URL has the same argument as on the classic screen.
	const theme = themes.find( ( { id } ) => id === args.theme );
	const open = ( id?: string ) => {
		const { theme: _old, ...others } = args;
		void navigate( {
			to: path,
			search: ( id ? { ...others, theme: id } : others ) as any,
		} );
	};

	return (
		<Page
			className={ styles.page }
			title={ getTitle( screen ) }
			actions={
				<HeaderActions
					screen={ screen }
					actions={ getTitleActions( screen.content ) }
					hasPrimary
				/>
			}
		>
			<AdminNotices notices={ screen.notices } />
			<DataViews
				data={ data }
				fields={ fields }
				view={ view }
				onChangeView={ setView }
				actions={ actions }
				isLoading={ isBusy }
				paginationInfo={ paginationInfo }
				defaultLayouts={ LAYOUTS }
				getItemId={ getItemId }
				onClickItem={ ( { id } ) => open( id ) }
				isItemClickable={ () => true }
			/>
			{ broken && (
				<div className={ styles.content }>
					<DomContent
						element={ broken }
						className={ styles.markup }
					/>
				</div>
			) }
			{ theme && (
				<ThemeDetails
					theme={ theme }
					screen={ screen }
					onClose={ () => open() }
				/>
			) }
		</Page>
	);
}
