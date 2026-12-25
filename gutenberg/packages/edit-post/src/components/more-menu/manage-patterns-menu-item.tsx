import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { unlock } from '../../lock-unlock';

const { MoreMenuItem } = unlock( editorPrivateApis );

function ManagePatternsMenuItem() {
	return (
		<MoreMenuItem
			href={ addQueryArgs( 'themes.php', { page: 'patterns' } ) }
		>
			{ __( 'Manage patterns' ) }
		</MoreMenuItem>
	);
}

export default ManagePatternsMenuItem;
