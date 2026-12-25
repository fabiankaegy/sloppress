import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { ServerContent } from './server-content';
import { getNavigation } from './tabs';
import type { Screen } from './types';

/**
 * A screen without a list, such as a form.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function ContentScreen( { screen }: { screen: Screen } ) {
	const admin = useAdminScreen( screen );
	return (
		<AdminScreen admin={ admin } navigation={ getNavigation( screen ) }>
			<ServerContent screen={ screen } admin={ admin } />
		</AdminScreen>
	);
}
