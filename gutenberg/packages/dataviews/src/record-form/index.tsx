import clsx from 'clsx';
import { useEvent } from '@wordpress/compose';
import { useEffect, useMemo } from '@wordpress/element';
import { isKeyboardEvent } from '@wordpress/keycodes';
import { Card } from '@wordpress/ui';
import DataForm from '../dataform';
import type { Form, RecordFormProps } from '../types';

export { default as useRecordForm } from './use-record-form';

/**
 * Splits a form into its cards, which hold what the item consists of, and the
 * fields next to them.
 *
 * @param form The form.
 */
function splitForm( form: Form ): { main: Form; side?: Form } {
	const fields = form.fields ?? [];
	const cards = fields.filter(
		( field ) => typeof field !== 'string' && field.layout?.type === 'card'
	);
	if ( cards.length === 0 || cards.length === fields.length ) {
		return { main: form };
	}
	return {
		main: { ...form, fields: cards },
		side: {
			...form,
			fields: fields.filter( ( field ) => ! cards.includes( field ) ),
		},
	};
}

/**
 * The form of one item, for a page, a drawer, or a dialog. The cards of the form
 * are the main column. All other fields are next to them, or below them when
 * there is no space. A form without cards is a single column.
 *
 * @param props            Most come from `useRecordForm`.
 * @param props.formRef    A ref for the form element.
 * @param props.label      The name of the form for screen readers.
 * @param props.form       Which fields to show, and how.
 * @param props.onSubmit   Called for the Enter key in a field and the save shortcut.
 * @param props.aside      What to show next to the main column.
 * @param props.header     What to show above both columns.
 * @param props.children   What to show below the cards of the main column.
 * @param props.attributes Attributes of the form element.
 */
export default function RecordForm< Item >( {
	formRef,
	label,
	form,
	onSubmit,
	aside,
	header,
	children,
	attributes,
	...props
}: RecordFormProps< Item > ) {
	const { main, side } = useMemo( () => splitForm( form ), [ form ] );
	const hasSide = !! side || !! aside;

	const submit = useEvent( () => onSubmit?.() );
	const hasSubmit = !! onSubmit;
	const isSentByScripts = !! attributes?.action;
	useEffect( () => {
		if ( ! hasSubmit ) {
			return;
		}
		const onKeyDown = ( event: KeyboardEvent ) => {
			const dialog =
				formRef.current?.ownerDocument.activeElement?.closest(
					'[role="dialog"]'
				);
			if (
				! isKeyboardEvent.primary( event as any, 's' ) ||
				// Something is open above the form.
				( dialog && ! dialog.contains( formRef.current ) )
			) {
				return;
			}
			event.preventDefault();
			event.stopPropagation();
			submit();
		};
		window.addEventListener( 'keydown', onKeyDown, true );
		return () => window.removeEventListener( 'keydown', onKeyDown, true );
	}, [ formRef, hasSubmit, submit ] );

	return (
		<form
			{ ...attributes }
			ref={ formRef }
			noValidate
			aria-label={ label }
			className="dataforms-record"
			onSubmit={ ( event ) => {
				if ( isSentByScripts ) {
					return;
				}
				event.preventDefault();
				// A dialog in a control is inside of the form for React.
				if ( event.target === event.currentTarget ) {
					submit();
				}
			} }
		>
			{ header }
			<div
				className={ clsx( 'dataforms-record__columns', {
					'has-side': hasSide,
				} ) }
			>
				<div className="dataforms-record__main">
					<DataForm { ...props } form={ main } />
					{ children }
				</div>
				{ hasSide && (
					<div className="dataforms-record__side">
						{ side && (
							<Card.Root className="dataforms-record__card">
								<Card.Content>
									<DataForm { ...props } form={ side } />
								</Card.Content>
							</Card.Root>
						) }
						{ aside }
					</div>
				) }
			</div>
			{ /* Without a submit button, the Enter key does nothing. */ }
			{ hasSubmit && ! isSentByScripts && (
				<button type="submit" hidden />
			) }
		</form>
	);
}
