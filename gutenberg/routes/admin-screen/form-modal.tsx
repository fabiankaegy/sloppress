import { Button as WCButton, Modal } from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { Notice, Stack } from '@wordpress/ui';
import { useRun } from './actions';
import { getText } from './dom';
import { getRequest, ServerForm } from './form';
import { ModalActions } from './modal-actions';
import { getFormId, parseForm } from './parse-form';
import { addTerm } from './screens/terms';
import type { AdminScreen } from './types';

/** The forms that the classic screen has next to its list, or next to another form. */
const FORMS = '#addtag, .wp-privacy-request-form, #adduser, #add-new-user-form';
const SUBMIT = 'input[type="submit"]';

/**
 * Returns the forms that show in a dialog. The last one on the classic screen is the one that
 * adds something new.
 *
 * @param screen The screen.
 * @return The forms, with the most important one first.
 */
export const getForms = ( screen: AdminScreen ) =>
	Array.from( screen.content.querySelectorAll< HTMLFormElement >( FORMS ) )
		.filter( ( form ) => form.querySelector( SUBMIT ) )
		.reverse();

function getTitle( form: HTMLFormElement ) {
	const heading =
		form.querySelector( 'h2' ) ??
		form.parentElement?.querySelector( '.form-wrap > h2' ) ??
		form.previousElementSibling;
	return (
		( heading?.matches( 'h2' ) && heading.textContent?.trim() ) ||
		form.querySelector< HTMLInputElement >( SUBMIT )?.value ||
		''
	);
}

/**
 * Sends the form next to a list.
 *
 * @param form   The form.
 * @param screen The screen.
 * @return The error, or the notices of the answer.
 */
async function send(
	form: HTMLFormElement,
	screen: AdminScreen
): Promise< string | HTMLElement > {
	if ( getFormId( form ) === 'addtag' ) {
		return addTerm( form, screen );
	}
	const button = form.querySelector< HTMLElement >( SUBMIT );
	const notices = await screen.submit(
		...getRequest( form, button ?? undefined )
	);
	// The dialog shows the error.
	const error = notices.querySelector( '.notice-error, .error' );
	error?.remove();
	return error ? getText( error ) : notices;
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
							const answer = await send( form, screen );
							if ( answer && typeof answer === 'string' ) {
								setError( answer );
								return undefined;
							}
							onClose();
							return answer;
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
 * The button that opens a form next to a list, such as "Add Category".
 *
 * @param props
 * @param props.form      The form.
 * @param props.screen    The screen.
 * @param props.isPrimary Whether it is the main thing to do here.
 */
export function FormModal( {
	form,
	screen,
	isPrimary = false,
}: {
	form: HTMLFormElement;
	screen: AdminScreen;
	isPrimary?: boolean;
} ) {
	const [ isOpen, setIsOpen ] = useState( false );
	// The heading moves when the form opens.
	const title = useMemo( () => getTitle( form ), [ form ] );
	return (
		<>
			<WCButton
				variant={ isPrimary ? 'primary' : 'secondary' }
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
