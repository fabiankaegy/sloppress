import * as serverFunctions from './actions';
import { ConnectorsScreen } from './connectors-screen';
import type { ConnectorsData } from './types';

/**
 * The connections to other services, at `options-connectors.php`. This part runs on the server only.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_connectors_screen()` returned.
 */
export function Connectors( { screen }: { screen: ConnectorsData } ) {
	return (
		<ConnectorsScreen
			screen={ screen }
			serverFunctions={ { ...serverFunctions } }
		/>
	);
}
