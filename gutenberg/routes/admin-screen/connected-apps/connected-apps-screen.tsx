import { Button as WCButton } from '@wordpress/components';
import {
	filterSortAndPaginate,
	type Action,
	type Field,
	type View,
} from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminPanel,
	AdminScreen,
	callFunction,
	refreshScreen,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import {
	AdminList,
	getItemCount,
	type ItemWords,
} from '@wordpress/routes-admin-app/list';
import { Link, Notice, Text } from '@wordpress/ui';
// eslint-disable-next-line @typescript-eslint/no-restricted-imports -- `@wordpress/element` does not have it yet.
import { useOptimistic } from 'react';
import { QuestionForm } from '../confirm-dialog';
import { ConnectApp } from '../connect-app/connect-app';
import { TurnOffQuestion } from '../connect-app/turn-off-question';
import { getItems } from '../questions';
import type { ConnectedAppsData, Connection } from './types';

const getWords = (): ItemWords => [
	/* translators: %s: Number of connected apps. */
	__( '%s app' ),
	/* translators: %s: Number of connected apps. */
	__( '%s apps' ),
];

const NameField = ( { item }: { item: Connection } ) => (
	<span className="admin-app__connected-app">
		{ item.name }
		<span className="admin-app__connected-app-origin">{ item.origin }</span>
	</span>
);
const AllowedField = ( {
	item: { allowed, asks, limits },
}: {
	item: Connection;
} ) => (
	<span className="admin-app__app-access">
		{ allowed.join( ', ' ) }
		{ asks.length > 0 && (
			<small>
				{ sprintf(
					/* translators: %s: What an app can do, such as "Delete content". */
					__( 'Asks before: %s' ),
					asks.join( ', ' )
				) }
			</small>
		) }
		{ limits.length > 0 && <small>{ limits.join( ' ' ) }</small> }
	</span>
);
const UsesField = ( { item }: { item: Connection } ) => (
	<span className="admin-app__app-uses">{ item.uses }</span>
);
const UsedField = ( { item }: { item: Connection } ) => <>{ item.usedText }</>;
const CreatedField = ( { item }: { item: Connection } ) => (
	<>{ item.createdText }</>
);

const EndsField = ( { item }: { item: Connection } ) => <>{ item.endsText }</>;

const getEndQuestion = ( items: Connection[] ) =>
	items.length === 1
		? /* translators: %s: Name of an app. */
			sprintf( __( 'End the connection with “%s”?' ), items[ 0 ].name )
		: sprintf(
				/* translators: %s: Number of apps, such as "3 apps". */
				__( 'End the connection with %s?' ),
				getItems( items.length, getWords() )
			);

/**
 * The apps that can use the accounts of this site.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_connected_apps_screen()` returned.
 */
export function ConnectedAppsScreen( {
	screen,
}: {
	screen: ConnectedAppsData;
} ) {
	const admin = useAdminScreen( screen );
	const {
		isOn,
		isSupported,
		canManage,
		isEveryone,
		stopped,
		passwordUrl,
		guide,
		limitsUrl,
		permalinks,
	} = screen;
	const total = Math.max( screen.total, screen.connections.length );
	const [ isAsking, setIsAsking ] = useState( false );
	const [ isConnecting, setIsConnecting ] = useState( false );
	// The first app is connected, and its message is still there in place of the list.
	const [ isFirst, setIsFirst ] = useState( false );
	const [ view, setView ] = useState< View >( {
		type: 'table',
		titleField: 'name',
		fields: [ 'allowed', 'uses', 'used', 'ends' ],
		sort: { field: 'created', direction: 'desc' },
		perPage: 50,
		page: 1,
	} );
	const [ connections, hide ] = useOptimistic(
		screen.connections,
		( current, ids: number[] ) =>
			current.filter( ( { id } ) => ! ids.includes( id ) )
	);

	const fields = useMemo(
		(): Field< Connection >[] => [
			{
				id: 'name',
				label: __( 'App' ),
				enableGlobalSearch: true,
				enableHiding: false,
				filterBy: false,
				getValue: ( { item } ) => `${ item.name } ${ item.origin }`,
				render: NameField,
			},
			{
				id: 'person',
				label: __( 'Person' ),
				enableGlobalSearch: true,
				filterBy: false,
			},
			{
				id: 'allowed',
				label: __( 'Can' ),
				enableSorting: false,
				filterBy: false,
				render: AllowedField,
			},
			{
				id: 'uses',
				label: __( 'Uses' ),
				filterBy: false,
				render: UsesField,
			},
			{
				id: 'used',
				type: 'integer',
				label: __( 'Last active' ),
				filterBy: false,
				render: UsedField,
			},
			{
				id: 'created',
				type: 'integer',
				label: __( 'Connected' ),
				filterBy: false,
				render: CreatedField,
			},
			{
				id: 'ends',
				type: 'integer',
				label: __( 'Ends' ),
				filterBy: false,
				render: EndsField,
			},
		],
		[]
	);

	const shownView = useMemo(
		() =>
			isEveryone
				? { ...view, fields: [ 'person', ...( view.fields ?? [] ) ] }
				: view,
		[ view, isEveryone ]
	);
	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( connections, shownView, fields ),
		[ connections, shownView, fields ]
	);

	const actions = useMemo(
		(): Action< Connection >[] => [
			{
				id: 'limits',
				label: __( 'Choose what apps may do' ),
				isEligible: () => !! limitsUrl,
				callback: ( [ { client } ] ) =>
					void admin.navigate(
						`${ limitsUrl }&who=${ encodeURIComponent(
							`apps:${ client }`
						) }`
					),
			},
			{
				id: 'end',
				label: __( 'End connection' ),
				supportsBulk: true,
				modalHeader: getEndQuestion,
				RenderModal: ( { items, closeModal } ) => (
					<QuestionForm
						text={ __(
							'The app stops working immediately. It can only come back when someone connects it again.'
						) }
						label={ __( 'End connection' ) }
						isDestructive
						closeModal={ closeModal }
						onConfirm={ () => {
							const ids = items.map( ( { id } ) => id );
							admin.change( async () => {
								hide( ids );
								await callFunction( 'connected-apps/end', ids );
								return {
									content: __( 'Connection ended.' ),
									isVisible: true,
								};
							}, __( 'The connection could not be ended.' ) );
						} }
					/>
				),
			},
		],
		[ admin, hide, limitsUrl ]
	);

	const stop = () =>
		admin.change( async () => {
			await callFunction( 'connected-apps/stop' );
			return {
				content: __( 'Connected apps are off.' ),
				isVisible: true,
			};
		}, __( 'Connected apps could not be turned off.' ) );

	const getEmpty = () => {
		if ( ! isSupported ) {
			return {
				title: __( 'This site needs HTTPS first' ),
				text: __(
					'Apps can only connect over an encrypted connection. Ask your host to turn on HTTPS, and change the address in the settings.'
				),
			};
		}
		if ( ! isOn ) {
			return {
				title: __( 'Apps can’t connect to this site' ),
				text: __(
					'When this is on, people can connect an app with their account: they log in here as always, and choose what the app may do. It can never do more than the person.'
				),
				action: canManage && (
					<WCButton
						variant="primary"
						__next40pxDefaultSize
						href="options-connectors.php"
					>
						{ __( 'Turn on' ) }
					</WCButton>
				),
			};
		}
		return {
			title: __( 'Nothing here is for apps yet' ),
			text: __(
				'When WordPress or a plugin has something that apps can use, you can connect one here.'
			),
		};
	};
	const empty = getEmpty();
	const canConnect = isSupported && isOn && !! guide?.apps.length;
	const hasList = connections.length > 0 && ! isFirst;
	const url = 'users.php?page=connected-apps';
	const everyoneUrl = `${ url }&view=everyone`;

	return (
		<AdminScreen
			admin={ admin }
			count={
				hasList
					? getItemCount( data.length, total, getWords() )
					: undefined
			}
			navigation={
				canManage && ( isOn || stopped )
					? {
							items: [
								{ label: __( 'Yours' ), href: url },
								{ label: __( 'Everyone' ), href: everyoneUrl },
							],
							currentHref: isEveryone ? everyoneUrl : url,
						}
					: undefined
			}
			actions={ [
				...( canManage && isOn
					? [
							{
								id: 'turn-off',
								label: __( 'Turn off' ),
								onClick: () => setIsAsking( true ),
							},
						]
					: [] ),
				...( canConnect && hasList
					? [
							{
								id: 'connect',
								label: __( 'Connect an app' ),
								isPrimary: true,
								hasPlus: true,
								onClick: () => setIsConnecting( true ),
							},
						]
					: [] ),
			] }
			panels={
				canConnect && hasList && isConnecting ? (
					<AdminPanel
						title={ __( 'Connect an app' ) }
						width="details"
						hasPadding
						canClose
						isOpen
						takesFocus
						onClose={ () => setIsConnecting( false ) }
					>
						<ConnectApp
							guide={ guide }
							onConnected={ refreshScreen }
						>
							<WCButton
								variant="secondary"
								__next40pxDefaultSize
								onClick={ () => setIsConnecting( false ) }
							>
								{ __( 'Done' ) }
							</WCButton>
						</ConnectApp>
					</AdminPanel>
				) : undefined
			}
		>
			{ permalinks && (
				<div className="admin-app__connected-apps-notice">
					<Notice.Root intent="warning">
						<Notice.Description>
							{ __(
								'Some apps do not find the login of this site, because it has plain permalinks.'
							) }{ ' ' }
							<Link href={ permalinks }>
								{ __( 'Change permalinks' ) }
							</Link>
						</Notice.Description>
					</Notice.Root>
				</div>
			) }
			{ canConnect && ! hasList && (
				<div className="admin-app__connect-page">
					<ConnectApp
						guide={ guide }
						intro={
							<div className="admin-app__connect-intro">
								{ isEveryone && (
									<p>
										{ __(
											'Nobody has connected an app yet.'
										) }
									</p>
								) }
								<Text variant="heading-lg" render={ <h2 /> }>
									{ __( 'Connect an app' ) }
								</Text>
								<p>
									{ __(
										'An AI app can then write a draft for you here, for example. You log in on this site and choose what the app may do.'
									) }
								</p>
							</div>
						}
						onConnected={ () => {
							setIsFirst( true );
							void refreshScreen();
						} }
					>
						<WCButton
							variant="secondary"
							__next40pxDefaultSize
							onClick={ () => setIsFirst( false ) }
						>
							{ __( 'See connected apps' ) }
						</WCButton>
					</ConnectApp>
				</div>
			) }
			{ hasList && (
				<AdminList
					data={ data }
					fields={ fields }
					view={ shownView }
					onChangeView={ ( next ) =>
						setView( {
							...next,
							fields: next.fields?.filter(
								( field ) => field !== 'person'
							),
						} )
					}
					actions={ actions }
					paginationInfo={ paginationInfo }
					defaultLayouts={ { table: {} } }
					getItemId={ ( { id } ) => String( id ) }
					phoneFields={ () =>
						isEveryone ? [ 'person', 'allowed' ] : [ 'allowed' ]
					}
					searchLabel={ __( 'Search apps' ) }
					itemWords={ getWords() }
				/>
			) }
			{ ! hasList && ! canConnect && (
				<Empty title={ empty.title } text={ empty.text }>
					{ empty.action }
				</Empty>
			) }
			{ isAsking && (
				<TurnOffQuestion
					passwordsUrl={ passwordUrl }
					onConfirm={ stop }
					onClose={ () => setIsAsking( false ) }
				/>
			) }
		</AdminScreen>
	);
}
