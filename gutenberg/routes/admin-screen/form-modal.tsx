import { Button as WCButton, Modal } from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { Notice, Stack } from '@wordpress/ui';
import { useRun } from './actions';
import { getText } from './dom';
import { getRequest, ServerForm } from './form';
import { ModalActions } from './modal-actions';
import { parseForm } from './parse-form';
import { addTerm } from './screens/terms';
import type { AdminScreen } from './types';

/** The forms that the classic screen has next to its list. */
const FORMS = '#addtag, .wp-privacy-request-form';
const SUBMIT = 'input[type="submit"]';

/**
 * Sends the form next to a list.
 *
 * @param form   The form.
 * @param screen The screen.
 * @return The error, or an empty string.
 */
async function send( form: HTMLFormElement, screen: AdminScreen ) {
	if ( form.id === 'addtag' ) {
		return addTerm( form, screen );
	}
	const button = form.querySelector< HTMLElement >( SUBMIT );
	const notices = await screen.submit(
		...getRequest( form, button ?? undefined )
	);
	return getText( notices.querySelector( '.notice-error, .error' ) );
}

function FormDialog( {
	form: newForm,
	screen,
	title,
	onClose,
}: {
	form: HTMLFormElement;
	screen: AdminScreen;
	title: string;
	onClose: () => void;
} ) {
	// After an error, the user goes on with the same form, and not with an empty one.
	const [ form ] = useState( newForm );
	const [ error, setError ] = useState( '' );
	const parsed = useMemo( () => {
		const { sections, ...rest } = parseForm( form );
		return {
			...rest,
			sections: sections.map( ( section ) =>
				// The modal has the same title.
				section.title === title ? { ...section, title: '' } : section
			),
		};
	}, [ form, title ] );
	const { run, isBusy } = useRun();
	return (
		<Modal title={ title } onRequestClose={ onClose } size="medium">
			<form
				onSubmit={ ( event ) => {
					event.preventDefault();
					if ( ! isBusy ) {
						void run( async () => {
							const message = await send( form, screen );
							setError( message );
							if ( ! message ) {
								onClose();
							}
						} );
					}
				} }
			>
				<Stack direction="column" gap="xl">
					{ error && (
						<Notice.Root intent="error">
							<Notice.Description>{ error }</Notice.Description>
						</Notice.Root>
					) }
					<ServerForm parsed={ parsed } />
					<ModalActions
						label={ title }
						isBusy={ isBusy }
						onCancel={ onClose }
					/>
				</Stack>
			</form>
		</Modal>
	);
}

/**
 * The button that opens the form next to a list, such as "Add Category".
 *
 * @param props
 * @param props.screen The screen.
 */
export function FormModal( { screen }: { screen: AdminScreen } ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const form = screen.content.querySelector< HTMLFormElement >( FORMS );
	const submit = form?.querySelector< HTMLInputElement >( SUBMIT );
	if ( ! form || ! submit ) {
		return null;
	}
	const title =
		(
			form.querySelector( 'h2' ) ??
			form.parentElement?.querySelector( '.form-wrap > h2' )
		)?.textContent?.trim() || submit.value;
	return (
		<>
			<WCButton
				variant="primary"
				size="compact"
				onClick={ () => setIsOpen( true ) }
			>
				{ title }
			</WCButton>
			{ isOpen && (
				<FormDialog
					form={ form }
					screen={ screen }
					title={ title }
					onClose={ () => setIsOpen( false ) }
				/>
			) }
		</>
	);
}
