import { __ } from '@wordpress/i18n';
import { CopyButton } from '@wordpress/routes-admin-app';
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
				<CopyButton
					className="admin-app__copy"
					size="small"
					label={ __( 'Copy URL' ) }
					onCopy={ () => copyText( url ) }
				/>
			}
		/>
	);
}
