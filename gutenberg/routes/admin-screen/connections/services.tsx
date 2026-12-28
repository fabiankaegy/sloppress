import { Button as WCButton } from '@wordpress/components';
import { createInterpolateElement, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	refreshScreen,
	RequestError,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { Link, Notice } from '@wordpress/ui';
import type { ReactNode } from 'react';
import type { ConnectorConfig } from '../../../packages/connectors/src/types';
import { installUpdate, runUpdate, UpdateCanceled } from '../updates';
import { Chevron, Logo, Person, Problem } from './parts';
import type { Connector, ConnectorPlugin, Services } from './types';

/** A connector, with what a plugin has changed in JavaScript. */
export type ShownConnector = Connector & { logo?: ReactNode };

/**
 * Says how the connection with a service is that answers for itself.
 *
 * @param service         What WordPress knows about it.
 * @param service.state   The state.
 * @param service.account The account there.
 */
export const getStateLabel = ( {
	state,
	account,
}: NonNullable< Connector[ 'service' ] > ) =>
	( {
		none: __( 'Not connected' ),
		connected: account
			? sprintf(
					/* translators: %s: Name of an account in another service. */
					__( 'Connected as %s' ),
					account
				)
			: __( 'Connected' ),
		unchecked: __( 'No answer yet' ),
		refused: __( 'Not working' ),
		unreadable: __( 'Not working' ),
		changed: __( 'Not working' ),
		paused: __( 'Paused on this site' ),
	} )[ state ];

/**
 * Whether the site uses a service, also when that does not work.
 *
 * @param connector           The service.
 * @param connector.service   What WordPress knows about one that answers for itself.
 * @param connector.plugin    Its plugin.
 * @param connector.method    How it signs in.
 * @param connector.keySource Where its key is.
 */
export const isInUse = ( { service, plugin, method, keySource }: Connector ) =>
	service
		? service.state !== 'none'
		: ( ! plugin || plugin.state === 'active' ) &&
			( method === 'none' || keySource !== 'none' );

const ServiceLogo = ( {
	service: { id, name, logoUrl, logo },
}: {
	service: ShownConnector;
} ) => (
	<Logo name={ name } logo={ id } url={ logoUrl }>
		{ logo }
	</Logo>
);

/**
 * A service that the site uses.
 *
 * @param props
 * @param props.service The service.
 * @param props.usedFor What the site does with it. Empty when nobody knows.
 * @param props.isOpen  Whether its panel is open.
 * @param props.onClick Opens and closes the panel.
 */
export function ServiceRow( {
	service,
	usedFor,
	isOpen,
	onClick,
}: {
	service: ShownConnector;
	usedFor: string[];
	isOpen: boolean;
	onClick: () => void;
} ) {
	const {
		name,
		description,
		method,
		isConnected,
		failed,
		person,
		keySource,
	} = service;
	const isOnServer = keySource === 'env' || keySource === 'constant';
	let state;
	if ( service.service ) {
		const label = getStateLabel( service.service );
		const isBroken = [ 'refused', 'unreadable', 'changed' ].includes(
			service.service.state
		);
		state = isBroken ? <Problem>{ label }</Problem> : label;
	} else if ( isConnected ) {
		state = __( 'Connected' );
	} else {
		state = (
			<>
				<Problem>{ __( 'Has a key, but no connection' ) }</Problem>
				{ failed && (
					<small>
						{ sprintf(
							/* translators: %s: Date. */
							__( 'Noticed on %s' ),
							failed
						) }
					</small>
				) }
			</>
		);
	}
	const content = (
		<>
			<ServiceLogo service={ service } />
			<span className="admin-app__connections-name">
				<strong dir="auto">{ name }</strong>
			</span>
			<span className="admin-app__connections-cell">
				{ usedFor.join( ', ' ) || description }
			</span>
			<span className="admin-app__connections-cell">
				{ method !== 'none' && state }
			</span>
			<span className="admin-app__connections-by">
				{ person && <Person person={ person } /> }
				{ isOnServer && __( 'Set on the server' ) }
			</span>
		</>
	);
	return (
		<li>
			{ method === 'none' ? (
				<div className="admin-app__connections-row is-fixed">
					{ content }
				</div>
			) : (
				<button
					type="button"
					className={ `admin-app__connections-row${
						isOpen ? ' is-current' : ''
					}` }
					aria-expanded={ isOpen }
					onClick={ onClick }
				>
					{ content }
					<Chevron />
				</button>
			) }
		</li>
	);
}

/**
 * Installs and activates the plugin of a service.
 *
 * @param admin             What `useAdminScreen()` returned.
 * @param admin.showMessage Shows a message.
 * @param onDone            Gets the ID of the service whose plugin is active now.
 */
export function useSetUp(
	{ showMessage }: AdminScreenState,
	onDone: ( id: string ) => void
) {
	const [ busy, setBusy ] = useState< { slug: string; label: string } >();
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
				onDone( id );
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
	return { busy, setUp };
}

function Offer( {
	logo,
	name,
	text,
	action,
}: {
	logo: ReactNode;
	name: string;
	text: ReactNode;
	action: ReactNode;
} ) {
	return (
		<li>
			{ logo }
			<span className="admin-app__connections-name">
				<strong dir="auto">{ name }</strong>
				<small>{ text }</small>
			</span>
			{ action }
		</li>
	);
}

/**
 * The services that the site does not use yet, each with its next step.
 *
 * @param props
 * @param props.services   What PHP knows about services.
 * @param props.offers     Those that are not in use.
 * @param props.setUp      Installs and activates a plugin.
 * @param props.busy       The plugin that this runs for.
 * @param props.busy.slug  Its slug.
 * @param props.busy.label What happens to it.
 * @param props.onConnect  Opens the panel for the key.
 */
export function ServiceOffers( {
	services: { canInstall, installProblem, aiPlugin, searchUrl },
	offers,
	setUp,
	busy,
	onConnect,
}: {
	services: Services;
	offers: ShownConnector[];
	setUp: ( plugin: ConnectorPlugin, id?: string ) => Promise< void >;
	busy?: { slug: string; label: string };
	onConnect: ( id: string ) => void;
} ) {
	const getButton = (
		plugin: ConnectorPlugin | null,
		name: string,
		id?: string
	) => {
		const isActive = ! plugin || plugin.state === 'active';
		const canSetUp =
			isActive ||
			( plugin.state === 'install' ? canInstall : plugin.canActivate );
		if ( ! canSetUp || ( isActive && ! id ) ) {
			return null;
		}
		const isBusy = !! plugin && busy?.slug === plugin.slug;
		let label: string = __( 'Connect' );
		/* translators: %s: Name of a service. */
		let description: string = sprintf( __( 'Connect %s' ), name );
		if ( ! isActive && plugin.state === 'install' ) {
			label = __( 'Install' );
			/* translators: %s: Name of a service. */
			description = sprintf( __( 'Install the plugin for %s' ), name );
		} else if ( ! isActive ) {
			label = __( 'Activate' );
			/* translators: %s: Name of a service. */
			description = sprintf( __( 'Activate the plugin for %s' ), name );
		}
		return (
			<WCButton
				variant="secondary"
				size="compact"
				isBusy={ isBusy }
				disabled={ !! busy }
				accessibleWhenDisabled
				aria-label={ isBusy ? busy.label : description }
				onClick={ () =>
					isActive ? onConnect( id! ) : void setUp( plugin, id )
				}
			>
				{ isBusy ? busy.label : label }
			</WCButton>
		);
	};
	return (
		<>
			{ installProblem &&
				offers.some(
					( { plugin } ) => plugin?.state === 'install'
				) && (
					<Notice.Root intent="info">
						<Notice.Description>
							{ installProblem }
						</Notice.Description>
					</Notice.Root>
				) }
			<ul className="admin-app__connections-offers">
				{ offers.map( ( service ) => (
					<Offer
						key={ service.id }
						logo={ <ServiceLogo service={ service } /> }
						name={ service.name }
						text={ service.description }
						action={ getButton(
							service.plugin,
							service.name,
							service.id
						) }
					/>
				) ) }
				{ aiPlugin && (
					<Offer
						logo={ <Logo name={ aiPlugin.name } /> }
						name={ __( 'The AI plugin' ) }
						text={ createInterpolateElement(
							aiPlugin.state === 'active'
								? __(
										'It is active. Connect a provider to generate images, alt text, titles and excerpts with it. <a>Learn more</a>'
									)
								: __(
										'Uses your providers to generate images, alt text, titles and excerpts. <a>Learn more</a>'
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
						action={ getButton( aiPlugin, aiPlugin.name ) }
					/>
				) }
			</ul>
			{ searchUrl && (
				<p className="admin-app__connections-quiet">
					{ createInterpolateElement(
						__(
							'Not listed? <a>Search the plugin directory</a> for a connector to your service.'
						),
						// eslint-disable-next-line jsx-a11y/anchor-has-content -- The text has it.
						{ a: <a href={ searchUrl } /> }
					) }
				</p>
			) }
		</>
	);
}

/**
 * The services that plugins draw themselves, as cards. WordPress does not know whether these are connected.
 *
 * @param props
 * @param props.services The ones that PHP knows too.
 * @param props.others   The ones that are only in JavaScript.
 * @param props.known    All that plugins registered in JavaScript, by their name.
 */
export function PluginServices( {
	services,
	others,
	known,
}: {
	services: Connector[];
	others: ConnectorConfig[];
	known: Map< string, ConnectorConfig >;
} ) {
	if ( ! services.length && ! others.length ) {
		return null;
	}
	return (
		<div
			className="admin-app__connections-cards"
			// They are list items, as on the classic screen.
			role="list"
		>
			{ services.map( ( connector ) => {
				const custom = known.get( connector.slug )!;
				const Custom = custom.render!;
				const { plugin, logoUrl } = connector;
				return (
					<Custom
						key={ connector.id }
						slug={ connector.slug }
						name={ custom.name ?? connector.name }
						description={
							custom.description ?? connector.description
						}
						type={ connector.type }
						logo={
							custom.logo ??
							( logoUrl && (
								<img
									src={ logoUrl }
									alt=""
									width={ 40 }
									height={ 40 }
								/>
							) )
						}
						authentication={ connector.authentication }
						plugin={
							plugin
								? {
										file: plugin.file,
										isInstalled: plugin.state !== 'install',
										isActivated: plugin.state === 'active',
									}
								: undefined
						}
					/>
				);
			} ) }
			{ others.map( ( { render: Custom, ...props } ) => {
				const Component = Custom!;
				return <Component key={ props.slug } { ...props } />;
			} ) }
		</div>
	);
}
