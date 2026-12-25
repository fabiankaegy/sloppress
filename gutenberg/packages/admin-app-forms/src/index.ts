import { registerBundle } from '@wordpress/routes-admin-app';
import { attachForms } from '../../../routes/admin-screen/use-forms';

registerBundle( 'forms', attachForms );
