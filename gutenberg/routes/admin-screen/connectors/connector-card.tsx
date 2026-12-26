import { Button as WCButton } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import type { ComponentType, CSSProperties, ReactNode } from 'react';
import {
	AkismetLogo,
	ClaudeLogo,
	GeminiLogo,
	OpenAILogo,
} from '../../connectors-home/logos';
import { getHue, getInitials } from '../tools/tile';
import type { Connector } from './types';

/** The logos that WordPress has for its own connectors. */
const LOGOS: Record< string, ComponentType > = {
	akismet: AkismetLogo,
	anthropic: ClaudeLogo,
	google: GeminiLogo,
	openai: OpenAILogo,
};

export function ConnectorLogo( {
	connector: { id, name, logoUrl },
}: {
	connector: Connector;
} ) {
	const Logo = LOGOS[ id ];
	if ( logoUrl ) {
		return <img src={ logoUrl } alt="" width={ 40 } height={ 40 } />;
	}
	return Logo ? (
		<Logo />
	) : (
		<span
			className="admin-app__tile"
			style={ { '--hue': getHue( id ) } as CSSProperties }
			aria-hidden="true"
		>
			{ getInitials( name ) }
		</span>
	);
}

/**
 * Returns what a card says below the name.
 *
 * @param connector The connector.
 */
export function getStateLabel( connector: Connector ) {
	const { plugin, method, isConnected, keySource, service } = connector;
	if ( service ) {
		return {
			none: __( 'Not connected' ),
			connected: service.account
				? sprintf(
						/* translators: %s: Name of an account in another service. */
						__( 'Connected as %s' ),
						service.account
					)
				: __( 'Connected' ),
			unchecked: __( 'No answer yet' ),
			refused: __( 'Not working' ),
			unreadable: __( 'Not working' ),
			changed: __( 'Not working' ),
			paused: __( 'Paused on this site' ),
		}[ service.state ];
	}
	if ( plugin && plugin.state !== 'active' ) {
		return plugin.state === 'install'
			? __( 'Not installed' )
			: __( 'Installed' );
	}
	if ( method === 'none' ) {
		return '';
	}
	if ( isConnected ) {
		return __( 'Connected' );
	}
	return keySource === 'none'
		? __( 'Not connected' )
		: __( 'Has a key, but no connection' );
}

/**
 * A connector.
 *
 * @param props
 * @param props.connector  The connector.
 * @param props.canInstall Whether the user can install plugins.
 * @param props.logo       The logo, when a plugin has its own.
 * @param props.busy       What the button does at the moment.
 * @param props.isDisabled Whether the server is busy with another one.
 * @param props.isCurrent  Whether its panel is open.
 * @param props.onSetUp    Installs or activates its plugin, and opens the panel.
 * @param props.onOpen     Opens the panel.
 */
export function ConnectorCard( {
	connector,
	canInstall,
	logo,
	busy,
	isDisabled,
	isCurrent,
	onSetUp,
	onOpen,
}: {
	connector: Connector;
	canInstall: boolean;
	logo?: ReactNode;
	busy: string | null;
	isDisabled: boolean;
	isCurrent: boolean;
	onSetUp: () => void;
	onOpen: () => void;
} ) {
	const { name, description, plugin, method, isConnected, keySource } =
		connector;
	const state = plugin?.state ?? 'active';
	let button: { label: string; name: string } | null = null;
	if ( state === 'install' ) {
		button = canInstall
			? {
					label: __( 'Install' ),
					/* translators: %s: Name of a service. */
					name: sprintf( __( 'Install the plugin for %s' ), name ),
				}
			: null;
	} else if ( state === 'activate' ) {
		button = plugin!.canActivate
			? {
					label: __( 'Activate' ),
					/* translators: %s: Name of a service. */
					name: sprintf( __( 'Activate the plugin for %s' ), name ),
				}
			: null;
	} else if ( method !== 'none' ) {
		button =
			isConnected || keySource !== 'none'
				? {
						label: __( 'Edit' ),
						name: sprintf(
							/* translators: %s: Name of a service. */
							__( 'Edit the connection to %s' ),
							name
						),
					}
				: {
						label: __( 'Connect' ),
						/* translators: %s: Name of a service. */
						name: sprintf( __( 'Connect %s' ), name ),
					};
	}
	const isReady = state === 'active';
	let stateClass;
	if ( isReady && isConnected ) {
		stateClass = 'admin-app__connector-on';
	} else if (
		connector.service?.state === 'refused' ||
		connector.service?.state === 'changed' ||
		connector.service?.state === 'unreadable'
	) {
		stateClass = 'admin-app__connector-off';
	}
	return (
		<div
			role="listitem"
			className={ `admin-app__importer${ isCurrent ? ' is-current' : '' }` }
		>
			<div className="admin-app__importer-header">
				<span className="admin-app__connector-logo">
					{ logo ?? <ConnectorLogo connector={ connector } /> }
				</span>
				<div className="admin-app__importer-title">
					<h2>{ name }</h2>
					<p className={ stateClass }>
						{ getStateLabel( connector ) }
					</p>
				</div>
				{ button && (
					<WCButton
						variant={
							isReady && button.label === __( 'Connect' )
								? 'primary'
								: 'secondary'
						}
						size="compact"
						isBusy={ !! busy }
						disabled={ !! busy || isDisabled }
						accessibleWhenDisabled
						aria-label={ busy ?? button.name }
						aria-expanded={ isReady ? isCurrent : undefined }
						onClick={ isReady ? onOpen : onSetUp }
					>
						{ busy ?? button.label }
					</WCButton>
				) }
			</div>
			<p>{ description }</p>
		</div>
	);
}
