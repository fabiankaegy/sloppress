import { registerBundle } from '@wordpress/routes-admin-app';
import { watchFullText } from '../../../routes/admin-app/content-limits';
import * as overlays from '../../../routes/admin-app/overlays';

const wrap = document.getElementById( 'wpwrap' );
if ( wrap ) {
	watchFullText( wrap );
}

registerBundle( 'overlays', overlays );
