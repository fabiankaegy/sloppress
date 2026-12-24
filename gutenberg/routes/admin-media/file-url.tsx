import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { copy } from '@wordpress/icons';
import { showMessage } from '@wordpress/routes-admin-app';
import { InputControl } from '@wordpress/ui';
import { copyText } from './copy-text';

/**
 * The URL of a file, with a button that copies it.
 *
 * @param props
 * @param props.url The URL.
 */
export function FileUrl( { url }: { url: string } ) {
	return (
		<InputControl
			label={ __( 'File URL' ) }
			value={ url }
			readOnly
			dir="ltr"
			onFocus={ ( { currentTarget } ) => currentTarget.select() }
			suffix={
				<WCButton
					className="admin-app__copy"
					size="small"
					icon={ copy }
					label={ __( 'Copy URL' ) }
					onClick={ async () => {
						await copyText( url );
						showMessage( __( 'File URL copied.' ) );
					} }
				/>
			}
		/>
	);
}
