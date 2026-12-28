import { useRef } from '@wordpress/element';
import { __, isRTL } from '@wordpress/i18n';
import { chevronLeft, chevronRight } from '@wordpress/icons';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import { Icon } from '@wordpress/ui';
import { useForms } from '../use-forms';
import { PluginSections } from './section';
import type { ToolProps, ToolsOverview } from './types';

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
			{ ! tool.items.length && ! tool.sections.length && (
				<div className="admin-app__blank">
					<Empty
						title={ __( 'No tools here' ) }
						text={ __( 'Your role has no access to any of them.' ) }
					/>
				</div>
			) }
			<div
				ref={ ref }
				className="admin-app__tool"
				hidden={ ! tool.items.length && ! tool.sections.length }
			>
				<ul className="admin-app__tools" hidden={ ! tool.items.length }>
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
