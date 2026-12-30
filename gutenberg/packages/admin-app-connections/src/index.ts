import { registerBundle } from '@wordpress/routes-admin-app';
import { ConnectionsScreen } from '../../../routes/admin-screen/connections/connections-screen';

// At the address of the classic screen for connectors, and for people who can not manage the site.
registerBundle( 'page-connectors', ConnectionsScreen );
registerBundle( 'page-connections', ConnectionsScreen );
