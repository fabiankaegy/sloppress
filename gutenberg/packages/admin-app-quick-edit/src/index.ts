import { registerBundle } from '@wordpress/routes-admin-app';
import { HomepageSettings } from '../../../routes/admin-post-list/homepage-settings';
import { QuickEdit } from '../../../routes/admin-post-list/quick-edit';

// Both forms only open with a click.
registerBundle( 'homepage-settings', HomepageSettings );
registerBundle( 'quick-edit', QuickEdit );
