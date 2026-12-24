'use client';

import { Button as WCButton } from '@wordpress/components';
import { createInterpolateElement, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	refreshScreen,
	RequestError,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { EmptyState, Link, Notice } from '@wordpress/ui';
import { installUpdate, runUpdate, UpdateCanceled } from '../updates';
import { ConnectorCard } from './connector-card';
import { ConnectorPanel } from './connector-panel';
import type {
	Connector,
	ConnectorPlugin,
	ConnectorsData,
	Credentials,
} from './types';
import { usePluginConnectors } from './use-plugin-connectors';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../tools/style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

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
 * @param props.screen          The data of the screen.
 * @param props.serverFunctions The functions of `actions.ts`.
 */
export function ConnectorsScreen( {
	screen,
	serverFunctions,
}: {
	screen: ConnectorsData;
	serverFunctions: typeof import( './actions' );
} ) {
	const { nonce, connectors, aiPlugin, canInstall } = screen;
	const admin = useAdminScreen( screen );
	const { change, isChanging, showMessage } = admin;
	const [ openId, setOpenId ] = useState< string | null >( null );
	const [ problem, setProblem ] = useState< string | null >( null );
	const [ busy, setBusy ] = useState< { slug: string; label: string } >();

	const inJavaScript = usePluginConnectors();
	const known = new Set( connectors.map( ( { slug } ) => slug ) );
	const others = Array.from( inJavaScript.values() ).filter(
		( { slug, render } ) => render && ! known.has( slug )
	);

	const open = ( id: string | null ) => {
		setProblem( null );
		setOpenId( id );
	};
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
			const error = await serverFunctions
				.saveConnector( nonce, id, value )
				.catch( () =>
					__( 'The key could not be saved. Reload the page.' )
				);
			if ( error ) {
				setProblem( error );
				return undefined;
			}
			if ( value === '' ) {
				/* translators: %s: Name of a service. */
				return sprintf( __( 'Disconnected from %s.' ), name );
			}
			open( null );
			/* translators: %s: Name of a service. */
			return sprintf( __( 'Connected to %s.' ), name );
		} );

	const current = connectors.find(
		( { id, method, plugin } ) =>
			id === openId &&
			method !== 'none' &&
			( ! plugin || plugin.state === 'active' )
	);
	return (
		<AdminScreen
			admin={ admin }
			panels={
				current && (
					<ConnectorPanel
						key={ `${ current.id } ${ current.keySource }` }
						connector={ current }
						problem={ problem }
						isBusy={ isChanging }
						onSave={ ( value ) => save( current, value ) }
						onClose={ () => open( null ) }
					/>
				)
			}
		>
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
					<EmptyState.Root>
						<EmptyState.Title>
							{ __( 'No connectors yet' ) }
						</EmptyState.Title>
						<EmptyState.Description>
							{ __(
								'They appear here when you install a plugin that uses another service.'
							) }
						</EmptyState.Description>
					</EmptyState.Root>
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
