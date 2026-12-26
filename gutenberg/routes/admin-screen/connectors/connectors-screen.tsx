import { Button as WCButton } from '@wordpress/components';
import {
	createInterpolateElement,
	useEffect,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	refreshScreen,
	RequestError,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import { Link, Notice, Text } from '@wordpress/ui';
import { installUpdate, runUpdate, UpdateCanceled } from '../updates';
import { ConnectorCard } from './connector-card';
import { ConnectorPanel } from './connector-panel';
import { ConnectorUsePanel, ConnectorUses } from './connector-uses';
import {
	checkConnectors,
	chooseConnector,
	saveApp,
	saveConnector,
} from './functions';
import { ServicePanel } from './service-panel';
import type {
	Connector,
	ConnectorPlugin,
	ConnectorsData,
	ConnectorUse,
	Credentials,
} from './types';
import { usePluginConnectors } from './use-plugin-connectors';

/**
 * The plugin that uses the AI connectors, and what is left to do for it.
 *
 * @param props
 * @param props.plugin     The plugin.
 * @param props.canInstall Whether the user can install plugins.
 * @param props.busy       What the button does at the moment.
 * @param props.isDisabled Whether the server is busy with something else.
 * @param props.onSetUp    Installs or activates it.
 */
function AiPluginNotice( {
	plugin,
	canInstall,
	busy,
	isDisabled,
	onSetUp,
}: {
	plugin: ConnectorPlugin;
	canInstall: boolean;
	busy: string | null;
	isDisabled: boolean;
	onSetUp: () => void;
} ) {
	const isActive = plugin.state === 'active';
	const canSetUp =
		plugin.state === 'install'
			? canInstall
			: plugin.state === 'activate' && plugin.canActivate;
	if ( ! isActive && ! canSetUp ) {
		return null;
	}
	return (
		<Notice.Root intent="info">
			<Notice.Description>
				{ createInterpolateElement(
					isActive
						? __(
								'The AI plugin is active. Connect a provider to generate images, alt text, titles and excerpts with it. <a>Learn more</a>'
							)
						: __(
								'The AI plugin uses your providers to generate images, alt text, titles and excerpts. <a>Learn more</a>'
							),
					{
						a: (
							<Link
								href="https://wordpress.org/plugins/ai/"
								openInNewTab
							></Link>
						),
					}
				) }
			</Notice.Description>
			{ canSetUp && (
				<Notice.Actions>
					<WCButton
						variant="secondary"
						size="compact"
						isBusy={ !! busy }
						disabled={ !! busy || isDisabled }
						accessibleWhenDisabled
						onClick={ onSetUp }
					>
						{ busy ??
							( plugin.state === 'install'
								? __( 'Install the AI plugin' )
								: __( 'Activate the AI plugin' ) ) }
					</WCButton>
				</Notice.Actions>
			) }
		</Notice.Root>
	);
}

/**
 * The connections to other services, as cards, and the key of one of them next to that.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function ConnectorsScreen( { screen }: { screen: ConnectorsData } ) {
	const { connectors, uses, aiPlugin, canInstall } = screen;
	const admin = useAdminScreen( screen );
	const { change, changeInBackground, isChanging, showMessage } = admin;
	const [ openId, setOpenId ] = useState< string | null >(
		screen.open || null
	);
	const [ openUse, setOpenUse ] = useState< string | null >( null );
	const [ problem, setProblem ] = useState< string | null >(
		screen.loginProblem || null
	);
	const [ busy, setBusy ] = useState< { slug: string; label: string } >();

	const inJavaScript = usePluginConnectors();
	const known = new Set( connectors.map( ( { slug } ) => slug ) );
	const others = Array.from( inJavaScript.values() ).filter(
		( { slug, render } ) => render && ! known.has( slug )
	);

	const open = ( id: string | null ) => {
		setProblem( null );
		setOpenUse( null );
		setOpenId( id );
	};

	// The screen is there before the services answered.
	const old = connectors
		.filter( ( { service } ) => service?.isOld )
		.map( ( { id } ) => id )
		.join();
	useEffect( () => {
		if ( old ) {
			void changeInBackground( () =>
				checkConnectors( old.split( ',' ) )
			);
		}
	}, [ old, changeInBackground ] );
	const setUp = async ( plugin: ConnectorPlugin, id?: string ) => {
		const { slug, file, name, state } = plugin;
		try {
			if ( state === 'install' ) {
				setBusy( { slug, label: __( 'Installing…' ) } );
				await installUpdate( 'install-plugin', { id: slug, slug } );
			}
			setBusy( { slug, label: __( 'Activating…' ) } );
			await runUpdate( 'activate-plugin', { slug, name, plugin: file } );
			// Only a new request has what the plugin registers.
			await refreshScreen();
			showMessage(
				/* translators: %s: Name of a plugin or a service. */
				sprintf( __( 'The plugin for %s is active.' ), name )
			);
			if ( id ) {
				open( id );
			}
		} catch ( error ) {
			if ( ! ( error instanceof UpdateCanceled ) ) {
				showMessage(
					error instanceof RequestError
						? error.message
						: __( 'The plugin could not be installed.' )
				);
			}
		}
		setBusy( undefined );
	};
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
			if ( value === '' ) {
				// The card and the panel say it.
				return {
					/* translators: %s: Name of a service. */
					content: sprintf( __( 'Disconnected from %s.' ), name ),
					isVisible: true,
				};
			}
			open( null );
			return {
				/* translators: %s: Name of a service. */
				content: sprintf( __( 'Connected to %s.' ), name ),
				isVisible: true,
			};
		} );

	const saveService = async ( connector: Connector, key: string ) => {
		let isSaved = false;
		let state: string | null = null;
		await change( async () => {
			setProblem( null );
			try {
				state = await saveConnector( connector.id, key );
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
			let content: string = sprintf(
				/* translators: %s: Name of a service. */
				__( 'Disconnected from %s.' ),
				connector.name
			);
			if ( key && state === 'connected' ) {
				content = sprintf(
					/* translators: %s: Name of a service. */
					__( '%s is connected.' ),
					connector.name
				);
			} else if ( key ) {
				content = sprintf(
					/* translators: %s: Name of a service. */
					__( 'Saved the key for %s, which did not answer.' ),
					connector.name
				);
			}
			return {
				content,
				isVisible: true,
			};
		} );
		return isSaved;
	};
	const choose = ( use: ConnectorUse, id: string ) =>
		change( async () => {
			await chooseConnector( use.name, id );
			setOpenUse( null );
			return {
				content: __( 'Saved' ),
				isVisible: true,
			};
		} );

	const currentUse = uses.find( ( { name } ) => name === openUse );
	const current = connectors.find(
		( { id, method, plugin } ) =>
			id === openId &&
			method !== 'none' &&
			( ! plugin || plugin.state === 'active' )
	);
	let panel = null;
	if ( currentUse ) {
		panel = (
			<ConnectorUsePanel
				key={ currentUse.name }
				use={ currentUse }
				connectors={ connectors }
				isBusy={ isChanging }
				onSave={ ( id ) => void choose( currentUse, id ) }
				onClose={ () => setOpenUse( null ) }
			/>
		);
	} else if ( current?.service ) {
		panel = (
			<ServicePanel
				key={ `${ current.id } ${ current.service.state } ${ current.service.login?.appId }` }
				connector={ current }
				problem={ problem }
				isBusy={ isChanging }
				usedFor={ uses
					.filter( ( use ) => use.connector === current.id )
					.map( ( { label } ) => label ) }
				onSave={ ( key ) => saveService( current, key ) }
				onSaveApp={ ( appId, secret ) =>
					void change( () => saveApp( current.id, appId, secret ) )
				}
				onCheck={ () =>
					void change( () => checkConnectors( [ current.id ] ) )
				}
				onClose={ () => open( null ) }
			/>
		);
	} else if ( current ) {
		panel = (
			<ConnectorPanel
				key={ `${ current.id } ${ current.keySource }` }
				connector={ current }
				problem={ problem }
				isBusy={ isChanging }
				onSave={ ( value ) => save( current, value ) }
				onClose={ () => open( null ) }
			/>
		);
	}
	return (
		<AdminScreen admin={ admin } panels={ panel }>
			<div className="admin-app__tool admin-app__import admin-app__connectors">
				{ screen.installProblem &&
					connectors.some(
						( { plugin } ) => plugin?.state === 'install'
					) && (
						<Notice.Root intent="info">
							<Notice.Description>
								{ screen.installProblem }
							</Notice.Description>
						</Notice.Root>
					) }
				{ aiPlugin && (
					<AiPluginNotice
						plugin={ aiPlugin }
						canInstall={ canInstall }
						busy={
							busy?.slug === aiPlugin.slug ? busy.label : null
						}
						isDisabled={ !! busy }
						onSetUp={ () => void setUp( aiPlugin ) }
					/>
				) }
				{ uses.length > 0 && (
					<>
						<Text variant="heading-md" render={ <h2 /> }>
							{ __( 'What this site uses services for' ) }
						</Text>
						<ConnectorUses
							uses={ uses }
							connectors={ connectors }
							openName={ openUse }
							searchUrl={ screen.searchUrl }
							onOpen={ ( name ) => {
								open( null );
								setOpenUse( name === openUse ? null : name );
							} }
						/>
						<Text variant="heading-md" render={ <h2 /> }>
							{ __( 'Services' ) }
						</Text>
					</>
				) }
				{ connectors.length + others.length ? (
					<div className="admin-app__importers" role="list">
						{ connectors.map( ( connector ) => {
							const custom = inJavaScript.get( connector.slug );
							const shown = {
								...connector,
								name: custom?.name ?? connector.name,
								description:
									custom?.description ??
									connector.description,
							};
							const Custom = custom?.render;
							if ( Custom ) {
								return (
									<Custom
										key={ connector.id }
										slug={ connector.slug }
										name={ shown.name }
										description={ shown.description }
										type={ connector.type }
										logo={
											custom.logo ??
											( connector.logoUrl && (
												<img
													src={ connector.logoUrl }
													alt=""
													width={ 40 }
													height={ 40 }
												/>
											) )
										}
										authentication={
											connector.authentication
										}
										plugin={
											connector.plugin
												? {
														file: connector.plugin
															.file,
														isInstalled:
															connector.plugin
																.state !==
															'install',
														isActivated:
															connector.plugin
																.state ===
															'active',
													}
												: undefined
										}
									/>
								);
							}
							const { plugin } = connector;
							return (
								<ConnectorCard
									key={ connector.id }
									connector={ shown }
									logo={ custom?.logo }
									canInstall={ canInstall }
									busy={
										plugin && busy?.slug === plugin.slug
											? busy.label
											: null
									}
									isDisabled={ !! busy }
									isCurrent={ connector.id === openId }
									onSetUp={ () =>
										void setUp( plugin!, connector.id )
									}
									onOpen={ () =>
										open(
											connector.id === openId
												? null
												: connector.id
										)
									}
								/>
							);
						} ) }
						{ others.map( ( { render: Custom, ...props } ) => {
							const Component = Custom!;
							return (
								<Component key={ props.slug } { ...props } />
							);
						} ) }
					</div>
				) : (
					<Empty
						title={ __( 'No connectors yet' ) }
						text={ __(
							'They appear here when you install a plugin that uses another service.'
						) }
					/>
				) }
				{ screen.searchUrl && (
					<p className="admin-app__import-more">
						{ createInterpolateElement(
							__(
								'Not listed? <a>Search the plugin directory</a> for a connector to your service.'
							),
							// eslint-disable-next-line jsx-a11y/anchor-has-content -- The text has it.
							{ a: <a href={ screen.searchUrl } /> }
						) }
					</p>
				) }
			</div>
		</AdminScreen>
	);
}
