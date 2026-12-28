import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { InputControl, Stack } from '@wordpress/ui';
import { CopyButton } from '../copy-button';

/**
 * The app that somebody has registered at a service. People can only log in there with one.
 *
 * @param props
 * @param props.name        The name of the service.
 * @param props.redirectUrl What the service has to know to send people back.
 * @param props.isBusy      Whether the server saves it.
 * @param props.formId      The ID of the form, for the button in the footer.
 * @param props.onSave      Saves it.
 */
export function AppForm( {
	name,
	redirectUrl,
	isBusy,
	formId,
	onSave,
}: {
	name: string;
	redirectUrl: string;
	isBusy: boolean;
	formId: string;
	onSave: ( appId: string, secret: string ) => void;
} ) {
	const [ appId, setAppId ] = useState( '' );
	const [ secret, setSecret ] = useState( '' );
	return (
		<form
			id={ formId }
			onSubmit={ ( event ) => {
				event.preventDefault();
				if ( appId.trim() && ! isBusy ) {
					onSave( appId.trim(), secret.trim() );
				}
			} }
		>
			<Stack direction="column" gap="lg">
				<div>
					<InputControl
						label={ __( 'Redirect URL' ) }
						description={ sprintf(
							/* translators: %s: Name of a service. */
							__( '%s asks for this when you register the app.' ),
							name
						) }
						value={ redirectUrl }
						readOnly
					/>
					<CopyButton
						label={ __( 'Copy URL' ) }
						hasText
						onCopy={ () =>
							window.navigator.clipboard.writeText( redirectUrl )
						}
					/>
				</div>
				<InputControl
					label={ __( 'App ID' ) }
					description={ __( 'Some services call it client ID.' ) }
					value={ appId }
					onValueChange={ setAppId }
					autoComplete="off"
					spellCheck={ false }
					disabled={ isBusy }
				/>
				<InputControl
					label={ __( 'App secret' ) }
					type="password"
					value={ secret }
					onValueChange={ setSecret }
					autoComplete="off"
					disabled={ isBusy }
				/>
			</Stack>
		</form>
	);
}
