import {
	DataForm,
	type Field as DataField,
	type Form,
} from '@wordpress/dataviews';
import { Fragment, useEffect, useMemo, useState } from '@wordpress/element';
import { Field } from '@wordpress/ui';
import { DomContent } from './dom';
import {
	type Choice,
	type Control,
	type FormRow,
	type FormSection,
	type ParsedForm,
} from './parse-form';
import { Description, Section } from './section';
import styles from './style.module.css';

type Values = Record< string, any >;

function getRows( { sections }: ParsedForm ): FormRow[] {
	return sections.flatMap( ( { rows } ) => rows.flat() );
}

function getValue( control: Control, isInverted = false ) {
	if ( control.type === 'checkbox' ) {
		return control.input.checked !== isInverted;
	}
	if ( control.type === 'radio' ) {
		return control.inputs.find( ( { checked } ) => checked )?.value ?? '';
	}
	if ( control.type === 'text' && control.format === 'integer' ) {
		return control.input.value === ''
			? undefined
			: Number( control.input.value );
	}
	return control.input.value;
}

/**
 * Changes a control on the page, like a user would. Scripts can listen to it, and
 * the form sends its value.
 *
 * @param control    The control.
 * @param value      The new value.
 * @param isInverted Whether the checkbox of the form turns something off.
 */
function setValue( control: Control, value: any, isInverted = false ) {
	let input: HTMLElement | undefined;
	if ( control.type === 'checkbox' ) {
		input = control.input;
		control.input.checked = !! value !== isInverted;
	} else if ( control.type === 'radio' ) {
		const radio = control.inputs.find(
			( option ) => option.value === value
		);
		if ( radio ) {
			radio.checked = true;
		}
		input = radio;
	} else {
		input = control.input;
		control.input.value = String( value ?? '' );
	}
	for ( const type of [ 'input', 'change', 'blur' ] ) {
		input?.dispatchEvent( new Event( type, { bubbles: true } ) );
	}
}

/**
 * Finds the rows that scripts or styles hide in the original form.
 *
 * @param rows The rows.
 * @return For each row, whether it is hidden.
 */
function useHiddenRows( rows: FormRow[] ): boolean[] {
	const [ hidden, setHidden ] = useState< boolean[] >( [] );
	useEffect( () => {
		const update = () =>
			setHidden( ( old ) => {
				const now = rows.map(
					( { source } ) =>
						!! source &&
						( ! source.isConnected ||
							window.getComputedStyle( source ).display ===
								'none' )
				);
				return now.join() === old.join() ? old : now;
			} );
		update();
		const observer = new MutationObserver( update );
		for ( const { source } of rows ) {
			if ( source?.parentElement ) {
				observer.observe( source, { attributes: true } );
				observer.observe( source.parentElement, { childList: true } );
			}
		}
		return () => observer.disconnect();
	}, [ rows ] );
	return hidden;
}

/**
 * Shows a row as the server rendered it. Scripts can hide the table row that it
 * comes from.
 *
 * @param props
 * @param props.row The row.
 */
function MarkupRow( { row }: { row: FormRow } ) {
	const [ isHidden ] = useHiddenRows( useMemo( () => [ row ], [ row ] ) );
	return (
		<div hidden={ isHidden }>
			{ row.label && (
				<Field.VisualLabel
					render={
						row.labelFor ? (
							<label htmlFor={ row.labelFor }>
								{ row.label }
							</label>
						) : undefined
					}
				>
					{ row.label }
				</Field.VisualLabel>
			) }
			<DomContent
				element={ row.markup as HTMLElement }
				className={ styles.markup }
			/>
		</div>
	);
}

function getOptions( { control, layout }: FormRow ) {
	let options: Choice[] = [];
	if ( control?.type === 'radio' ) {
		options = control.options;
	} else if ( control?.type === 'select' ) {
		// Scripts can change them.
		options = Array.from( control.input.options, ( { value, text } ) => ( {
			value,
			label: text,
		} ) );
	}
	return options.map( ( { value, label } ) => ( {
		value,
		label: layout?.options?.[ value ] ?? label,
	} ) );
}

function getField( row: FormRow, isHidden = false ): DataField< Values > {
	const { id, label, description, control, layout } = row;
	if ( ! control ) {
		return {
			id,
			label,
			Edit: () => <MarkupRow row={ row } />,
		};
	}

	const condition = layout?.visible_when;
	const field: DataField< Values > = {
		id,
		label: label || ( control.type === 'checkbox' ? control.label : id ),
		description: description ? (
			// The markup that WordPress and plugins print in the classic form.
			<span dangerouslySetInnerHTML={ { __html: description } } />
		) : undefined,
		isValid: { required: row.isRequired },
		isVisible: ( item ) =>
			! isHidden &&
			( ! condition || item[ condition.field ] === condition.value ),
		// The names of some controls have dots and brackets.
		getValue: ( { item } ) => item[ id ],
		setValue: ( { value } ) => ( { [ id ]: value } ),
	};
	switch ( control.type ) {
		case 'text':
			return {
				...field,
				type: control.format,
				placeholder: control.input.placeholder || undefined,
				isDisabled: control.input.disabled || control.input.readOnly,
			};
		case 'textarea':
			return {
				...field,
				type: 'text',
				Edit: { control: 'textarea', rows: 5 },
				isDisabled: control.input.disabled,
			};
		case 'checkbox':
			return {
				...field,
				type: 'boolean',
				label: layout?.label || control.label || label,
				Edit: layout?.control ?? 'checkbox',
				isDisabled: control.input.disabled,
			};
		default:
			return {
				...field,
				type: 'text',
				Edit: layout?.control ?? control.type,
				elements: getOptions( row ),
				isDisabled: control.type === 'select' && control.input.disabled,
			};
	}
}

function getValues( parsed: ParsedForm ): Values {
	return Object.fromEntries(
		getRows( parsed ).flatMap( ( { id, control, layout } ) =>
			control ? [ [ id, getValue( control, layout?.inverted ) ] ] : []
		)
	);
}

/** One column, unless fields are next to each other. */
function getSectionForm( section: FormSection ): Form {
	return {
		layout: { type: 'regular', labelPosition: 'top' },
		fields: section.rows.map( ( row, index ) =>
			Array.isArray( row )
				? {
						id: `${ section.id }-${ index }`,
						layout: { type: 'row', alignment: 'start' },
						children: row.map( ( { id } ) => id ),
					}
				: row.id
		),
	};
}

/**
 * Shows a form that the server rendered with the components of the app.
 *
 * The original form stays on the page, and has the values. So it sends what it
 * always did, with everything that plugins add to it.
 *
 * @param props
 * @param props.parsed   The form.
 * @param props.onChange Called when the user changes something.
 */
export function ServerForm( {
	parsed,
	onChange,
}: {
	parsed: ParsedForm;
	onChange?: () => void;
} ) {
	const [ state, setState ] = useState( () => ( {
		parsed,
		values: getValues( parsed ),
	} ) );
	if ( state.parsed !== parsed ) {
		// The server answered with a new form, which has what it saved.
		setState( { parsed, values: getValues( parsed ) } );
	}
	const { values } = state;
	const rows = useMemo( () => getRows( parsed ), [ parsed ] );
	const hidden = useHiddenRows( rows );
	const forms = useMemo(
		() => parsed.sections.map( getSectionForm ),
		[ parsed ]
	);

	// The controls that only plugins know.
	useEffect( () => {
		const elements = rows.flatMap( ( { markup } ) => markup ?? [] );
		const listen = () => onChange?.();
		for ( const element of elements ) {
			element.addEventListener( 'input', listen );
			element.addEventListener( 'change', listen );
		}
		return () => {
			for ( const element of elements ) {
				element.removeEventListener( 'input', listen );
				element.removeEventListener( 'change', listen );
			}
		};
	}, [ rows, onChange ] );

	const onEdit = ( edits: Values ) => {
		for ( const { id, control, layout } of rows ) {
			if ( control && id in edits ) {
				setValue( control, edits[ id ], layout?.inverted );
			}
		}
		setState( ( old ) => ( {
			...old,
			values: { ...old.values, ...edits },
		} ) );
		onChange?.();
	};

	return parsed.sections.map( ( section, index ) => {
		const fields = (
			<DataForm
				data={ values }
				fields={ section.rows
					.flat()
					.map( ( row ) =>
						getField( row, hidden[ rows.indexOf( row ) ] )
					) }
				form={ forms[ index ] }
				onChange={ onEdit }
			/>
		);
		if ( ! section.title && parsed.sections.length === 1 ) {
			return <Fragment key={ section.id }>{ fields }</Fragment>;
		}
		return (
			<Section
				key={ section.id }
				title={ section.title }
				description={
					section.intro ? (
						<DomContent element={ section.intro } />
					) : (
						( section.description || section.link ) && (
							<Description
								text={ section.description }
								link={ section.link }
							/>
						)
					)
				}
			>
				{ fields }
			</Section>
		);
	} );
}

/**
 * Tells the scripts of WordPress and plugins that the user submits a form. They can
 * check it, change it, or stop it.
 *
 * @param form   The form.
 * @param button The button.
 * @return Whether to send the form.
 */
export function canSubmit( form: HTMLFormElement, button?: HTMLElement ) {
	let isAllowed = true;
	// Chrome also sends the form for an event like this one, so it never gets that
	// far. The listener is the last one to run.
	const stop = ( event: Event ) => {
		isAllowed = ! event.defaultPrevented;
		event.preventDefault();
	};
	window.addEventListener( 'submit', stop );
	form.dispatchEvent(
		new SubmitEvent( 'submit', {
			bubbles: true,
			cancelable: true,
			submitter: button?.isConnected ? button : undefined,
		} )
	);
	window.removeEventListener( 'submit', stop );
	return isAllowed;
}

/**
 * Returns the request that a form sends, like one of its buttons does.
 *
 * @param form   The form.
 * @param button The button.
 * @return The URL and the request.
 */
export function getRequest(
	form: HTMLFormElement,
	button?: HTMLElement
): [ string, RequestInit | undefined ] {
	const data = new FormData( form );
	if (
		( button instanceof HTMLInputElement ||
			button instanceof HTMLButtonElement ) &&
		button.name
	) {
		data.append( button.name, button.value );
	}
	const url = new URL(
		form.getAttribute( 'action' ) || window.location.href,
		window.location.href
	);
	if ( form.method === 'post' ) {
		return [ url.href, { method: 'POST', body: data } ];
	}
	url.search = new URLSearchParams( data as any ).toString();
	return [ url.href, undefined ];
}
