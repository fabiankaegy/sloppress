import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { InputControl, Link, Notice, Stack } from '@wordpress/ui';
import { PanelTitle } from './parts';
import type { Connector, Credentials } from './types';

/**
 * The key of a connector.
 *
 * @param props
 * @param props.connector The connector.
 * @param props.problem   Why the last change did not work.
 * @param props.isBusy    Whether the server saves it.
 * @param props.onSave    Saves another key, or removes it with an empty one.
 * @param props.onClose   Closes the panel.
 */
export function ConnectorPanel( {
	connector,
	problem,
	isBusy,
	onSave,
	onClose,
}: {
	connector: Connector;
	problem: string | null;
	isBusy: boolean;
	onSave: ( value: Credentials ) => void;
	onClose: () => void;
} ) {
	const { name, method, keySource, value, credentialsUrl } = connector;
	const isPassword = method === 'application_password';
	const [ key, setKey ] = useState( '' );
	const [ username, setUsername ] = useState( '' );
	const hasKey = keySource !== 'none';
	const isFixed = keySource === 'env' || keySource === 'constant';
	const canSave = !! key.trim() && ( ! isPassword || !! username.trim() );

	const link = credentialsUrl && (
		<Link href={ credentialsUrl } openInNewTab>
			{ isPassword
				? __( 'Create an application password' )
				: /* translators: %s: Name of a service. */
					sprintf( __( 'Find your key at %s' ), name ) }
		</Link>
	);

	const formId = 'admin-app-connector';

	const button = hasKey ? (
		<WCButton
			variant="tertiary"
			isDestructive
			__next40pxDefaultSize
			isBusy={ isBusy }
			disabled={ isBusy }
			accessibleWhenDisabled
			onClick={ () => onSave( '' ) }
		>
			{ isPassword ? __( 'Remove password' ) : __( 'Remove key' ) }
		</WCButton>
	) : (
		<WCButton
			variant="primary"
			type="submit"
			form={ formId }
			__next40pxDefaultSize
			isBusy={ isBusy }
			disabled={ ! canSave || isBusy }
			accessibleWhenDisabled
		>
			{ __( 'Save' ) }
		</WCButton>
	);

	return (
		<AdminPanel
			title={ name }
			heading={
				<PanelTitle
					name={ name }
					logo={ connector.id }
					url={ connector.logoUrl }
				/>
			}
			width="details"
			hasPadding
			isOpen
			canClose
			takesFocus
			onClose={ onClose }
			footer={
				! isFixed && (
					<>
						{ button }
						{ /* What removes something is at the start. */ }
						{ hasKey && <span /> }
					</>
				)
			}
		>
			<Stack direction="column" gap="lg">
				{ problem && (
					<Notice.Root intent="error">
						<Notice.Description>{ problem }</Notice.Description>
					</Notice.Root>
				) }
				{ hasKey ? (
					<dl className="admin-app__connector-value">
						<dt>
							{ isPassword ? __( 'Username' ) : __( 'API key' ) }
						</dt>
						<dd>
							{ keySource === 'env' &&
								__( 'Set as an environment variable' ) }
							{ keySource === 'constant' &&
								__( 'Set as a constant in a file' ) }
							{ ! isFixed &&
								( isPassword ? (
									value
								) : (
									<code>{ value }</code>
								) ) }
						</dd>
						<dd>
							{ isFixed
								? __( 'It can only be changed on the server.' )
								: __(
										'To use another one, remove this one first.'
									) }
						</dd>
						{ connector.person && (
							<dd>
								{ sprintf(
									/* translators: 1: Name of a person. 2: Date. */
									__( '%1$s entered it on %2$s.' ),
									connector.person.name,
									connector.connected
								) }
							</dd>
						) }
						{ link && <dd>{ link }</dd> }
					</dl>
				) : (
					<form
						id={ formId }
						onSubmit={ ( event ) => {
							event.preventDefault();
							if ( canSave && ! isBusy ) {
								onSave(
									isPassword
										? {
												username: username.trim(),
												password: key.trim(),
											}
										: key.trim()
								);
							}
						} }
					>
						<Stack direction="column" gap="lg">
							{ isPassword && (
								<InputControl
									label={ __( 'Username' ) }
									value={ username }
									onValueChange={ setUsername }
									autoComplete="off"
									disabled={ isBusy }
								/>
							) }
							<InputControl
								label={
									isPassword
										? __( 'Application password' )
										: __( 'API key' )
								}
								type={ isPassword ? 'password' : 'text' }
								className={
									isPassword
										? undefined
										: 'admin-app__connector-key'
								}
								value={ key }
								onValueChange={ setKey }
								autoComplete={
									isPassword ? 'new-password' : 'off'
								}
								spellCheck={ false }
								disabled={ isBusy }
								// Someone opened the panel to enter it.
								// eslint-disable-next-line jsx-a11y/no-autofocus
								autoFocus
							/>
							{ link && <p>{ link }</p> }
						</Stack>
					</form>
				) }
			</Stack>
		</AdminPanel>
	);
}
