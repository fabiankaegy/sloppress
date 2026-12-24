import { __ } from '@wordpress/i18n';
import { getText, takeChildren } from './dom';
import type { FieldLayout, FormLayout, LayoutLink } from './types';

export interface Choice {
	value: string;
	label: string;
}

/** A control that the app can draw itself. */
export type Control =
	| {
			type: 'text';
			format: 'text' | 'email' | 'url' | 'telephone' | 'integer';
			input: HTMLInputElement;
	  }
	| { type: 'textarea'; input: HTMLTextAreaElement }
	| { type: 'checkbox'; input: HTMLInputElement; label: string }
	| { type: 'select'; input: HTMLSelectElement }
	| { type: 'radio'; inputs: HTMLInputElement[]; options: Choice[] };

export interface FormRow {
	id: string;
	/** What a layout can call the row: its control, or a class of the table row. */
	names: string[];
	label: string;
	/** The text below the control, which can have links. */
	description?: string;
	/** Undefined for a row that shows as the server rendered it. */
	control?: Control;
	/** What the server rendered, for a row without a control. */
	markup?: HTMLElement;
	/** The ID of the control in the markup that the label is for. */
	labelFor?: string;
	/** The table row on the page, which scripts can hide. */
	source?: HTMLElement;
	isRequired: boolean;
	/** What the layout changes. */
	layout?: FieldLayout;
}

export interface FormSection {
	id: string;
	title: string;
	/** The text below the title. */
	intro?: HTMLElement;
	/** The same, from the layout. */
	description?: string;
	link?: LayoutLink;
	/** An array has rows that are side by side. */
	rows: ( FormRow | FormRow[] )[];
}

export interface ParsedForm {
	form: HTMLFormElement;
	sections: FormSection[];
	/** The buttons that send the form. */
	buttons: HTMLElement[];
}

const TEXT_TYPES = {
	text: 'text',
	email: 'email',
	url: 'url',
	tel: 'telephone',
	number: 'integer',
} as const;

const CONTROLS =
	'input:not([type="hidden"]), select, textarea, button, a.button';
const DESCRIPTION = 'p, .description';

function getOptionLabel( input: HTMLInputElement ) {
	return getText( input.labels?.[ 0 ] );
}

/**
 * Reads the control of a row, when it is one that the app can draw.
 *
 * @param cell The element with the control and its description.
 * @return The control, or undefined for anything else.
 */
export function parseControl( cell: HTMLElement ): Control | undefined {
	const controls = Array.from(
		cell.querySelectorAll< HTMLElement >( CONTROLS )
	);
	const [ first ] = controls;
	if ( ! first || first.matches( '.wp-color-picker, [data-setting]' ) ) {
		return undefined;
	}

	// Anything next to the control and its texts needs the original markup.
	const rest = cell.cloneNode( true ) as HTMLElement;
	const hasMore = Array.from( cell.querySelectorAll( DESCRIPTION ) ).some(
		( text ) => text.querySelector( CONTROLS ) && controls.length > 1
	);
	rest.querySelectorAll(
		`${ CONTROLS }, input, label, legend, script, style, br, ${
			hasMore ? '.description' : DESCRIPTION
		}`
	).forEach( ( element ) => element.remove() );
	if (
		rest.textContent?.trim() ||
		rest.querySelector(
			'img, svg, iframe, canvas, table, div[id], [style*="color"]'
		)
	) {
		return undefined;
	}

	const inputs = controls.filter(
		( control ): control is HTMLInputElement =>
			control instanceof HTMLInputElement
	);
	if (
		controls.length > 1 &&
		inputs.length === controls.length &&
		inputs.every(
			( { type, name } ) => type === 'radio' && name === inputs[ 0 ].name
		)
	) {
		const options = inputs.map( ( input ) => ( {
			value: input.value,
			label: getOptionLabel( input ),
		} ) );
		return options.every( ( { label } ) => label )
			? { type: 'radio', inputs, options }
			: undefined;
	}
	if ( controls.length > 1 || ! ( first as HTMLInputElement ).name ) {
		return undefined;
	}
	return getControl( first );
}

function getControl( first: Element ): Control | undefined {
	if ( first instanceof HTMLTextAreaElement ) {
		return { type: 'textarea', input: first };
	}
	if ( first instanceof HTMLSelectElement ) {
		return first.multiple ? undefined : { type: 'select', input: first };
	}
	if ( first instanceof HTMLInputElement ) {
		if ( first.type === 'checkbox' ) {
			return {
				type: 'checkbox',
				input: first,
				label: getOptionLabel( first ),
			};
		}
		const format = TEXT_TYPES[ first.type as keyof typeof TEXT_TYPES ];
		return format && { type: 'text', format, input: first };
	}
	return undefined;
}

let count = 0;

/**
 * Moves what is in a row, to show it in the app. Its controls still belong to the
 * form. Scripts can add something next to an element, so it moves as a whole, unless
 * it is a cell of a table.
 *
 * @param element The element with the controls.
 * @return The new element.
 */
function takeMarkup( element: HTMLElement ) {
	const form = element.closest( 'form' );
	element
		.querySelectorAll( 'input, select, textarea, button' )
		.forEach( ( input ) => form && input.setAttribute( 'form', form.id ) );
	if ( element instanceof HTMLTableCellElement ) {
		return takeChildren( element, element.className );
	}
	const holder = document.createElement( 'div' );
	holder.append( element );
	return holder;
}

function getInput( control: Control ) {
	return 'inputs' in control ? control.inputs[ 0 ] : control.input;
}

function createRow(
	element: HTMLElement,
	label: Element | null,
	source: HTMLElement
): FormRow {
	const control = parseControl( element );
	const input = control && getInput( control );
	const target = ( label?.querySelector( 'label' ) ?? label )?.getAttribute(
		'for'
	);
	const texts = Array.from( element.querySelectorAll( DESCRIPTION ) ).filter(
		( text ) =>
			! text.querySelector( CONTROLS ) &&
			! text.parentElement?.closest( DESCRIPTION )
	);
	return {
		id: input?.name || `row-${ ++count }`,
		names: [ input?.name ?? '', source.id, ...source.classList ],
		source,
		label: getText( label ).replace( /\s*\(required\)$/, '' ),
		description:
			control && texts.length
				? texts.map( ( text ) => text.innerHTML.trim() ).join( '<br>' )
				: undefined,
		control,
		labelFor:
			target && element.querySelector( `#${ CSS.escape( target ) }` )
				? target
				: undefined,
		markup: control ? undefined : takeMarkup( element ),
		// A plugin or a script can need a field that the form does not, and only
		// says so to screen readers.
		isRequired:
			!! input?.required || !! element.closest( '.form-required' ),
	};
}

/** Reading a form moves parts of it, so it happens once. */
const parsedForms = new WeakMap< HTMLFormElement, ParsedForm >();

/** The rows that WordPress hides from users with JavaScript. */
const HIDDEN = '.hidden, [hidden], .hide-if-js';
const PARTS =
	'h2, h3, table.form-table, .form-field, .submit, .edit-tag-actions';

/**
 * Returns a row for a control that is in the markup of another one.
 *
 * @param rows The other rows.
 * @param name The name of the control.
 * @return The row, or undefined when no row has the control.
 */
function claimControl( rows: FormRow[], name: string ): FormRow | undefined {
	const inputs = rows.flatMap( ( { markup } ) =>
		Array.from(
			markup?.querySelectorAll< HTMLInputElement >( CONTROLS ) ?? []
		).filter(
			( input ) =>
				input.name === name && ! input.closest( '.wp-editor-wrap' )
		)
	);
	if ( ! inputs.length ) {
		return undefined;
	}
	const control =
		inputs[ 0 ].type === 'radio'
			? ( {
					type: 'radio',
					inputs,
					options: inputs.map( ( input ) => ( {
						value: input.value,
						label: getOptionLabel( input ),
					} ) ),
				} as Control )
			: getControl( inputs[ 0 ] );
	return (
		control && {
			id: name,
			names: [ name ],
			label: getOptionLabel( inputs[ 0 ] ),
			control,
			isRequired: inputs[ 0 ].required,
		}
	);
}

/**
 * Puts the rows of a form into the sections of a layout. Rows that the layout does
 * not mention come after them, because a plugin added them.
 *
 * @param form     The form.
 * @param sections The sections of the markup.
 * @param layout   The layout.
 * @return The sections to show.
 */
function applyLayout(
	form: HTMLFormElement,
	sections: FormSection[],
	layout: FormLayout
): FormSection[] {
	const allRows = sections.flatMap( ( section ) => section.rows.flat() );
	const rows = new Set( allRows );
	const claimed = new Set< Element >();
	const take = ( name: string ): FormRow[] => {
		const row =
			Array.from( rows ).find( ( { names } ) =>
				names.includes( name )
			) ??
			claimControl( allRows, name ) ??
			// Such as a text field that a plugin replaced with an editor.
			Array.from( rows ).find( ( { markup } ) =>
				markup?.querySelector( `[name="${ CSS.escape( name ) }"]` )
			);
		if ( ! row ) {
			return [];
		}
		rows.delete( row );
		if ( row.control ) {
			const { control } = row;
			( 'inputs' in control
				? control.inputs
				: [ control.input ]
			).forEach( ( input ) => claimed.add( input ) );
		}
		const changes = layout.fields?.[ name ];
		return [
			{
				...row,
				label: changes?.label ?? row.label,
				description: changes?.description ?? row.description,
				layout: changes,
			},
		];
	};

	const newSections = layout.sections.map( ( section ) => ( {
		...section,
		rows: section.fields.flatMap( ( field ) => {
			if ( typeof field === 'string' ) {
				return take( field );
			}
			const group = field.flatMap( take );
			return group.length > 1 ? [ group ] : group;
		} ),
	} ) );

	// The markup of a row can have controls that the layout shows elsewhere.
	const isLeft = ( row: FormRow ) => {
		const inputs = Array.from(
			row.markup?.querySelectorAll< HTMLElement >( CONTROLS ) ?? []
		);
		const others = inputs.filter( ( input ) => ! claimed.has( input ) );
		if ( others.length < inputs.length ) {
			inputs.forEach( ( input ) => {
				if ( claimed.has( input ) ) {
					( input.closest( 'label' ) ?? input ).hidden = true;
				}
			} );
		}
		if ( rows.has( row ) && inputs.length && ! others.length ) {
			// The controls show elsewhere, but the form has to send them.
			form.append( row.markup as HTMLElement );
			return false;
		}
		return rows.has( row );
	};
	const rest = sections.map( ( section ) => ( {
		...section,
		rows: section.rows.flat().filter( isLeft ),
	} ) );
	return [
		...newSections,
		...rest.map( ( section ) =>
			section.title
				? section
				: {
						...section,
						title: __( 'More settings' ),
						description: __(
							'Added to this screen by your plugins.'
						),
					}
		),
	].filter( ( section ) => section.rows.length );
}

/**
 * Reads a form of the admin: its sections, and the rows in each.
 *
 * Every row that a plugin adds is in the result. A row that has more than a simple
 * control keeps its markup.
 *
 * @param form   The form.
 * @param layout What the app shows differently.
 * @return The form.
 */
export function parseForm(
	form: HTMLFormElement,
	layout?: FormLayout
): ParsedForm {
	const known = parsedForms.get( form );
	if ( known ) {
		return known;
	}
	form.id ||= `admin-screen-form-${ ++count }`;
	const sections: FormSection[] = [
		{ id: 'section-0', title: '', rows: [] },
	];
	const buttons: HTMLElement[] = [];
	const getSection = () => sections[ sections.length - 1 ];

	const visit = ( element: HTMLElement ) => {
		if (
			element.matches(
				`input[type="hidden"], script, style, template, h1, hr, .clear, ${ HIDDEN }`
			)
		) {
			return;
		}
		if ( element.matches( 'h2, h3' ) ) {
			sections.push( {
				id: element.id || `section-${ sections.length }`,
				title: getText( element ),
				rows: [],
			} );
		} else if ( element.matches( 'table.form-table' ) ) {
			for ( const row of ( element as HTMLTableElement ).rows ) {
				const cells = Array.from( row.cells );
				const cell = cells[ cells.length - 1 ];
				if ( cell && ! row.matches( HIDDEN ) ) {
					getSection().rows.push(
						createRow(
							cell,
							cells.length > 1 ? cells[ 0 ] : null,
							row
						)
					);
				}
			}
		} else if ( element.matches( '.form-field' ) ) {
			getSection().rows.push(
				createRow( element, element.querySelector( 'label' ), element )
			);
		} else if ( element.matches( '.submit, .edit-tag-actions' ) ) {
			buttons.push(
				...element.querySelectorAll< HTMLElement >(
					'input[type="submit"], button[type="submit"], a.button'
				)
			);
		} else if ( element.querySelector( '.form-wrap' ) ) {
			// It has its own button and its own script, such as the part for
			// application passwords.
			const heading = element.querySelector( 'h2, h3' );
			const text = heading?.nextElementSibling;
			const intro = document.createElement( 'div' );
			if ( text?.matches( 'p' ) ) {
				intro.append( text );
			}
			heading?.remove();
			sections.push( {
				id: element.id || `section-${ sections.length }`,
				title: getText( heading ),
				intro,
				rows: [ createRow( element, null, element ) ],
			} );
		} else if ( element.querySelector( PARTS ) ) {
			Array.from( element.children ).forEach( ( child ) =>
				visit( child as HTMLElement )
			);
		} else if ( element.matches( 'input[type="submit"]' ) ) {
			buttons.push( element );
		} else if (
			element.textContent?.trim() ||
			element.querySelector( CONTROLS + ', img, iframe' )
		) {
			const section = getSection();
			if ( section.rows.length || element.querySelector( CONTROLS ) ) {
				section.rows.push( createRow( element, null, element ) );
			} else {
				section.intro ??= document.createElement( 'div' );
				section.intro.append( element );
			}
		}
	};
	Array.from( form.children ).forEach( ( child ) =>
		visit( child as HTMLElement )
	);
	const parsed = {
		form,
		sections: layout?.sections
			? applyLayout( form, sections, layout )
			: sections.filter( ( { rows, intro } ) => rows.length || intro ),
		buttons,
	};
	parsedForms.set( form, parsed );
	return parsed;
}
