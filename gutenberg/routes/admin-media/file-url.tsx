import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { copy } from '@wordpress/icons';
import { InputControl } from '@wordpress/ui';
import { copyText } from './copy-text';

/**
 * The URL of a file, with a button that copies it.
 *
 * @param props
 * @param props.url       The URL.
 * @param props.onMessage Shows a message.
 */
export function FileUrl( {
	url,
	onMessage,
}: {
	url: string;
	onMessage: ( text: string ) => void;
} ) {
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
						onMessage( __( 'File URL copied.' ) );
					} }
				/>
			}
		/>
	);
}
