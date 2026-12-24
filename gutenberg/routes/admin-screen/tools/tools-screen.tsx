'use client';

import { useRef } from '@wordpress/element';
import { isRTL } from '@wordpress/i18n';
import { chevronLeft, chevronRight } from '@wordpress/icons';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { Icon } from '@wordpress/ui';
import { useForms } from '../use-forms';
import { PluginSections } from './section';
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
				<ul className="admin-app__tools">
					{ tool.items.map( ( { title, description, url } ) => (
						<li key={ url }>
							<div>
								<a href={ url }>{ title }</a>
								{ description && <p>{ description }</p> }
							</div>
							<Icon
								icon={ isRTL() ? chevronLeft : chevronRight }
							/>
						</li>
					) ) }
				</ul>
				<div className="admin-app__sections">
					<PluginSections
						screen={ screen }
						sections={ tool.sections }
					/>
				</div>
			</div>
		</AdminScreen>
	);
}
