import { Button as WCButton } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { download, page } from '@wordpress/icons';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { Notice, Stack, Text } from '@wordpress/ui';
import { CopyButton } from '../copy-button';

/** The codes as text, with what they are for, because people find the file again years later. */
function getText( codes: string[] ) {
	return [
		sprintf(
			/* translators: %s: Address of the site. */
			__( 'Recovery codes for %s' ),
			window.location.host
		),
		__( 'Each code works once.' ),
		'',
		...codes,
		'',
	].join( '\n' );
}

function saveAsFile( codes: string[] ) {
	const url = URL.createObjectURL(
		new Blob( [ getText( codes ) ], { type: 'text/plain' } )
	);
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = `${ window.location.hostname }-recovery-codes.txt`;
	link.click();
	setTimeout( () => URL.revokeObjectURL( url ), 1000 );
}

/** Prints only the codes, from a frame, because the admin has much more on the page. */
function print( codes: string[] ) {
	const frame = document.createElement( 'iframe' );
	frame.hidden = true;
	document.body.append( frame );
	const { contentDocument, contentWindow } = frame;
	const text = contentDocument!.createElement( 'pre' );
	text.textContent = getText( codes );
	text.style.font = '16px/1.6 monospace';
	contentDocument!.body.append( text );
	contentWindow!.addEventListener( 'afterprint', () => frame.remove() );
	contentWindow!.print();
}

/**
 * The new recovery codes. This is the only time that someone can see them.
 *
 * @param props
 * @param props.codes  The codes.
 * @param props.onDone Closes the panel.
 */
export function RecoveryCodes( {
	codes,
	onDone,
}: {
	codes: string[];
	onDone: () => void;
} ) {
	return (
		<AdminPanel
			title={ __( 'Save your recovery codes' ) }
			width="details"
			hasPadding
			isOpen
			onClose={ onDone }
			footer={
				<WCButton
					variant="primary"
					__next40pxDefaultSize
					onClick={ onDone }
				>
					{ __( 'I have saved them' ) }
				</WCButton>
			}
		>
			<Stack direction="column" gap="lg">
				<Text>
					{ __(
						'With one of these codes, you can log in when you do not have your device. Each code works once.'
					) }
				</Text>
				<ol className="two-factor__codes">
					{ codes.map( ( code ) => (
						<li key={ code }>
							<code>{ code }</code>
						</li>
					) ) }
				</ol>
				<div className="two-factor__save">
					<CopyButton
						hasText
						label={ __( 'Copy' ) }
						onCopy={ () =>
							navigator.clipboard.writeText( getText( codes ) )
						}
					/>
					<WCButton
						variant="tertiary"
						size="compact"
						icon={ download }
						onClick={ () => saveAsFile( codes ) }
					>
						{ __( 'Download' ) }
					</WCButton>
					<WCButton
						variant="tertiary"
						size="compact"
						icon={ page }
						onClick={ () => print( codes ) }
					>
						{ __( 'Print' ) }
					</WCButton>
				</div>
				<Notice.Root intent="warning">
					<Notice.Description>
						{ __(
							'Nobody can show you these codes again, so save them now. A good place is a password manager, or paper.'
						) }
					</Notice.Description>
				</Notice.Root>
			</Stack>
		</AdminPanel>
	);
}
