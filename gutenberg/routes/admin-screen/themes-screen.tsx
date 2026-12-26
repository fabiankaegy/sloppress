import { Button as WCButton } from '@wordpress/components';
import {
	filterSortAndPaginate,
	type Action,
	type Field,
	type SupportedLayouts,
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
import {
	AdminList,
	getItemCount,
	type ItemWords,
} from '@wordpress/routes-admin-app/list';
import { Badge, Text } from '@wordpress/ui';
import { ActionDialog } from './action-dialog';
import { ConfirmDialog, QuestionForm } from './confirm-dialog';
import { getByline, Screenshot, ThemeLine } from './directory/theme-card';
import { ThemeDrawer } from './directory/theme-details';
import {
	CANNOT_BE_UNDONE,
	getActivateQuestion,
	getDeleteQuestion,
} from './questions';
import { ServerHtml } from './server-html';
import type { Screen, ThemeData } from './types';
import { runUpdates } from './updates';

/** What the items are. */
const getWords = (): ItemWords => [
	/* translators: %s: Number of themes. */
	__( '%s theme' ),
	/* translators: %s: Number of themes. */
	__( '%s themes' ),
];

// Who made a theme and its version are in the details, and in the table.
const LAYOUTS = {
	grid: {
		fields: [ 'status' ],
		layout: {
			badgeFields: [ 'status' ],
			previewSize: 290,
			aspectRatio: '4/3',
			hasFrame: true,
		},
	},
	table: { fields: [ 'status', 'version', 'author' ], layout: {} },
} satisfies SupportedLayouts;

const DEFAULT_VIEW: View = {
	type: 'grid',
	titleField: 'name',
	mediaField: 'screenshot',
	descriptionField: 'description',
	page: 1,
	perPage: 100,
	filters: [],
	...LAYOUTS.grid,
};

const getItemId = ( { id }: ThemeData ) => id;
const getPhoneFields = () => [ 'status' ];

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
		render: ( { item } ) => <ThemeLine theme={ item } />,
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
 * Everything that WordPress knows about an installed theme.
 *
 * @param props
 * @param props.theme      The theme, or undefined when the drawer is closed.
 * @param props.isBusy     Whether the server works on something.
 * @param props.onActivate Asks before the theme becomes the one of the site.
 * @param props.onClose    Closes the drawer.
 */
function ThemeDetails( {
	theme,
	isBusy,
	onActivate,
	onClose,
}: {
	theme?: ThemeData;
	isBusy: boolean;
	onActivate: () => void;
	onClose: () => void;
} ) {
	const { activate, customize } = theme?.actions ?? {};
	return (
		<ThemeDrawer
			onClose={ onClose }
			content={
				theme && {
					...theme,
					author: theme.author && (
						<Author
							item={ {
								...theme,
								author: getByline( theme.author ),
							} }
						/>
					),
					facts: [
						[ __( 'Version' ), theme.version ],
						[ __( 'New version' ), theme.newVersion ],
						[ __( 'Parent theme' ), theme.parent ],
					],
					features: theme.tags && <p>{ theme.tags }</p>,
					footer: (
						<>
							{ theme.isActive && (
								<Badge>{ _x( 'Active', 'theme' ) }</Badge>
							) }
							{ customize && (
								<WCButton
									variant="secondary"
									size="compact"
									href={ customize }
								>
									{ theme.isActive
										? __( 'Customize' )
										: __( 'Live preview' ) }
								</WCButton>
							) }
							{ activate && (
								<WCButton
									variant="primary"
									size="compact"
									isBusy={ isBusy }
									disabled={ isBusy }
									accessibleWhenDisabled
									onClick={ onActivate }
								>
									{ __( 'Activate' ) }
								</WCButton>
							) }
						</>
					),
				}
			}
		/>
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
		modalHeader: ( [ { name } ] ) => getActivateQuestion( name ).title,
		modalSize: 'small',
		modalFocusOnMount: 'firstContentElement',
		RenderModal: ( { items: [ { name, actions } ], closeModal } ) => (
			<QuestionForm
				{ ...getActivateQuestion( name ) }
				closeModal={ closeModal }
				onConfirm={ () =>
					submit( ( send ) => send( actions.activate! ) )
				}
			/>
		),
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
		modalHeader: ( [ { name } ] ) => getDeleteQuestion( [ name ] ),
		modalSize: 'small',
		modalFocusOnMount: 'firstContentElement',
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
				<Text>{ CANNOT_BE_UNDONE() }</Text>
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
	// Not on the server, because a drawer needs the page.
	useEffect( () => setOpenId( screen.args.theme ), [ screen ] );
	const [ activation, setActivation ] = useState< ThemeData >();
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
		<AdminScreen
			admin={ admin }
			count={
				paginationInfo.totalItems
					? getItemCount(
							data.length,
							paginationInfo.totalItems,
							getWords()
						)
					: undefined
			}
		>
			<div className="admin-app__themes">
				<AdminList
					data={ data }
					fields={ fields }
					view={ view }
					onChangeView={ setView }
					actions={ actions }
					phoneFields={ getPhoneFields }
					isLoading={ isNavigating }
					allItems={ themes.length }
					searchLabel={ __( 'Search themes' ) }
					itemWords={ getWords() }
					emptyTitle={ __( 'No themes found' ) }
					emptyAction={ screen.primaryAction }
					paginationInfo={ paginationInfo }
					defaultLayouts={ LAYOUTS }
					getItemId={ getItemId }
					onClickItem={ ( { id } ) => open( id ) }
					isItemClickable={ () => true }
				/>
			</div>
			{ screen.html && (
				<div className="admin-app__content is-page">
					<ServerHtml html={ screen.html } />
				</div>
			) }
			<ThemeDetails
				theme={ theme }
				isBusy={ isNavigating }
				onActivate={ () => {
					// The drawer would be on top of the question.
					open();
					setActivation( theme );
				} }
				onClose={ () => open() }
			/>
			{ activation && (
				<ConfirmDialog
					{ ...getActivateQuestion( activation.name ) }
					onClose={ () => setActivation( undefined ) }
					onConfirm={ () =>
						submit( ( send ) =>
							send( activation.actions.activate! )
						)
					}
				/>
			) }
		</AdminScreen>
	);
}
