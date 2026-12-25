import { Bundle } from '@wordpress/routes-admin-app';
import type { QuickEditData } from '../admin-post-list/types';
import { useFormFields } from './form-controls';

/**
 * Quick edit for fields that need more than the controls of DataForm, such as an image. Most lists
 * have none, so they do not load the code for these.
 *
 * @param props What `wp_admin_app_get_quick_edit()` returned.
 */
export function QuickEditWithControls( props: QuickEditData ) {
	const fields = useFormFields( props.fields, props.modules );
	return <Bundle name="quick-edit" props={ { ...props, fields } } />;
}
