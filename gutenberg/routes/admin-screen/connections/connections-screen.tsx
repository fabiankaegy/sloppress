import { Button as WCButton } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AdminPanel,
	AdminScreen,
	refreshScreen,
	replaceAddress,
	RequestError,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import { InputControl, Link, Notice, Text } from '@wordpress/ui';
// eslint-disable-next-line @typescript-eslint/no-restricted-imports -- `@wordpress/element` does not have it yet.
import { useOptimistic } from 'react';
import { ConnectApp } from '../connect-app/connect-app';
import { TurnOffQuestion } from '../connect-app/turn-off-question';
import { TurnOnQuestion } from '../connect-app/turn-on-question';
import type { OnLimit } from './access';
import { AppDetails, BackToList, EndButton, Questions } from './app-details';
import { applyEdits, getGroupState } from './choices';
import { ConnectorPanel } from './connector-panel';
import {
	checkConnectors,
	chooseConnector,
	endConnection,
	saveApp,
	saveConnector,
	saveLimits,
	turnOnApps,
} from './functions';
import type { Edits, Limits, Person as LimitedPerson } from './limit-types';
import { LimitsPanel } from './limits-panel';
import { AddRow, Chevron, Logo, PanelTitle, Person } from './parts';
import { ServicePanel } from './service-panel';
import {
	isInUse,
	PluginServices,
	ServiceOffers,
	ServiceRow,
	useSetUp,
} from './services';
import type {
	Connection,
	ConnectionsData,
	Connector,
	Credentials,
	ServiceUse,
} from './types';
import { getPossible, UsePanel, UseRow } from './use-panel';
import { usePluginConnectors } from './use-plugin-connectors';

/** With fewer apps, there is nothing to search. */
const MIN_FOR_SEARCH = 11;

/** How many apps show at first. */
const MAX_APPS = 50;

/**
 * What an app does with the content, in a few words. The app itself asks, and WordPress can not check that, so nothing here
 * promises it.
 *
 * @param connection       The app.
 * @param connection.level The most that it does.
 */
const getSummary = ( { level }: Connection ) =>
	( {
		live: __( 'Changes what visitors see without asking' ),
		draft: __( 'Edits drafts, told to ask before visitors see a change' ),
		review: __( 'Edits drafts, never what visitors see' ),
		ask: __( 'Told to ask before each change' ),
		read: __( 'Only reads' ),
		none: __( 'Nothing' ),
	} )[ level ];

/**
 * An app in the list.
 *
 * @param props
 * @param props.connection The app.
 * @param props.isOpen     Whether its panel is open.
 * @param props.onClick    Opens and closes the panel.
 * @param props.onAnswered Called when an answer to the app counts.
 */
function AppRow( {
	connection,
	isOpen,
	onClick,
	onAnswered,
}: {
	connection: Connection;
	isOpen: boolean;
	onClick: () => void;
	onAnswered: () => void;
} ) {
	const { name, logo, origin, last, usedText, person } = connection;
	return (
		<li>
			<button
				type="button"
				className={ `admin-app__connections-row${
					isOpen ? ' is-current' : ''
				}` }
				aria-expanded={ isOpen }
				onClick={ onClick }
			>
				<Logo name={ name } logo={ logo } />
				<span className="admin-app__connections-name">
					<strong dir="auto">{ name }</strong>
					<small>{ origin }</small>
				</span>
				<span className="admin-app__connections-cell">
					{ getSummary( connection ) }
				</span>
				<span className="admin-app__connections-cell">
					{ last ? (
						<>
							<span dir="auto">{ last.text }</span>
							<small>{ last.time }</small>
						</>
					) : (
						<>
							<span>{ __( 'Changed nothing in 30 days' ) }</span>
							<small>
								{ sprintf(
									/* translators: %s: Time, such as "2 hours ago". */
									__( 'Last active: %s' ),
									usedText
								) }
							</small>
						</>
					) }
				</span>
				<span className="admin-app__connections-by">
					<Person person={ person } />
				</span>
				<Chevron />
			</button>
			<Questions connection={ connection } onAnswered={ onAnswered } />
		</li>
	);
}

function GroupHeader( {
	title,
	columns = [],
	children,
}: {
	title: string;
	columns?: string[];
	children?: React.ReactNode;
} ) {
	return (
		<header className="admin-app__connections-header">
			<Text variant="heading-lg" render={ <h2 /> }>
				{ title }
			</Text>
			{ columns.map( ( label ) => (
				<span
					key={ label }
					className="admin-app__connections-column"
					aria-hidden="true"
				>
					{ label }
				</span>
			) ) }
			{ children && (
				<p className="admin-app__connections-quiet">{ children }</p>
			) }
		</header>
	);
}

/**
 * What every app may do with the content at most, in the words of the choice.
 *
 * @param limits All limits.
 */
function getMost( limits: Limits ) {
	const { people, groups, choices, abilities } = limits;
	const [ everyone ] = people;
	const { chosen, inherited } = getGroupState(
		everyone,
		everyone.settings,
		everyone.settings,
		groups[ 0 ],
		choices,
		abilities
	);
	return ( chosen ?? inherited )?.label ?? '';
}

/**
 * Settings → Connections: the apps that use this site, with what they may do and did, and the services that this site uses.
 * People who can not manage the site have their own apps here, next to their profile.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_connections_screen()` returned.
 */
export function ConnectionsScreen( { screen }: { screen: ConnectionsData } ) {
	const { apps, services, canManage, url } = screen;
	const { connections, guide } = apps;
	const admin = useAdminScreen( screen );
	const { change, changeInBackground, isChanging } = admin;
	const [ limits, showLimit ] = useOptimistic(
		screen.limits,
		(
			current,
			{
				person,
				edits,
			}: { person: Pick< LimitedPerson, 'scope' | 'id' >; edits: Edits }
		) =>
			current && {
				...current,
				people: current.people.map( ( item ) =>
					item.scope === person.scope && item.id === person.id
						? {
								...item,
								settings: applyEdits( item.settings, edits ),
							}
						: item
				),
			}
	);
	const [ shown, hide ] = useOptimistic(
		connections,
		( current, id: number ) => current.filter( ( item ) => item.id !== id )
	);

	// An address from before says which app it is, and not which connection.
	const [ openId, setOpenId ] = useState( () => {
		const client = screen.open.startsWith( 'apps:' )
			? screen.open.slice( 5 )
			: '';
		const found =
			client && connections.find( ( item ) => item.client === client );
		if ( found ) {
			return `app:${ found.id }`;
		}
		// Someone comes back from the login at a service.
		return services?.open ? `connector:${ services.open }` : screen.open;
	} );
	const [ startWith, setStartWith ] = useState( guide?.current ?? '' );
	const [ search, setSearch ] = useState( '' );
	const [ showsAll, setShowsAll ] = useState( false );
	const [ isAskingOff, setIsAskingOff ] = useState( false );
	const [ isAskingOn, setIsAskingOn ] = useState( false );
	const [ problem, setProblem ] = useState< string | null >(
		services?.loginProblem || null
	);

	const getUrl = ( args: Record< string, string > ) =>
		`${ url }${ url.includes( '?' ) ? '&' : '?' }${ new URLSearchParams(
			args
		) }`;
	const open = ( id: string ) => {
		setProblem( null );
		setOpenId( id );
		if ( ! screen.app ) {
			replaceAddress( id ? getUrl( { open: id } ) : url );
		}
	};
	const toggle = ( id: string ) => open( openId === id ? '' : id );
	const close = () => open( '' );
	const refresh = () => void refreshScreen().catch( () => {} );

	const { busy, setUp } = useSetUp( admin, ( id ) =>
		open( `connector:${ id }` )
	);
	const inJavaScript = usePluginConnectors();

	// The screen is there before the services answered.
	const old = ( services?.connectors ?? [] )
		.filter( ( { service: item } ) => item?.isOld )
		.map( ( { id } ) => id )
		.join();
	useEffect( () => {
		if ( old ) {
			void changeInBackground( () =>
				checkConnectors( old.split( ',' ) )
			);
		}
	}, [ old, changeInBackground ] );

	const onLimit: OnLimit = ( { scope, id }, edits ) =>
		void change( async () => {
			showLimit( { person: { scope, id }, edits } );
			await saveLimits( { scope, id }, edits );
			return { content: __( 'Limits saved.' ), isVisible: true };
		}, __( 'The limits could not be saved.' ) );
	const end = ( { id }: Connection ) =>
		change( async () => {
			hide( id );
			await endConnection( id );
			close();
			return { content: __( 'Connection ended.' ), isVisible: true };
		}, __( 'The connection could not be ended.' ) );
	const turn = ( isOn: boolean ) =>
		change( async () => {
			await turnOnApps( isOn );
			close();
			return {
				content: isOn
					? __( 'Connected apps are on.' )
					: __( 'Connected apps are off.' ),
				isVisible: true,
			};
		}, __( 'The setting could not be saved.' ) );
	const save = ( { id, name }: Connector, value: Credentials ) =>
		change( async () => {
			setProblem( null );
			try {
				await saveConnector( id, value );
			} catch ( error ) {
				setProblem(
					error instanceof RequestError
						? error.message
						: __( 'The key could not be saved. Reload the page.' )
				);
				return undefined;
			}
			if ( value !== '' ) {
				close();
			}
			// The list and the panel say it.
			return {
				content:
					value === ''
						? /* translators: %s: Name of a service. */
							sprintf( __( 'Disconnected from %s.' ), name )
						: /* translators: %s: Name of a service. */
							sprintf( __( 'Connected to %s.' ), name ),
				isVisible: true,
			};
		} );

	const saveService = async ( { id, name }: Connector, key: string ) => {
		let isSaved = false;
		await change( async () => {
			setProblem( null );
			let state: string | null;
			try {
				state = await saveConnector( id, key );
				isSaved = true;
			} catch ( error ) {
				setProblem(
					error instanceof RequestError
						? error.message
						: __( 'The key could not be saved. Reload the page.' )
				);
				return undefined;
			}
			// The panel stays, because it says if the service answered, and with which account.
			let content: string;
			if ( ! key ) {
				/* translators: %s: Name of a service. */
				content = sprintf( __( 'Disconnected from %s.' ), name );
			} else if ( state === 'connected' ) {
				/* translators: %s: Name of a service. */
				content = sprintf( __( 'Connected to %s.' ), name );
			} else {
				content = sprintf(
					/* translators: %s: Name of a service. */
					__( 'Saved the key for %s, which did not answer.' ),
					name
				);
			}
			return { content, isVisible: true };
		} );
		return isSaved;
	};
	const choose = ( use: ServiceUse, id: string ) =>
		change( async () => {
			await chooseConnector( use.name, id );
			close();
			return { content: __( 'Saved' ), isVisible: true };
		}, __( 'The setting could not be saved.' ) );

	const isManaged = canManage && ( apps.isOn || apps.total > 0 );
	const questions = (
		<>
			{ isAskingOff && (
				<TurnOffQuestion
					passwordsUrl={ apps.passwordUrl }
					onConfirm={ async () => {
						await turn( false );
						setIsAskingOff( false );
					} }
					onClose={ () => setIsAskingOff( false ) }
				/>
			) }
			{ isAskingOn && (
				<TurnOnQuestion
					connections={ apps.total }
					onConfirm={ async () => {
						await turn( true );
						setIsAskingOn( false );
					} }
					onClose={ () => setIsAskingOn( false ) }
				/>
			) }
		</>
	);

	if ( screen.app ) {
		const connection = shown.find( ( { id } ) => id === screen.app );
		return (
			<AdminScreen
				admin={ admin }
				footer={
					connection && (
						<EndButton
							connection={ connection }
							isBusy={ isChanging }
							onEnd={ async () => {
								if ( await end( connection ) ) {
									void admin.navigate( url );
								}
							} }
						/>
					)
				}
			>
				{ connection ? (
					<AppDetails
						key={ connection.id }
						connection={ connection }
						apps={ apps }
						limits={ limits }
						admin={ admin }
						changes={ screen.changes }
						onLimit={ onLimit }
						onAnswered={ refresh }
					/>
				) : (
					<Empty
						title={ __( 'Not connected anymore' ) }
						text={ __(
							'Someone ended the connection, or nobody used it for a long time.'
						) }
					>
						<BackToList url={ url } />
					</Empty>
				) }
			</AdminScreen>
		);
	}

	const words = search.trim().toLocaleLowerCase();
	const found = words
		? shown.filter( ( { name, origin, person } ) =>
				`${ name } ${ origin } ${ person.name }`
					.toLocaleLowerCase()
					.includes( words )
			)
		: // What waits for somebody comes first, and then what was used last.
			shown.toSorted(
				( one, other ) =>
					Number( other.questions.length > 0 ) -
						Number( one.questions.length > 0 ) ||
					other.used - one.used
			);
	const listed = showsAll ? found : found.slice( 0, MAX_APPS );

	const connectors = ( services?.connectors ?? [] ).map( ( connector ) => {
		const custom = inJavaScript.get( connector.slug );
		return {
			...connector,
			name: custom?.name ?? connector.name,
			description: custom?.description ?? connector.description,
			logo: custom?.logo,
			isCustom: !! custom?.render,
		};
	} );
	const known = new Set( connectors.map( ( { slug } ) => slug ) );
	const others = services
		? Array.from( inJavaScript.values() ).filter(
				( { slug, render } ) => render && ! known.has( slug )
			)
		: [];
	const custom = connectors.filter( ( { isCustom } ) => isCustom );
	const ofWordPress = connectors.filter( ( { isCustom } ) => ! isCustom );
	const used = ofWordPress.filter( isInUse );
	const offers = ofWordPress.filter( ( service ) => ! isInUse( service ) );
	const serviceOffers = services && (
		<ServiceOffers
			services={ services }
			offers={ offers }
			setUp={ setUp }
			busy={ busy }
			onConnect={ ( id ) => open( `connector:${ id }` ) }
		/>
	);

	const uses = services?.uses ?? [];
	// What has a service is in the row of that service.
	const needs = uses.filter( ( use ) => use.problem !== '' );
	const openedUse = uses.find( ( { name } ) => openId === `use:${ name }` );
	const getUsedFor = ( { id, service: item }: Connector ) =>
		uses.filter(
			( use ) =>
				use.connector === id ||
				( use.asksPerson &&
					! use.connector &&
					item &&
					item.state !== 'none' &&
					use.possible.includes( id ) )
		);

	const canConnect = apps.isOn && apps.isSupported && !! guide?.apps.length;
	const app = shown.find( ( { id } ) => openId === `app:${ id }` );
	const service = connectors.find(
		( item ) =>
			openId === `connector:${ item.id }` &&
			item.method !== 'none' &&
			( ! item.plugin || item.plugin.state === 'active' )
	);
	const isLimit = openId === 'everyone' || /^(roles|apps):/.test( openId );

	let panel;
	if ( app ) {
		panel = (
			<AdminPanel
				key={ app.id }
				title={ app.name }
				heading={ <PanelTitle name={ app.name } logo={ app.logo } /> }
				width="details"
				hasPadding
				canClose
				isOpen
				takesFocus
				onClose={ close }
				footer={
					<EndButton
						connection={ app }
						isBusy={ isChanging }
						onEnd={ () => void end( app ) }
					/>
				}
			>
				<AppDetails
					connection={ app }
					apps={ apps }
					limits={ limits }
					admin={ admin }
					moreUrl={ getUrl( { app: String( app.id ) } ) }
					onLimit={ onLimit }
					onAnswered={ refresh }
				/>
			</AdminPanel>
		);
	} else if ( limits && isLimit ) {
		panel = (
			<LimitsPanel
				key={ openId }
				limits={ limits }
				who={ openId }
				known={ connections.map( ( { client } ) => client ) }
				onOpen={ open }
				onLimit={ onLimit }
				onClose={ close }
			/>
		);
	} else if ( openedUse ) {
		panel = (
			<UsePanel
				key={ openedUse.name }
				use={ openedUse }
				services={ connectors }
				isBusy={ isChanging }
				onSave={ ( id ) => void choose( openedUse, id ) }
				onClose={ close }
			/>
		);
	} else if ( service?.service ) {
		panel = (
			<ServicePanel
				key={ `${ service.id } ${ service.service.state } ${ service.service.login?.appId }` }
				connector={ service }
				problem={ problem }
				isBusy={ isChanging }
				usedFor={ getUsedFor( service ).map( ( use ) => ( {
					label: use.label,
					hint: use.connector
						? undefined
						: __( 'when someone chooses it' ),
					onChange:
						use.connector &&
						! use.asksPerson &&
						getPossible( use, connectors ).length > 1
							? () => open( `use:${ use.name }` )
							: undefined,
				} ) ) }
				onSave={ ( key ) => saveService( service, key ) }
				onSaveApp={ ( appId, secret ) =>
					void change( () => saveApp( service.id, appId, secret ) )
				}
				onCheck={ () =>
					void change( () => checkConnectors( [ service.id ] ) )
				}
				onClose={ close }
			/>
		);
	} else if ( service ) {
		panel = (
			<ConnectorPanel
				key={ `${ service.id } ${ service.keySource }` }
				connector={ service }
				problem={ problem }
				isBusy={ isChanging }
				onSave={ ( value ) => void save( service, value ) }
				onClose={ close }
			/>
		);
	} else if ( openId === 'services' && used.length > 0 ) {
		panel = (
			<AdminPanel
				title={ __( 'Add a service' ) }
				width="details"
				hasPadding
				canClose
				isOpen
				takesFocus
				onClose={ close }
			>
				<div className="admin-app__connections-details">
					{ serviceOffers }
				</div>
			</AdminPanel>
		);
	} else if ( openId === 'connect' && canConnect ) {
		panel = (
			<AdminPanel
				key={ startWith }
				title={ __( 'Connect an app' ) }
				width="details"
				hasPadding
				canClose
				isOpen
				takesFocus
				onClose={ close }
			>
				<ConnectApp
					guide={ { ...guide, current: startWith || guide.current } }
					onConnected={ refresh }
				>
					<WCButton
						variant="secondary"
						__next40pxDefaultSize
						onClick={ close }
					>
						{ __( 'Done' ) }
					</WCButton>
				</ConnectApp>
			</AdminPanel>
		);
	}

	const getEmpty = () => {
		if ( ! apps.isSupported ) {
			return __(
				'Apps can only connect over an encrypted connection. Ask your host to turn on HTTPS, and change the address in the settings.'
			);
		}
		if ( ! apps.isOn ) {
			return __(
				'When this is on, people can connect an app with their account: they log in here as always, and choose what the app may do. It can never do more than the person.'
			);
		}
		return canConnect
			? __( 'None yet. One can write a draft for you here, for example.' )
			: __(
					'When WordPress or a plugin has something that apps can use, you can connect one here.'
				);
	};
	const turnOn = canManage && ! apps.isOn && apps.isSupported && (
		<WCButton
			variant="primary"
			__next40pxDefaultSize
			isBusy={ isChanging }
			disabled={ isChanging }
			accessibleWhenDisabled
			onClick={ () =>
				apps.total ? setIsAskingOn( true ) : void turn( true )
			}
			aria-label={ __( 'Turn on connected apps' ) }
		>
			{ __( 'Turn on' ) }
		</WCButton>
	);
	const isStart = ! shown.length && ! used.length;

	return (
		<AdminScreen
			admin={ admin }
			panels={ panel }
			actions={
				isManaged && apps.isOn
					? [
							{
								id: 'turn-off',
								label: __( 'Turn off connected apps' ),
								onClick: () => setIsAskingOff( true ),
							},
						]
					: []
			}
		>
			{ questions }
			<div
				className={ `admin-app__connections${
					isStart ? ' is-start' : ''
				}${ canManage ? '' : ' is-own' }` }
			>
				{ apps.permalinks && (
					<Notice.Root intent="warning">
						<Notice.Description>
							{ __(
								'Some apps do not find the login of this site, because it has plain permalinks.'
							) }{ ' ' }
							<Link href={ apps.permalinks }>
								{ __( 'Change permalinks' ) }
							</Link>
						</Notice.Description>
					</Notice.Root>
				) }
				<section
					className="admin-app__connections-list"
					aria-label={ __( 'Apps that use this site' ) }
				>
					<GroupHeader
						title={ __( 'Apps that use this site' ) }
						columns={
							shown.length
								? [
										__( 'What it may do' ),
										__( 'What it did last' ),
										__( 'Connected by' ),
									]
								: []
						}
					>
						{ ! shown.length && getEmpty() }
					</GroupHeader>
					{ ! shown.length && turnOn && <div>{ turnOn }</div> }
					{ shown.length > 0 && ! apps.isOn && (
						<Notice.Root intent="info">
							<Notice.Description>
								{ __(
									'Connected apps are off. These connections work again when they are turned on, unless you end them.'
								) }
							</Notice.Description>
							{ turnOn && (
								<Notice.Actions>{ turnOn }</Notice.Actions>
							) }
						</Notice.Root>
					) }
					{ shown.length >= MIN_FOR_SEARCH && (
						<InputControl
							className="admin-app__connections-search"
							label={ __( 'Search apps' ) }
							hideLabelFromVision
							type="search"
							placeholder={ __( 'Search apps' ) }
							value={ search }
							onValueChange={ setSearch }
						/>
					) }
					{ shown.length > 0 && (
						<ul>
							{ listed.map( ( connection ) => (
								<AppRow
									key={ connection.id }
									connection={ connection }
									isOpen={ app === connection }
									onClick={ () =>
										toggle( `app:${ connection.id }` )
									}
									onAnswered={ refresh }
								/>
							) ) }
							{ canConnect && (
								<AddRow
									label={ __( 'Connect an app' ) }
									isOpen={ openId === 'connect' }
									onClick={ () => toggle( 'connect' ) }
								/>
							) }
						</ul>
					) }
					<div aria-live="polite">
						{ words && (
							<p className="admin-app__connections-quiet">
								{ found.length
									? sprintf(
											/* translators: %s: Number of apps. */
											_n(
												'%s app',
												'%s apps',
												found.length
											),
											found.length.toLocaleString()
										)
									: sprintf(
											/* translators: %s: What someone searches for. */
											__( 'Nothing matches “%s”.' ),
											search
										) }
							</p>
						) }
					</div>
					{ found.length > listed.length && (
						<div>
							<WCButton
								variant="secondary"
								__next40pxDefaultSize
								onClick={ () => setShowsAll( true ) }
							>
								{ sprintf(
									/* translators: %s: Number of apps. */
									__( 'Show all %s' ),
									found.length.toLocaleString()
								) }
							</WCButton>
						</div>
					) }
					{ apps.total > connections.length && (
						<p className="admin-app__connections-quiet">
							{ sprintf(
								/* translators: %s: Number of connections. */
								__( 'These are the newest %s connections.' ),
								connections.length.toLocaleString()
							) }
						</p>
					) }
					{ ! shown.length && canConnect && (
						<ul className="admin-app__connections-offers">
							{ guide.apps.map( ( item ) => (
								<li key={ item.id }>
									<Logo
										name={ item.name }
										logo={ item.logo }
									/>
									<span className="admin-app__connections-name">
										<strong>{ item.name }</strong>
										<small>
											{ item.problem
												? __( 'Can’t reach this site' )
												: item.about }
										</small>
									</span>
									<WCButton
										variant="secondary"
										size="compact"
										aria-label={ sprintf(
											/* translators: %s: Name of a service. */
											__( 'Connect %s' ),
											item.name
										) }
										onClick={ () => {
											setStartWith( item.id );
											open( 'connect' );
										} }
									>
										{ __( 'Connect' ) }
									</WCButton>
								</li>
							) ) }
						</ul>
					) }
					{ limits && ( apps.isOn || shown.length > 0 ) && (
						<p className="admin-app__connections-most">
							{ sprintf(
								/* translators: %s: What apps may do with content, such as "Only read". */
								__( 'Every app at most: %s' ),
								getMost( limits )
							) }{ ' ' }
							<WCButton
								variant="link"
								aria-expanded={ isLimit }
								aria-label={ __(
									'Change what every app may do at most'
								) }
								onClick={ () =>
									isLimit ? close() : open( 'everyone' )
								}
							>
								{ __( 'Change' ) }
							</WCButton>
						</p>
					) }
				</section>
				{ services && (
					<section
						className="admin-app__connections-list"
						aria-label={ __( 'Services this site uses' ) }
					>
						<GroupHeader
							title={ __( 'Services this site uses' ) }
							columns={
								used.length + needs.length
									? [
											__( 'What it is for' ),
											__( 'State' ),
											__( 'Connected by' ),
										]
									: []
							}
						>
							{ ! used.length &&
								! needs.length &&
								! custom.length &&
								! others.length &&
								__(
									'None yet. One can write alternative texts for images, for example.'
								) }
						</GroupHeader>
						{ used.length + needs.length > 0 && (
							<ul>
								{ used.map( ( item ) => (
									<ServiceRow
										key={ item.id }
										service={ item }
										usedFor={ getUsedFor( item ).map(
											( { label } ) => label
										) }
										isOpen={ service === item }
										onClick={ () =>
											toggle( `connector:${ item.id }` )
										}
									/>
								) ) }
								{ needs.map( ( use ) => {
									// With a service that can do it, someone chooses. Otherwise, they add one.
									let id = '';
									if (
										getPossible( use, connectors ).length
									) {
										id = `use:${ use.name }`;
									} else if ( used.length ) {
										id = 'services';
									}
									return (
										<UseRow
											key={ use.name }
											use={ use }
											services={ connectors }
											isOpen={ !! id && openId === id }
											onClick={
												id
													? () => toggle( id )
													: undefined
											}
										/>
									);
								} ) }
								{ used.length > 0 && (
									<AddRow
										label={ __( 'Add a service' ) }
										isOpen={ openId === 'services' }
										onClick={ () => toggle( 'services' ) }
									/>
								) }
							</ul>
						) }
						<PluginServices
							services={ custom }
							others={ others }
							known={ inJavaScript }
						/>
						{ ! used.length && serviceOffers }
					</section>
				) }
			</div>
		</AdminScreen>
	);
}
