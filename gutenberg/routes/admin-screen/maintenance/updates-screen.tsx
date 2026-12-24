'use client';

import { Icon as WCIcon } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { published } from '@wordpress/icons';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { PluginDetails } from '../directory/plugin-details';
import { ServerHtml } from '../server-html';
import { PluginSections, Section } from '../tools/section';
import type { ToolProps } from '../tools/types';
import { useForms } from '../use-forms';
import { CoreUpdatesSection } from './core-updates';
import { useUpdates } from './run-updates';
import type { Update, UpdateType, Updates } from './types';
import { UpdateSection } from './update-section';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import '../directory/style.css';
import '../tools/style.css';
import './updates.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const TYPES: UpdateType[] = [ 'plugins', 'themes', 'translations' ];

/**
 * The updates of WordPress, plugins, themes, and translations.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The updates.
 */
export function UpdatesScreen( { screen, tool }: ToolProps< Updates > ) {
	const admin = useAdminScreen( screen );
	const { submit, showMessage } = admin;
	const { states, run, update } = useUpdates( admin );
	const plugins = useRef< HTMLDivElement >( null );
	useForms( plugins, screen, admin );
	const [ openPlugin, setOpenPlugin ] = useState< Update >();
	const isUpToDate =
		tool.core?.status !== 'available' &&
		TYPES.every( ( type ) => ! tool[ type ]?.items.length );
	const [ isChecking, setIsChecking ] = useState( false );
	const checkAgain = async () => {
		setIsChecking( true );
		await submit( async ( send ) => {
			await send( tool.checkUrl );
			showMessage( __( 'Checked for updates.' ) );
		} );
		setIsChecking( false );
	};

	return (
		<AdminScreen
			admin={ admin }
			actions={ [
				{
					id: 'check',
					label: isChecking ? __( 'Checking…' ) : __( 'Check again' ),
					isPrimary: true,
					disabled: isChecking || !! run,
					onClick: () => void checkAgain(),
				},
			] }
		>
			<div className="admin-app__sections">
				{ isUpToDate && (
					<p className="admin-app__updates-empty is-all">
						<WCIcon icon={ published } />
						{ __( 'Everything is up to date.' ) }
					</p>
				) }
				{ tool.core ? (
					<CoreUpdatesSection
						admin={ admin }
						screen={ screen }
						version={ tool.version }
						core={ tool.core }
						isDisabled={ !! run }
					/>
				) : (
					<Section title={ __( 'WordPress' ) }>
						<p>{ tool.version }</p>
					</Section>
				) }
				{ TYPES.map( ( type ) => {
					const list = tool[ type ];
					return (
						list && (
							<UpdateSection
								key={ type }
								admin={ admin }
								screen={ screen }
								type={ type }
								list={ list }
								states={ states }
								run={ run }
								onUpdate={ ( items ) =>
									void update( type, list, items )
								}
								onOpen={ setOpenPlugin }
							/>
						)
					);
				} ) }
				<div ref={ plugins } className="admin-app__update-plugins">
					<PluginSections
						screen={ screen }
						sections={ tool.sections }
					/>
				</div>
			</div>
			{ /* Not in the sections, whose dialogs are below the header. */ }
			{ screen.parts?.credentials && (
				<ServerHtml
					name="credentials"
					html={ screen.parts.credentials }
				/>
			) }
			<PluginDetails
				slug={ openPlugin?.slug ?? undefined }
				section="changelog"
				isBusy={ run?.type === 'plugins' }
				onRun={ () => {
					setOpenPlugin( undefined );
					if ( ! run ) {
						void update( 'plugins', tool.plugins!, [
							openPlugin!,
						] );
					}
				} }
				onClose={ () => setOpenPlugin( undefined ) }
			/>
		</AdminScreen>
	);
}
