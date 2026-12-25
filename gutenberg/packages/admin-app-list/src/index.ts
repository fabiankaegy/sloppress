import { registerBundle } from '@wordpress/routes-admin-app';
import { ListScreen } from '../../../routes/admin-screen/list-screen';
import { TermScreen } from '../../../routes/admin-screen/term-screen';

registerBundle( 'list', ListScreen );
registerBundle( 'terms', TermScreen );
