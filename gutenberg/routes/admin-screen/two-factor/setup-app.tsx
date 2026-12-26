import { Button as WCButton } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AdminPanel, RequestError } from '@wordpress/routes-admin-app';
import { InputControl, Notice, Stack, Text } from '@wordpress/ui';
import { CopyButton } from '../copy-button';
import { startApp } from './functions';
import type { NewApp } from './types';

const FORM_ID = 'two-factor-app';

/**
 * Sets up an authenticator app: a QR code, and a field for the first code.
 *
 * @param props
 * @param props.isReplacing Whether there is an app already.
 * @param props.problem     Why the last code did not work.
 * @param props.isBusy      Whether the server checks a code.
 * @param props.onConfirm   Checks a code, and turns the app on.
 * @param props.onClose     Closes the panel.
 */
export function SetupApp( {
	isReplacing,
	problem,
	isBusy,
	onConfirm,
	onClose,
}: {
	isReplacing: boolean;
	problem: string | null;
	isBusy: boolean;
	onConfirm: ( code: string ) => void;
	onClose: () => void;
} ) {
	const [ app, setApp ] = useState< NewApp >();
	const [ failure, setFailure ] = useState< string >();
	const [ code, setCode ] = useState( '' );
	// The start of what to do, and not the field: that would open the keyboard of a phone on top of the QR code.
	const start = useRef< HTMLHeadingElement >( null );
	useEffect( () => {
		start.current?.focus();
		startApp().then( setApp, ( error ) =>
			setFailure(
				error instanceof RequestError
					? error.message
					: __( 'That did not work. Please try again.' )
			)
		);
	}, [] );

	const digits = code.replace( /\s/g, '' );
	const canConfirm = !! app && /^\d{6}$/.test( digits );
	const error = problem ?? failure;
	return (
		<AdminPanel
			title={
				isReplacing
					? __( 'Replace the app' )
					: __( 'Set up an authenticator app' )
			}
			width="details"
			hasPadding
			isOpen
			canClose
			onClose={ onClose }
			footer={
				<WCButton
					variant="primary"
					type="submit"
					form={ FORM_ID }
					__next40pxDefaultSize
					isBusy={ isBusy }
					disabled={ ! canConfirm || isBusy }
					accessibleWhenDisabled
				>
					{ isReplacing ? __( 'Replace' ) : __( 'Turn on' ) }
				</WCButton>
			}
		>
			<Stack direction="column" gap="lg">
				{ isReplacing && (
					<Text>
						{ __(
							'The app that you have now works until you have entered a code from the new one.'
						) }
					</Text>
				) }
				<section className="two-factor__step">
					<h3 ref={ start } tabIndex={ -1 }>
						{ __( '1. Scan the QR code' ) }
					</h3>
					<Text>
						{ __(
							'Use the authenticator app on your phone. Many password managers can do this too.'
						) }
					</Text>
					<div
						className="two-factor__image"
						// WordPress made the image, from numbers.
						dangerouslySetInnerHTML={ { __html: app?.image ?? '' } }
					/>
					{ /* On a phone, the camera can not see the code. */ }
					<WCButton
						className="two-factor__open-app"
						variant="secondary"
						__next40pxDefaultSize
						href={ app?.uri }
					>
						{ __( 'Open in an app on this phone' ) }
					</WCButton>
					<div className="two-factor__key">
						<Text>{ __( 'Or enter this key in your app:' ) }</Text>
						<div className="two-factor__key-value">
							<code>
								{ app?.secret.match( /.{1,4}/g )?.join( ' ' ) ??
									' ' }
							</code>
							<CopyButton
								label={ __( 'Copy the key' ) }
								onCopy={ () =>
									navigator.clipboard.writeText(
										app?.secret ?? ''
									)
								}
							/>
						</div>
					</div>
				</section>
				<form
					id={ FORM_ID }
					className="two-factor__step"
					onSubmit={ ( event ) => {
						event.preventDefault();
						if ( canConfirm && ! isBusy ) {
							onConfirm( digits );
						}
					} }
				>
					<h3>{ __( '2. Enter the code from the app' ) }</h3>
					{ error && (
						<Notice.Root intent="error">
							<Notice.Description>{ error }</Notice.Description>
						</Notice.Root>
					) }
					<InputControl
						label={ __( 'Authentication code' ) }
						className="two-factor__code"
						value={ code }
						onValueChange={ setCode }
						inputMode="numeric"
						autoComplete="one-time-code"
						maxLength={ 7 }
						disabled={ isBusy }
					/>
				</form>
			</Stack>
		</AdminPanel>
	);
}
