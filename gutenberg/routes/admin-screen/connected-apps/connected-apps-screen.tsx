import { Button as WCButton } from '@wordpress/components';
import {
	filterSortAndPaginate,
	type Action,
	type Field,
	type View,
} from '@wordpress/dataviews';
import {
	createInterpolateElement,
	useMemo,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	callFunction,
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
import { ConfirmDialog, QuestionForm } from '../confirm-dialog';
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
		limitsUrl,
		permalinks,
	} = screen;
	const total = Math.max( screen.total, screen.connections.length );
	const [ isAsking, setIsAsking ] = useState( false );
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
			{ id: 'uses', label: __( 'Uses' ), filterBy: false },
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

	const turnOn = ( value: boolean ) =>
		admin.change( async () => {
			await callFunction( 'connected-apps/turn-on', value );
			return {
				content: value
					? __( 'People can connect apps now.' )
					: __( 'Connected apps are stopped.' ),
				isVisible: true,
			};
		}, __( 'The setting could not be saved.' ) );

	const allow = () => ( stopped ? setIsAsking( true ) : turnOn( true ) );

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
				action: (
					<WCButton
						variant="primary"
						__next40pxDefaultSize
						isBusy={ admin.isChanging }
						onClick={ allow }
					>
						{ __( 'Allow connections' ) }
					</WCButton>
				),
			};
		}
		return {
			title: __( 'No connected apps yet' ),
			text: __(
				'Add the address of this site in an app that supports it. It leads you here to log in and to choose what it may do.'
			),
		};
	};
	const empty = getEmpty();
	const url = 'users.php?page=connected-apps';
	const everyoneUrl = `${ url }&view=everyone`;

	return (
		<AdminScreen
			admin={ admin }
			count={
				connections.length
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
			actions={
				canManage && ( isOn || connections.length )
					? [
							isOn
								? {
										id: 'turn-off',
										label: __( 'Stop all apps' ),
										onClick: () => setIsAsking( true ),
									}
								: {
										id: 'turn-on',
										label: __( 'Allow connections' ),
										isPrimary: true,
										onClick: allow,
									},
						]
					: []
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
			{ connections.length ? (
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
			) : (
				<Empty title={ empty.title } text={ empty.text }>
					{ empty.action }
				</Empty>
			) }
			{ isAsking && isOn && (
				<ConfirmDialog
					title={ __( 'Stop all apps?' ) }
					label={ __( 'Stop all apps' ) }
					text={ __(
						'The connections work again when you allow them again. End a connection to stop an app for good.'
					) }
					isDestructive
					onConfirm={ () => turnOn( false ) }
					onClose={ () => setIsAsking( false ) }
				>
					<Text>
						{ __( 'All connected apps stop immediately.' ) }
					</Text>
					{ passwordUrl && (
						<Text>
							{ createInterpolateElement(
								__(
									'Apps that use an application password can still use the REST API. <a>Remove the password in the profile</a> to stop them.'
								),
								{ a: <Link href={ passwordUrl } /> }
							) }
						</Text>
					) }
				</ConfirmDialog>
			) }
			{ isAsking && ! isOn && (
				<ConfirmDialog
					title={ __( 'Allow connections again?' ) }
					label={ __( 'Allow connections' ) }
					text={ sprintf(
						/* translators: %s: Number of apps, such as "3 apps". */
						__(
							'This includes the connections from before, with %s. End those that you do not want first.'
						),
						getItems( stopped, getWords() )
					) }
					onConfirm={ () => turnOn( true ) }
					onClose={ () => setIsAsking( false ) }
				/>
			) }
		</AdminScreen>
	);
}
