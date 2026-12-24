'use client';

import { Button as WCButton } from '@wordpress/components';
import {
	createInterpolateElement,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { EmptyState } from '@wordpress/ui';
import type { CSSProperties, MouseEvent } from 'react';
import { canRunUpdates, runUpdates } from '../updates';
import { useForms } from '../use-forms';
import { PluginSections } from './section';
import { getHue, getInitials } from './tile';
import type { Importer, Importers, ToolProps } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const STATES: Record< Importer[ 'state' ], string > = {
	install: __( 'Not installed' ),
	activate: __( 'Installed' ),
	run: __( 'Installed and active' ),
	unavailable: __( 'Not installed' ),
};

/**
 * An importer.
 *
 * @param props
 * @param props.importer     The importer.
 * @param props.mainSiteUrl  The screen of the main site, when that has to install it.
 * @param props.isInstalling Whether the server installs it.
 * @param props.isDisabled   Whether the server installs another one.
 * @param props.onInstall    Installs it. It returns false when that needs a page load.
 */
function ImporterCard( {
	importer: { id, name, description, state, url, detailsUrl },
	mainSiteUrl,
	isInstalling,
	isDisabled,
	onInstall,
}: {
	importer: Importer;
	mainSiteUrl: string | null;
	isInstalling: boolean;
	isDisabled: boolean;
	onInstall: () => boolean;
} ) {
	const isInstall = state === 'install';
	const installLabel = isInstalling ? __( 'Installing…' ) : __( 'Install' );
	return (
		<li className="admin-app__importer">
			<div className="admin-app__importer-header">
				<span
					className="admin-app__tile"
					style={ { '--hue': getHue( id ) } as CSSProperties }
					aria-hidden="true"
				>
					{ getInitials( name ) }
				</span>
				<div className="admin-app__importer-title">
					<h2>{ name }</h2>
					<p>{ STATES[ state ] }</p>
				</div>
				{ url && (
					<WCButton
						variant={ isInstall ? 'secondary' : 'primary' }
						size="compact"
						// The button stays the same element, so it keeps the focus.
						href={ url }
						isBusy={ isInstalling }
						aria-disabled={
							isInstalling || isDisabled || undefined
						}
						aria-label={
							isInstall
								? sprintf(
										/* translators: %s: The name of an importer. */
										__( 'Install the %s importer' ),
										name
									)
								: sprintf(
										/* translators: %s: The name of an importer. */
										__( 'Run the %s importer' ),
										name
									)
						}
						onClick={ ( event: MouseEvent ) => {
							if ( isInstall && onInstall() ) {
								event.preventDefault();
							}
						} }
					>
						{ isInstall ? installLabel : __( 'Run importer' ) }
					</WCButton>
				) }
			</div>
			<p>{ description }</p>
			{ mainSiteUrl && (
				<p className="admin-app__importer-links">
					{ createInterpolateElement(
						__(
							'This importer is not installed. Install it from <a>the main site</a>.'
						),
						// eslint-disable-next-line jsx-a11y/anchor-has-content -- The text has it.
						{ a: <a href={ mainSiteUrl } /> }
					) }
				</p>
			) }
			{ detailsUrl && (
				<p className="admin-app__importer-links">
					<a
						// The scripts of WordPress open it in a dialog.
						className="thickbox open-plugin-details-modal"
						href={ detailsUrl }
						aria-label={ sprintf(
							/* translators: %s: The name of an importer. */
							__( 'Details of the %s importer' ),
							name
						) }
					>
						{ __( 'Details' ) }
					</a>
				</p>
			) }
		</li>
	);
}

/**
 * The importers.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The importers.
 */
export function ImportScreen( { screen, tool }: ToolProps< Importers > ) {
	const admin = useAdminScreen( screen );
	const { submit, showMessage } = admin;
	const plugins = useRef< HTMLDivElement >( null );
	useForms( plugins, screen, admin );
	const importers = useRef< HTMLUListElement >( null );
	useLayoutEffect( () => {
		const element = importers.current;
		// The scripts of WordPress run again for new data, and React keeps the element. Without
		// this, a click would open the details once more for each time.
		return () => {
			if ( element ) {
				( window as any ).jQuery?.( element ).off( 'click' );
			}
		};
	}, [ tool ] );
	const [ installing, setInstalling ] = useState< string >();

	const install = async ( { id, slug, name }: Importer ) => {
		setInstalling( id );
		await submit( async ( send ) => {
			await runUpdates(
				'install-plugin',
				[ { id: slug!, slug: slug! } ],
				send
			);
			showMessage(
				/* translators: %s: The name of an importer. */
				sprintf( __( 'Installed the %s importer.' ), name )
			);
		} );
		setInstalling( undefined );
	};

	return (
		<AdminScreen admin={ admin }>
			<div className="admin-app__tool admin-app__import">
				{ tool.importers.length ? (
					// The scripts of WordPress look for `.wrap`.
					<ul ref={ importers } className="admin-app__importers wrap">
						{ tool.importers.map( ( importer ) => (
							<ImporterCard
								key={ importer.name }
								importer={ importer }
								mainSiteUrl={
									importer.state === 'unavailable'
										? tool.mainSiteUrl
										: null
								}
								isInstalling={ installing === importer.id }
								isDisabled={ !! installing }
								onInstall={ () => {
									if ( installing ) {
										return true;
									}
									if (
										! importer.slug ||
										! canRunUpdates()
									) {
										return false;
									}
									void install( importer );
									return true;
								} }
							/>
						) ) }
					</ul>
				) : (
					<EmptyState.Root>
						<EmptyState.Title>
							{ __( 'No importers are available' ) }
						</EmptyState.Title>
					</EmptyState.Root>
				) }
				{ tool.searchUrl && (
					<p className="admin-app__import-more">
						{ createInterpolateElement(
							__(
								'Not listed? <a>Search the plugin directory</a> for an importer for your platform.'
							),
							// eslint-disable-next-line jsx-a11y/anchor-has-content -- The text has it.
							{ a: <a href={ tool.searchUrl } /> }
						) }
					</p>
				) }
				<div ref={ plugins }>
					<PluginSections
						screen={ screen }
						sections={ tool.sections }
					/>
				</div>
			</div>
		</AdminScreen>
	);
}
