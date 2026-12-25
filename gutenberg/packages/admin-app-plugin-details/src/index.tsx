import {
	registerBundle,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { usePluginActions } from '../../../routes/admin-screen/directory/plugin-actions';
import { PluginDetails } from '../../../routes/admin-screen/directory/plugin-details';

function LinkedPluginDetails( {
	slug,
	section,
	admin,
	onClose,
}: {
	slug: string;
	section?: string;
	admin: AdminScreenState;
	onClose: () => void;
} ) {
	const [ busy, run ] = usePluginActions( admin );
	return (
		<PluginDetails
			slug={ slug }
			section={ section }
			isBusy={ busy.includes( slug ) }
			onRun={ run }
			onClose={ onClose }
		/>
	);
}

registerBundle( 'plugin-details', LinkedPluginDetails );
