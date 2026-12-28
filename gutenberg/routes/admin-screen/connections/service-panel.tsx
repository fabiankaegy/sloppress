import { Button as WCButton, FormFileUpload } from '@wordpress/components';
import { useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { InputControl, Link, Notice, Stack, Text } from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';
import { AppForm } from './app-form';
import { PanelTitle } from './parts';
import type { ShownConnector } from './services';

/**
 * The file with the key of a service.
 *
 * @param props
 * @param props.label      What the service calls it.
 * @param props.isDisabled Whether it can not be changed at the moment.
 * @param props.onChange   Gets the content of the file.
 */
function KeyFile( {
	label,
	isDisabled,
	onChange,
}: {
	label: string;
	isDisabled: boolean;
	onChange: ( content: string ) => void;
} ) {
	const id = useId();
	const [ name, setName ] = useState( '' );
	return (
		<Stack direction="column" gap="sm" align="flex-start">
			<Text render={ <span id={ id } /> }>{ label }</Text>
			<FormFileUpload
				accept=".json,application/json"
				onChange={ async ( { currentTarget } ) => {
					const file = currentTarget.files?.[ 0 ];
					if ( file ) {
						setName( file.name );
						onChange( await file.text() );
					}
				} }
				render={ ( { openFileDialog } ) => (
					<WCButton
						variant="secondary"
						__next40pxDefaultSize
						disabled={ isDisabled }
						accessibleWhenDisabled
						aria-describedby={ id }
						onClick={ openFileDialog }
					>
						{ name
							? __( 'Choose another file' )
							: __( 'Choose file' ) }
					</WCButton>
				) }
			/>
			{ name && <Text>{ name }</Text> }
		</Stack>
	);
}

/**
 * The connection to a service: what to do for it, its key, and whether it works.
 *
 * @param props
 * @param props.connector The connector.
 * @param props.problem   Why the last change did not work.
 * @param props.isBusy    Whether the server saves it.
 * @param props.usedFor   What the site does with it, with a way to choose another service when there is one.
 * @param props.onSave    Saves another key, or disconnects with an empty one.
 * @param props.onSaveApp Saves the app for the login.
 * @param props.onCheck   Asks the service again.
 * @param props.onClose   Closes the panel.
 */
export function ServicePanel( {
	connector: { id, name, logo, logoUrl, keySource, credentialsUrl, service },
	problem,
	isBusy,
	usedFor,
	onSave,
	onSaveApp,
	onCheck,
	onClose,
}: {
	connector: ShownConnector;
	problem: string | null;
	isBusy: boolean;
	usedFor: { label: string; hint?: string; onChange?: () => void }[];
	onSave: ( key: string ) => Promise< boolean >;
	onSaveApp: ( appId: string, secret: string ) => void;
	onCheck: () => void;
	onClose: () => void;
} ) {
	const {
		state,
		reason,
		account,
		checked,
		keyLabel,
		help,
		isFile,
		warnings,
		login,
	} = service!;
	const [ key, setKey ] = useState( '' );
	const [ isAsking, setIsAsking ] = useState( false );
	const needsApp = !! login && login.appSource === 'none';
	const isFixed = keySource === 'env' || keySource === 'constant';
	// Another key solves these.
	const needsKey =
		! isFixed &&
		( state === 'none' ||
			state === 'refused' ||
			state === 'unreadable' ||
			// A copy of a site can not use the login of the other one.
			( !! login && state === 'paused' ) );
	const getDisconnectText = () => {
		const sentences: string[] = [];
		if ( ! login ) {
			sentences.push(
				__(
					'WordPress forgets the key. Nothing changes in the service.'
				)
			);
		} else if ( state === 'paused' ) {
			// It belongs to the other site, which still needs it.
			sentences.push( __( 'WordPress forgets the login on this site.' ) );
		} else {
			sentences.push(
				sprintf(
					/* translators: %1$s: Name of a service. */
					__(
						'WordPress forgets the login, and asks %1$s to end it. If %1$s still lists WordPress after that, remove it there.'
					),
					name
				)
			);
		}
		sentences.push(
			__( 'AI and apps can’t use this connection anymore.' )
		);
		if ( usedFor.length ) {
			sentences.push(
				sprintf(
					/* translators: %s: What the site does with a service, such as "Import drafts". */
					__( 'This stops working: %s.' ),
					usedFor.map( ( { label } ) => label ).join( ', ' )
				)
			);
		}
		if ( login?.isForPeople ) {
			sentences.push(
				__( 'People who connected their own account stay connected.' )
			);
		}
		return sentences.join( ' ' );
	};
	const formId = 'admin-app-connector';

	return (
		<AdminPanel
			title={ name }
			heading={
				<PanelTitle name={ name } logo={ id } url={ logoUrl }>
					{ logo }
				</PanelTitle>
			}
			width="details"
			hasPadding
			isOpen
			canClose
			takesFocus
			onClose={ onClose }
			footer={
				( needsKey || ! isFixed ) && (
					<>
						{ state !== 'none' && ! isFixed && (
							<WCButton
								variant="tertiary"
								isDestructive
								__next40pxDefaultSize
								disabled={ isBusy }
								accessibleWhenDisabled
								onClick={ () => setIsAsking( true ) }
							>
								{ __( 'Disconnect' ) }
							</WCButton>
						) }
						{ /* What removes something is at the start. */ }
						{ ! needsKey && ! needsApp && <span /> }
						{ needsKey && login && ! needsApp && (
							<WCButton
								variant="primary"
								__next40pxDefaultSize
								href={ login.url }
							>
								{ sprintf(
									/* translators: %s: Name of a service. */
									__( 'Connect with %s' ),
									name
								) }
							</WCButton>
						) }
						{ needsApp && (
							<WCButton
								variant="primary"
								type="submit"
								form={ formId }
								__next40pxDefaultSize
								isBusy={ isBusy }
								disabled={ isBusy }
								accessibleWhenDisabled
							>
								{ __( 'Save' ) }
							</WCButton>
						) }
						{ needsKey && ! login && (
							<WCButton
								variant="primary"
								type="submit"
								form={ formId }
								__next40pxDefaultSize
								isBusy={ isBusy }
								disabled={ ! key.trim() || isBusy }
								accessibleWhenDisabled
							>
								{ isBusy
									? __( 'Connecting…' )
									: __( 'Connect' ) }
							</WCButton>
						) }
					</>
				)
			}
		>
			<Stack direction="column" gap="lg">
				{ ( problem || reason ) && (
					<Notice.Root
						intent={
							problem || state !== 'paused' ? 'error' : 'warning'
						}
					>
						<Notice.Description>
							{ problem || reason }
						</Notice.Description>
						{ ! problem &&
							( ( state === 'paused' && ! login ) ||
								state === 'unchecked' ||
								state === 'changed' ) && (
								<Notice.Actions>
									<WCButton
										variant="secondary"
										size="compact"
										isBusy={ isBusy }
										disabled={ isBusy }
										accessibleWhenDisabled
										onClick={ onCheck }
									>
										{ state === 'paused'
											? __( 'Use it on this site' )
											: __( 'Try again' ) }
									</WCButton>
								</Notice.Actions>
							) }
					</Notice.Root>
				) }
				{ state !== 'none' && (
					<dl className="admin-app__connector-value">
						{ account && (
							<>
								<dt>{ __( 'Account' ) }</dt>
								<dd>{ account }</dd>
							</>
						) }
						{ isFixed && (
							<>
								<dt>{ keyLabel }</dt>
								<dd>
									{ keySource === 'env'
										? __( 'Set as an environment variable' )
										: __( 'Set as a constant in a file' ) }
								</dd>
							</>
						) }
						{ checked && (
							<>
								<dt>{ __( 'Last checked' ) }</dt>
								<dd>
									{ checked }{ ' ' }
									{ state === 'connected' && (
										<WCButton
											variant="link"
											disabled={ isBusy }
											accessibleWhenDisabled
											onClick={ onCheck }
										>
											{ __( 'Check now' ) }
										</WCButton>
									) }
								</dd>
							</>
						) }
						{ usedFor.length > 0 && (
							<>
								<dt>{ __( 'Used for' ) }</dt>
								{ usedFor.map(
									( { label, hint, onChange } ) => (
										<dd key={ label }>
											{ label }
											{ hint && ` (${ hint })` }{ ' ' }
											{ onChange && (
												<WCButton
													variant="link"
													aria-label={ sprintf(
														/* translators: %s: What the site does with a service. */
														__(
															'Choose the service for “%s”'
														),
														label
													) }
													onClick={ onChange }
												>
													{ __( 'Change' ) }
												</WCButton>
											) }
										</dd>
									)
								) }
							</>
						) }
					</dl>
				) }
				{ needsApp && (
					<>
						{ help && <Text>{ help }</Text> }
						{ credentialsUrl && (
							<Link href={ credentialsUrl } openInNewTab>
								{ sprintf(
									/* translators: %s: Name of a service. */
									__( 'Open %s' ),
									name
								) }
							</Link>
						) }
						<AppForm
							name={ name }
							redirectUrl={ login.redirectUrl }
							isBusy={ isBusy }
							formId={ formId }
							onSave={ onSaveApp }
						/>
					</>
				) }
				{ login?.appSource === 'database' && state === 'none' && (
					<Text>
						{ sprintf(
							/* translators: %s: ID of an app. */
							__( 'App ID: %s' ),
							login.appId
						) }{ ' ' }
						<WCButton
							variant="link"
							disabled={ isBusy }
							accessibleWhenDisabled
							onClick={ () => onSaveApp( '', '' ) }
						>
							{ __( 'Use another app' ) }
						</WCButton>
					</Text>
				) }
				{ login?.isForPeople && ! needsApp && (
					<Text>
						{ __(
							'This connects the whole site. People can also connect their own account in their profile.'
						) }
					</Text>
				) }
				{ needsKey && ! login && (
					<form
						id={ formId }
						onSubmit={ ( event ) => {
							event.preventDefault();
							if ( key.trim() && ! isBusy ) {
								void onSave( key.trim() );
							}
						} }
					>
						<Stack direction="column" gap="lg">
							{ help && <Text>{ help }</Text> }
							{ credentialsUrl && (
								<Link href={ credentialsUrl } openInNewTab>
									{ sprintf(
										/* translators: %s: Name of a service. */
										__( 'Open %s' ),
										name
									) }
								</Link>
							) }
							{ isFile ? (
								<KeyFile
									label={ keyLabel }
									isDisabled={ isBusy }
									onChange={ setKey }
								/>
							) : (
								<InputControl
									label={ keyLabel }
									type="password"
									value={ key }
									onValueChange={ setKey }
									autoComplete="off"
									disabled={ isBusy }
									// Someone opened the panel to enter it.
									// eslint-disable-next-line jsx-a11y/no-autofocus
									autoFocus
								/>
							) }
						</Stack>
					</form>
				) }
				{ warnings.map( ( warning ) => (
					<Notice.Root key={ warning } intent="info">
						<Notice.Description>{ warning }</Notice.Description>
					</Notice.Root>
				) ) }
			</Stack>
			{ isAsking && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: Name of a service. */
						__( 'Disconnect %s?' ),
						name
					) }
					label={ __( 'Disconnect' ) }
					isDestructive
					text={ getDisconnectText() }
					onClose={ () => setIsAsking( false ) }
					onConfirm={ () => onSave( '' ) }
				/>
			) }
		</AdminPanel>
	);
}
