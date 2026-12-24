import { Button as WCButton } from '@wordpress/components';
import { RecordForm, useRecordForm } from '@wordpress/dataviews';
import type { DataFormControlProps, Field, Form } from '@wordpress/dataviews';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	Stack,
	// eslint-disable-next-line @wordpress/use-recommended-components -- The controls of DataForm use it too.
	ValidatedInputControl,
} from '@wordpress/ui';
import { detectFact } from '../../../packages/editor/src/components/bits/fact-type';
import type { FactType, FactValues } from './types';

/** A text that is longer than this gets a field with several lines. */
const LONG_TEXT = 60;

export const getTypes = (): { value: FactType; label: string }[] => [
	{ value: 'string', label: __( 'Text' ) },
	{ value: 'url', label: __( 'Link' ) },
	{ value: 'date', label: __( 'Date' ) },
];

// The date field of the browser. The control of DataForm always shows a calendar, and
// has "Past week", which is for filters.
function DateControl( {
	data,
	field,
	onChange,
	markWhenOptional,
	validity,
}: DataFormControlProps< FactValues > ) {
	return (
		<ValidatedInputControl
			type="date"
			required
			markWhenOptional={ markWhenOptional }
			label={ field.label }
			value={ data.value }
			onValueChange={ ( value ) => onChange( { value } ) }
			customValidity={ validity?.custom }
		/>
	);
}

function getFields( type: FactType, isLong: boolean ): Field< FactValues >[] {
	return [
		{
			id: 'label',
			label: __( 'Name' ),
			type: 'text',
			isValid: { required: true },
		},
		{
			id: 'value',
			label: __( 'Value' ),
			isValid: { required: true },
			...( type === 'string'
				? { type: 'text', Edit: isLong ? 'textarea' : 'text' }
				: { type, ...( type === 'date' && { Edit: DateControl } ) } ),
		},
		{
			id: 'type',
			label: __( 'Type' ),
			type: 'text',
			elements: getTypes(),
			isValid: { required: true },
		},
	] as Field< FactValues >[];
}

const FORM: Form = {
	layout: { type: 'regular' },
	fields: [
		{
			id: 'fact',
			layout: { type: 'row', alignment: 'start' },
			children: [ 'label', 'value', 'type' ],
		},
	],
};

const NEW_FACT: FactValues = { label: '', type: 'string', value: '' };

/**
 * The form for a fact, in place of its row.
 *
 * @param props
 * @param props.fact     The fact. Nothing for a new one.
 * @param props.errors   Why the server refused it, by field.
 * @param props.onSave   Gets the changed fact.
 * @param props.onCancel Closes the form.
 */
export function FactForm( {
	fact,
	errors,
	onSave,
	onCancel,
}: {
	fact?: FactValues;
	errors?: Record< string, string >;
	onSave: ( values: FactValues ) => void;
	onCancel: () => void;
} ) {
	const [ values, setValues ] = useState( fact ?? NEW_FACT );
	// A new fact gets its type from its value, unless someone picks one.
	const [ hasPickedType, setHasPickedType ] = useState( !! fact );
	const isLong = ( fact?.value.length ?? 0 ) > LONG_TEXT;
	const fields = useMemo(
		() => getFields( values.type, isLong ),
		[ values.type, isLong ]
	);
	const { formProps, isDirty, validate } = useRecordForm( {
		data: values,
		fields,
		form: FORM,
		onChange: ( edits ) => {
			if ( edits.type ) {
				setHasPickedType( true );
			}
			setValues( ( old ) => ( { ...old, ...edits } ) );
		},
		errors,
	} );

	const { formRef } = formProps;
	const isNewRef = useRef( ! fact );
	useEffect( () => {
		// Most of the time, the value changes.
		formRef.current
			?.querySelectorAll< HTMLElement >( 'input, textarea' )
			[ isNewRef.current ? 0 : 1 ]?.focus();
	}, [ formRef ] );

	const save = () => {
		if ( fact && ! isDirty && ! errors ) {
			onCancel();
		} else if ( validate() ) {
			onSave(
				hasPickedType
					? values
					: { ...values, ...detectFact( values.value ) }
			);
		}
	};

	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions -- For the fields in it.
		<div
			className="admin-app__site-fact-form"
			onKeyDown={ ( event ) => {
				if ( event.key === 'Escape' && ! event.defaultPrevented ) {
					onCancel();
				}
			} }
		>
			<RecordForm
				{ ...formProps }
				label={ fact ? __( 'Edit fact' ) : __( 'New fact' ) }
				onSubmit={ save }
			/>
			<Stack
				direction="row"
				gap="sm"
				className="admin-app__site-fact-buttons"
			>
				<WCButton
					variant="primary"
					size="compact"
					// After an error, what is in the form is not saved either.
					disabled={ ! isDirty && ! errors }
					accessibleWhenDisabled
					onClick={ save }
				>
					{ __( 'Save' ) }
				</WCButton>
				<WCButton
					variant="tertiary"
					size="compact"
					onClick={ onCancel }
				>
					{ __( 'Cancel' ) }
				</WCButton>
			</Stack>
		</div>
	);
}
