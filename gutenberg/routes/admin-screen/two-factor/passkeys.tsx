import { Button as WCButton, DropdownMenu, Modal } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { login, moreVertical } from '@wordpress/icons';
import type { useAdminScreen } from '@wordpress/routes-admin-app';
import { Badge, InputControl, Notice, Stack, Text } from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';
import { Factor } from './factor';
import {
	addPasskey,
	getPasskeys,
	removePasskey,
	renamePasskey,
} from './functions';
import { BrowserError, getMessage } from './messages';
import type { Passkey, TwoFactorData } from './types';

type Change = ReturnType< typeof useAdminScreen >[ 'change' ];

function getText( { created, used, works, domain }: Passkey ) {
	if ( ! works ) {
		return sprintf(
			/* translators: %s: A domain, such as example.com. */
			__( 'Only works at %s. You can remove it.' ),
			domain
		);
	}
	return used
		? sprintf(
				/* translators: 1: Date, 2: Time, such as "2 hours". */
				__( 'Added on %1$s. Last used %2$s ago.' ),
				created,
				used
			)
		: /* translators: %s: Date. */
			sprintf( __( 'Added on %s. Not used yet.' ), created );
}

/** Guesses what someone would call the passkey, so that most people do not have to write anything. */
function getName() {
	const names: Array< [ RegExp, string ] > = [
		[ /iPhone/, 'iPhone' ],
		[ /iPad/, 'iPad' ],
		[ /Android/, 'Android' ],
		[ /Macintosh/, 'Mac' ],
		[ /Windows/, 'Windows' ],
		[ /CrOS/, 'Chromebook' ],
		[ /Linux/, 'Linux' ],
	];
	return (
		names.find( ( [ pattern ] ) =>
			pattern.test( window.navigator.userAgent )
		)?.[ 1 ] ?? __( 'Passkey' )
	);
}

/**
 * The passkeys of someone, each with its name.
 *
 * @param props
 * @param props.screen     The data of the screen.
 * @param props.change     Changes something on the server.
 * @param props.confirmed  Asks for a second factor first, when that is needed.
 * @param props.isDisabled Whether something else has to be done first.
 * @param props.onAdd      Starts to add one.
 */
export function Passkeys( {
	screen: { passkeys, canAdd, isOn, app },
	change,
	confirmed,
	isDisabled,
	onAdd,
}: {
	screen: TwoFactorData;
	change: Change;
	confirmed: ( run: () => void ) => void;
	isDisabled: boolean;
	onAdd: () => void;
} ) {
	const [ renamed, setRenamed ] = useState< Passkey >();
	const [ removed, setRemoved ] = useState< Passkey >();
	const isLast = isOn && ! app && passkeys.length === 1;
	return (
		<>
			<Factor
				icon={ login }
				title={ __( 'Passkeys' ) }
				text={
					canAdd
						? __(
								'Log in as you unlock your device: with your finger, your face or a PIN. There is no password to remember, or to steal.'
							)
						: __(
								'Browsers only have passkeys at an address with HTTPS. This site does not use it.'
							)
				}
				list={
					passkeys.length > 0 && (
						<ul className="two-factor__passkeys">
							{ passkeys.map( ( passkey ) => (
								<li key={ passkey.key }>
									<div>
										<h4>
											{ passkey.name }{ ' ' }
											{ passkey.works &&
												passkey.isSynced && (
													<Badge intent="none">
														{ __( 'Synced' ) }
													</Badge>
												) }
											{ ! passkey.works && (
												<Badge intent="medium">
													{ __(
														'Does not work here'
													) }
												</Badge>
											) }
										</h4>
										<p>{ getText( passkey ) }</p>
									</div>
									<DropdownMenu
										icon={ moreVertical }
										label={ sprintf(
											/* translators: %s: Name of a passkey. */
											__( 'Actions for %s' ),
											passkey.name
										) }
										toggleProps={ { size: 'compact' } }
										controls={ [
											{
												title: __( 'Rename' ),
												onClick: () =>
													setRenamed( passkey ),
											},
											{
												title: __( 'Remove' ),
												onClick: () =>
													confirmed( () =>
														setRemoved( passkey )
													),
											},
										] }
									/>
								</li>
							) ) }
						</ul>
					)
				}
			>
				{ canAdd && (
					<WCButton
						variant={
							isOn || passkeys.length ? 'secondary' : 'primary'
						}
						size="compact"
						disabled={ isDisabled }
						accessibleWhenDisabled
						onClick={ onAdd }
					>
						{ __( 'Add passkey' ) }
					</WCButton>
				) }
			</Factor>
			{ renamed && (
				<RenamePasskey
					passkey={ renamed }
					change={ change }
					onClose={ () => setRenamed( undefined ) }
				/>
			) }
			{ removed && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: Name of a passkey. */
						__( 'Remove the passkey “%s”?' ),
						removed.name
					) }
					text={
						isLast
							? __(
									'It is the last one, and you have no app. Two-factor authentication is then off, and your password is enough to log in.'
								)
							: __(
									'You can not log in with it anymore. Your device still shows it until you delete it there.'
								)
					}
					label={ __( 'Remove' ) }
					isDestructive
					onClose={ () => setRemoved( undefined ) }
					onConfirm={ async () => {
						await change( async () => {
							await removePasskey( removed.key );
							return {
								content: __( 'Passkey removed.' ),
								isVisible: true,
							};
						}, __( 'The passkey could not be removed.' ) );
					} }
				/>
			) }
		</>
	);
}

function RenamePasskey( {
	passkey,
	change,
	onClose,
}: {
	passkey: Passkey;
	change: Change;
	onClose: () => void;
} ) {
	const [ name, setName ] = useState( passkey.name );
	return (
		<Modal
			title={ __( 'Rename passkey' ) }
			size="small"
			focusOnMount="firstInputElement"
			onRequestClose={ onClose }
		>
			<form
				onSubmit={ ( event ) => {
					event.preventDefault();
					onClose();
					void change( async () => {
						await renamePasskey( passkey.key, name );
						return {
							content: __( 'Passkey renamed.' ),
							isVisible: true,
						};
					}, __( 'The passkey could not be renamed.' ) );
				} }
			>
				<Stack direction="column" gap="lg">
					<InputControl
						label={ __( 'Name' ) }
						value={ name }
						onValueChange={ setName }
						maxLength={ 60 }
					/>
					<div className="two-factor__dialog-actions">
						<WCButton
							variant="tertiary"
							__next40pxDefaultSize
							onClick={ onClose }
						>
							{ __( 'Cancel' ) }
						</WCButton>
						<WCButton
							variant="primary"
							type="submit"
							__next40pxDefaultSize
							disabled={ ! name.trim() }
							accessibleWhenDisabled
						>
							{ __( 'Save' ) }
						</WCButton>
					</div>
				</Stack>
			</form>
		</Modal>
	);
}

/**
 * Adds a passkey. The dialog of the browser opens after the click here, because browsers want one.
 *
 * @param props
 * @param props.screen  The data of the screen.
 * @param props.change  Changes something on the server.
 * @param props.onAdded Runs when it is there.
 * @param props.onClose Closes the dialog.
 */
export function AddPasskey( {
	screen: { domain },
	change,
	onAdded,
	onClose,
}: {
	screen: TwoFactorData;
	change: Change;
	onAdded: () => void;
	onClose: () => void;
} ) {
	const [ name, setName ] = useState( getName );
	const [ problem, setProblem ] = useState< string >();
	const [ isBusy, setIsBusy ] = useState( false );
	const [ question, setQuestion ] = useState< Promise< object > >();
	const ask = () => {
		const next = getPasskeys()?.ask( 'create' );
		next?.catch( () => {} );
		setQuestion( next );
	};
	useEffect( ask, [] );

	const passkeys = getPasskeys();
	const add = async () => {
		setIsBusy( true );
		setProblem( undefined );
		await change( async () => {
			try {
				const answer = await passkeys!
					// The question can have failed since it was asked, such as when there was no connection.
					.create(
						await question!.catch( () => passkeys!.ask( 'create' ) )
					)
					.catch( ( error ) => {
						throw new BrowserError( passkeys!.getMessage( error ) );
					} );
				await addPasskey( answer, name );
				onAdded();
			} catch ( error ) {
				setProblem( getMessage( error ) );
				setIsBusy( false );
				ask();
				return undefined;
			}
			return { content: __( 'Passkey added.' ), isVisible: true };
		} );
	};
	return (
		<Modal
			title={ __( 'Add a passkey' ) }
			size="small"
			focusOnMount="firstInputElement"
			onRequestClose={ onClose }
		>
			<form
				onSubmit={ ( event ) => {
					event.preventDefault();
					void add();
				} }
			>
				<Stack direction="column" gap="lg">
					{ ! passkeys && (
						<Notice.Root intent="error">
							<Notice.Description>
								{ __( 'This browser can not use passkeys.' ) }
							</Notice.Description>
						</Notice.Root>
					) }
					{ problem && (
						<Notice.Root intent="error">
							<Notice.Description>{ problem }</Notice.Description>
						</Notice.Root>
					) }
					<Text>
						{ __(
							'Your device asks for your finger, your face or your PIN now, and each time that you log in. That stays on your device: WordPress never gets it.'
						) }
					</Text>
					<Text>
						{ sprintf(
							/* translators: %s: A domain, such as example.com. */
							__(
								'The passkey only works at %s, so nobody can use it on a fake site.'
							),
							domain
						) }
					</Text>
					<InputControl
						label={ __( 'Name' ) }
						description={ __(
							'For your list of passkeys, so that you know which device it is.'
						) }
						value={ name }
						onValueChange={ setName }
						maxLength={ 60 }
						disabled={ isBusy }
					/>
					<div className="two-factor__dialog-actions">
						<WCButton
							variant="tertiary"
							__next40pxDefaultSize
							onClick={ onClose }
						>
							{ __( 'Cancel' ) }
						</WCButton>
						<WCButton
							variant="primary"
							type="submit"
							__next40pxDefaultSize
							isBusy={ isBusy }
							disabled={ isBusy || ! passkeys || ! question }
							accessibleWhenDisabled
						>
							{ __( 'Create passkey' ) }
						</WCButton>
					</div>
				</Stack>
			</form>
		</Modal>
	);
}

/**
 * Offers a second step after the password. It shows once after the first passkey. Later, the button is on the screen.
 *
 * @param props
 * @param props.onAccept Turns it on.
 * @param props.onClose  Leaves everything as it is.
 */
export function OfferSecondStep( {
	onAccept,
	onClose,
}: {
	onAccept: () => void;
	onClose: () => void;
} ) {
	return (
		<Modal
			title={ __( 'Your passkey works now' ) }
			size="small"
			focusOnMount="firstContentElement"
			onRequestClose={ onClose }
		>
			<Stack direction="column" gap="lg">
				<Text>
					{ __(
						'Your password alone still works too, also for somebody who steals it. WordPress can ask for your passkey after the password.'
					) }
				</Text>
				<Text>
					{ __(
						'You also get recovery codes, for when you do not have your device.'
					) }
				</Text>
				<div className="two-factor__dialog-actions">
					<WCButton
						variant="tertiary"
						__next40pxDefaultSize
						onClick={ onClose }
					>
						{ __( 'Not now' ) }
					</WCButton>
					<WCButton
						variant="primary"
						__next40pxDefaultSize
						onClick={ onAccept }
					>
						{ __( 'Turn on two-factor' ) }
					</WCButton>
				</div>
			</Stack>
		</Modal>
	);
}
