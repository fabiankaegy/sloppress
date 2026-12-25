import { registerBundle } from '@wordpress/routes-admin-app';
import { getControl } from '../../dataviews/src/components/dataform-controls';
import { QuickEdit } from '../../../routes/admin-post-list/quick-edit';

( window as any ).wp = ( window as any ).wp || {};
( window as any ).wp.adminAppDataForm = {
	getControl,
};

registerBundle( 'quick-edit', QuickEdit );
