import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, Text } from '@wordpress/ui';
import type { ComponentProps } from 'react';
import { ConfirmDialog } from '../confirm-dialog';

/**
 * Asks before connected apps are turned off. It is the same switch in Connectors and in the list of apps.
 *
 * @param props
 * @param props.passwordsUrl Where the user has their application passwords. Empty when there are none.
 * @param props.onConfirm    Turns them off.
 * @param props.onClose      Closes the question.
 */
export function TurnOffQuestion( {
	passwordsUrl,
	onConfirm,
	onClose,
}: {
	passwordsUrl: string;
	onConfirm: ComponentProps< typeof ConfirmDialog >[ 'onConfirm' ];
	onClose: () => void;
} ) {
	return (
		<ConfirmDialog
			title={ __( 'Turn off connected apps?' ) }
			label={ __( 'Turn off' ) }
			text={ __(
				'The connections work again when you turn this on again. End a connection to stop an app for good.'
			) }
			isDestructive
			onConfirm={ onConfirm }
			onClose={ onClose }
		>
			<Text>
				{ __( 'All connected apps stop working immediately.' ) }
			</Text>
			{ passwordsUrl && (
				<Text>
					{ createInterpolateElement(
						__(
							'Apps that use an application password can still use the REST API. <a>Remove the password in the profile</a> to stop them.'
						),
						{ a: <Link href={ passwordsUrl } /> }
					) }
				</Text>
			) }
		</ConfirmDialog>
	);
}
