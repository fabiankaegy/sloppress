import { registerBundle } from '@wordpress/routes-admin-app';
import { AssistantRequestsScreen } from '../../../routes/admin-screen/assistant-requests/assistant-requests-screen';

registerBundle( 'page-assistant', AssistantRequestsScreen );
