import { useEvent } from '@wordpress/compose';
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import type { FieldValidity, Form, FormValidity } from '../types';
import type {
	RecordFormProps,
	UseRecordFormOptions,
} from '../types/record-form';
import { useFormValidity } from '../hooks';
import { isFormValid } from '../hooks/use-form-validity';
import normalizeFields from '../field-types';

type FormFields = Form[ 'fields' ];
type ValidatableElement = HTMLInputElement;

function addErrors(
	validity: FormValidity,
	formFields: FormFields,
	errors: Record< string, string >
): FormValidity {
	const result = { ...validity };
	formFields?.forEach( ( formField ) => {
		const { id, children } =
			typeof formField === 'string'
				? { id: formField, children: undefined }
				: formField;
		if ( children ) {
			const childValidity = addErrors(
				result[ id ]?.children,
				children,
				errors
			);
			if ( childValidity ) {
				result[ id ] = { ...result[ id ], children: childValidity };
			}
		} else if ( errors[ id ] ) {
			result[ id ] = {
				custom: { type: 'invalid', message: errors[ id ] },
			} satisfies FieldValidity;
		}
	} );
	return Object.keys( result ).length > 0 ? result : undefined;
}

/**
 * Holds the state of the form of one item, such as a post, a term, or a group
 * of settings: which fields have a problem, and whether something changed.
 *
 * It knows nothing about saving. The buttons can be anywhere on the screen.
 *
 * @param options
 * @param options.data     The edited item.
 * @param options.fields   The fields of the item.
 * @param options.form     Which fields to show, and how.
 * @param options.onChange Called with the changed properties of the item.
 * @param options.errors   The messages of the server, by field.
 */
export default function useRecordForm< Item >( {
	data,
	fields,
	form,
	onChange,
	errors,
}: UseRecordFormOptions< Item > ) {
	const formRef = useRef< HTMLFormElement >( null );
	const [ isDirty, setDirty ] = useState( false );
	const { validity } = useFormValidity( data, fields, form );

	// What the server said is about the value it got, so it is outdated when the
	// field changes.
	const [ refused, setRefused ] = useState< {
		errors: Record< string, string >;
		data?: Item;
	} >( { errors: {} } );
	const normalizedFields = useMemo(
		() => normalizeFields( fields ),
		[ fields ]
	);
	const setErrors = useEvent( () =>
		setRefused( { errors: errors ?? {}, data } )
	);
	useEffect( setErrors, [ errors, setErrors ] );

	const shownValidity = useMemo( () => {
		const refusedData = refused.data;
		if ( ! refusedData ) {
			return validity;
		}
		const current = Object.entries( refused.errors ).filter( ( [ id ] ) => {
			const field = normalizedFields.find(
				( definition ) => definition.id === id
			);
			return (
				!! field &&
				Object.is(
					field.getValue( { item: data } ),
					field.getValue( { item: refusedData } )
				)
			);
		} );
		return addErrors(
			validity,
			form.fields,
			Object.fromEntries( current )
		);
	}, [ validity, form, refused, normalizedFields, data ] );

	// Shows the message of each problem and moves the focus to the first one.
	const showProblems = useCallback( ( isDraft = false ) => {
		const problems = (
			[ ...( formRef.current?.elements ?? [] ) ] as ValidatableElement[]
		 ).filter(
			( element ) =>
				element.willValidate &&
				! element.validity.valid &&
				! ( isDraft && element.validity.valueMissing )
		);
		problems.forEach( ( element ) =>
			element.dispatchEvent(
				new window.Event( 'invalid', { cancelable: true } )
			)
		);
		// What holds the field may have to open first.
		window.requestAnimationFrame( () => {
			problems[ 0 ]?.focus();
			// The message is below the field, and may not be visible otherwise.
			problems[ 0 ]?.scrollIntoView?.( { block: 'center' } );
		} );
	}, [] );

	useEffect( () => {
		if ( Object.keys( refused.errors ).length > 0 ) {
			// Runs after the controls got the message.
			showProblems();
		}
	}, [ refused, showProblems ] );

	const validate = ( { isDraft = false }: { isDraft?: boolean } = {} ) => {
		// The server checks the values too, so a save does not wait for a check
		// that needs a request, such as the one for a list of options.
		const isValid = isFormValid( validity, [
			'validating',
			...( isDraft ? [ 'required' ] : [] ),
		] );
		if ( ! isValid ) {
			showProblems( isDraft );
		}
		return isValid;
	};

	return {
		/** The props of `RecordForm`. */
		formProps: {
			formRef,
			data,
			fields,
			form,
			validity: shownValidity,
			onChange: ( edits ) => {
				setDirty( true );
				onChange( edits );
			},
		} satisfies RecordFormProps< Item >,
		/** Whether something changed since the last `setDirty( false )`. */
		isDirty,
		/**
		 * Marks the form as saved, or as changed by something that does not go
		 * through a field.
		 */
		setDirty,
		/**
		 * Checks the fields. If one has a problem, all messages show and the first
		 * of these fields gets the focus. A draft can have empty required fields.
		 */
		validate,
	};
}
