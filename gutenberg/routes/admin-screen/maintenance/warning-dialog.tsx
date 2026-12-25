import { Modal, Button as WCButton } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { postAjax } from '@wordpress/routes-admin-app';
import { Stack } from '@wordpress/ui';
import { HtmlText } from './html';
import type { FileWarning } from './file-editor-types';

/**
 * What to know before the first use of an editor. WordPress remembers who has seen it.
 *
 * @param props
 * @param props.warning The warning.
 */
export function WarningDialog( {
	warning: { title, texts, back, confirm, pointer },
}: {
	warning: FileWarning;
} ) {
	// The server can not render a dialog.
	const [ isOpen, setIsOpen ] = useState( false );
	useEffect( () => setIsOpen( true ), [] );
	if ( ! isOpen ) {
		return null;
	}
	return (
		<Modal
			title={ title }
			size="medium"
			isDismissible={ false }
			shouldCloseOnClickOutside={ false }
			shouldCloseOnEsc={ false }
			onRequestClose={ () => {} }
		>
			<Stack direction="column" gap="lg">
				<div className="admin-app__warning">
					{ texts.map( ( text ) => (
						<HtmlText key={ text } html={ text } />
					) ) }
				</div>
				<Stack direction="row" gap="sm" justify="flex-end">
					<WCButton
						__next40pxDefaultSize
						variant="secondary"
						className="admin-app__cancel"
						href={ back.url }
					>
						{ back.label }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						onClick={ () => {
							setIsOpen( false );
							// Without an answer, the warning shows again the next time.
							postAjax( {
								action: 'dismiss-wp-pointer',
								pointer,
							} ).catch( () => {} );
						} }
					>
						{ confirm }
					</WCButton>
				</Stack>
			</Stack>
		</Modal>
	);
}
