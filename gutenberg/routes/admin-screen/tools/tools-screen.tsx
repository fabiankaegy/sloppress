'use client';

import { Button as WCButton } from '@wordpress/components';
import { useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { useForms } from '../use-forms';
import { PluginSections, Section } from './section';
import type { ToolProps, ToolsOverview } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/**
 * The overview of the tools.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The other screens of the menu.
 */
export function ToolsScreen( { screen, tool }: ToolProps< ToolsOverview > ) {
	const admin = useAdminScreen( screen );
	const ref = useRef< HTMLDivElement >( null );
	useForms( ref, screen, admin );
	return (
		<AdminScreen admin={ admin }>
			<div ref={ ref } className="admin-app__tool">
				<div className="admin-app__sections">
					{ tool.items.map( ( { title, description, url } ) => (
						<Section
							key={ url }
							title={ title }
							description={ description }
						>
							<WCButton
								variant="secondary"
								size="compact"
								href={ url }
								aria-label={ sprintf(
									/* translators: %s: The name of a screen. */
									__( 'Open %s' ),
									title
								) }
							>
								{ __( 'Open' ) }
							</WCButton>
						</Section>
					) ) }
					<PluginSections
						screen={ screen }
						sections={ tool.sections }
					/>
				</div>
			</div>
		</AdminScreen>
	);
}
