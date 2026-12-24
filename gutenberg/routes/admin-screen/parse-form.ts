import { __, sprintf } from '@wordpress/i18n';
import { getText, takeChildren } from './dom';
import type { FieldLayout, FormLayout, LayoutLink } from './types';

export interface Choice {
	value: string;
	label: string;
	description?: string;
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

/**
 * Finds an element that a control refers to. The control can be off the page
 * already, and then the browser does not find it.
 *
 * @param input     The control.
 * @param attribute The attribute that has the ID.
 * @param id        The ID.
 * @return The element.
 */
function getRelated( input: Element, attribute: string, id: string | null ) {
	return id
		? ( input.getRootNode() as ParentNode ).querySelector(
				`[${ attribute }="${ CSS.escape( id ) }"]`
			)
		: null;
}

function getOptionLabel( input: HTMLInputElement ) {
	return getText(
		input.labels?.[ 0 ] ??
			input.closest( 'label' ) ??
			getRelated( input, 'for', input.id )
	);
}

function getOption( input: HTMLInputElement ): Choice {
	// Such as an example of the option.
	const description = getRelated(
		input,
		'id',
		input.getAttribute( 'aria-describedby' )
	);
	return {
		value: input.value,
		label: getOptionLabel( input ),
		description: ( description && getText( description ) ) || undefined,
	};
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
	if (
		! first ||
		first.matches( '.wp-color-picker, .wp-suggest-user, [data-setting]' )
	) {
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
		const options = inputs.map( getOption );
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

const hasContent = ( element: Element ) =>
	!! element.textContent?.trim() ||
	element.querySelector( CONTROLS + ', img, iframe' ) !== null;

let count = 0;

/**
 * Returns the ID of a form. When a control has the name "id", the property of the form
 * is that control.
 *
 * @param form The form.
 * @return The ID.
 */
export const getFormId = ( form: HTMLFormElement ) =>
	form.getAttribute( 'id' ) ?? '';

/**
 * Wraps an element like a row and its table do, for the styles that depend on them.
 *
 * @param element The element.
 * @param parents What was around it.
 * @return The outer element.
 */
function wrap( element: HTMLElement, parents: ( Element | null )[] ) {
	return parents.reduce< HTMLElement >( ( child, parent ) => {
		if ( ! parent?.className ) {
			return child;
		}
		const wrapper = document.createElement( 'div' );
		wrapper.className = parent.className;
		// The app knows which rows are hidden.
		wrapper.classList.remove( 'hidden', 'hide-if-js' );
		wrapper.append( child );
		return wrapper;
	}, element );
}

/**
 * Moves what is in a row, to show it in the app. Its controls still belong to the
 * form. Scripts can add something next to an element, so it moves as a whole, unless
 * it is a cell of a table.
 *
 * Until the app shows it, it is at the end of the form, which has to send the hidden
 * controls as well.
 *
 * @param element The element with the controls.
 * @return The new element.
 */
function takeMarkup( element: HTMLElement ) {
	const form = element.parentElement?.closest( 'form' );
	const parents = [
		element.closest( 'tr' ),
		element.closest( '.form-table' ),
	];
	let holder: HTMLElement;
	if ( element instanceof HTMLTableCellElement ) {
		holder = takeChildren( element, element.className );
	} else {
		holder = document.createElement( 'div' );
		holder.append( element );
	}
	const markup = wrap( holder, parents );
	if ( form ) {
		markup
			.querySelectorAll( 'input, select, textarea, button' )
			.forEach( ( input ) =>
				input.setAttribute( 'form', getFormId( form ) )
			);
		form.append( markup );
	}
	return markup;
}

function getInput( control: Control ) {
	return 'inputs' in control ? control.inputs[ 0 ] : control.input;
}

/**
 * Returns the label of a row. `DataForm` marks the required fields that it draws.
 *
 * @param element    The label in the markup.
 * @param isOriginal Whether the control of the row stays as the server rendered it.
 */
function getLabel( element: Element | null | undefined, isOriginal: boolean ) {
	const text = getText( element );
	const label = text.replace( /\s*(\(required\)|\*)$/, '' );
	return isOriginal && label !== text
		? sprintf(
				/* translators: %s: The label of a field. */
				__( '%s (Required)' ),
				label
			)
		: label;
}

function createRow(
	element: HTMLElement,
	label: Element | null | undefined,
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
		label: getLabel( label, ! control ),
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
			!! input?.required ||
			// A choice can be empty, such as the default language.
			( input?.type !== 'select-one' &&
				!! element.closest( '.form-required' ) ),
	};
}

/** Reading a form moves parts of it, so it happens once. */
const parsedForms = new WeakMap< HTMLFormElement, ParsedForm >();

/** What WordPress never shows to users with JavaScript, except for rows. */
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
	const isMatch = ( input: HTMLInputElement ) =>
		input.name === name && ! input.closest( '.wp-editor-wrap' );
	const getInputs = ( { markup }: FormRow ) =>
		Array.from(
			markup?.querySelectorAll< HTMLInputElement >( CONTROLS ) ?? []
		).filter( isMatch );
	const row = rows.find( ( other ) => getInputs( other ).length );
	if ( ! row ) {
		return undefined;
	}
	const inputs = getInputs( row );
	const control =
		inputs[ 0 ].type === 'radio'
			? ( {
					type: 'radio',
					inputs,
					options: inputs.map( getOption ),
				} as Control )
			: getControl( inputs[ 0 ] );
	return (
		control && {
			id: name,
			names: [ name ],
			label:
				( control.type !== 'radio' && getOptionLabel( inputs[ 0 ] ) ) ||
				row.label,
			control,
			source: row.source,
			isRequired: inputs[ 0 ].required,
		}
	);
}

/**
 * Returns a row for elements that a layout wants, but that are not a row.
 *
 * @param rows     The rows of the form.
 * @param form     The form.
 * @param selector What the layout calls the elements, such as `.my-buttons`.
 * @return The row, or undefined when there is no such element.
 */
function claimElement(
	rows: FormRow[],
	form: HTMLFormElement,
	selector: string
): FormRow | undefined {
	const parents = [
		...rows.flatMap( ( { markup } ) => markup ?? [] ),
		// Such as a second form.
		form.closest( '#wpbody-content' ) ?? form,
	];
	const element = parents
		.map( ( parent ) => parent.querySelector< HTMLElement >( selector ) )
		.find( Boolean );
	return element
		? { ...createRow( element, null, element ), source: undefined }
		: undefined;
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
	/** The row that shows each control. */
	const claimed = new Map< Element, FormRow >();
	const findRow = ( name: string ) =>
		Array.from( rows ).find( ( { names } ) => names.includes( name ) ) ??
		claimControl( allRows, name ) ??
		// Such as a text field that a plugin replaced with an editor.
		Array.from( rows ).find( ( { markup } ) =>
			markup?.querySelector( `[name="${ CSS.escape( name ) }"]` )
		);
	const take = ( name: string ): FormRow[] => {
		const row = name.startsWith( '.' )
			? claimElement( allRows, form, name )
			: findRow( name );
		if ( ! row ) {
			return [];
		}
		rows.delete( row );
		if ( row.control ) {
			const { control } = row;
			( 'inputs' in control
				? control.inputs
				: [ control.input ]
			).forEach( ( input ) => claimed.set( input, row ) );
		} else {
			row.markup
				?.querySelectorAll( CONTROLS )
				.forEach( ( input ) => claimed.set( input, row ) );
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
		if ( row.markup && ! hasContent( row.markup ) ) {
			return false;
		}
		const inputs = Array.from(
			row.markup?.querySelectorAll< HTMLElement >( CONTROLS ) ?? []
		);
		const isElsewhere = ( input: HTMLElement ) =>
			( claimed.get( input ) ?? row ) !== row;
		const others = inputs.filter( ( input ) => ! isElsewhere( input ) );
		inputs.filter( isElsewhere ).forEach( ( input ) => {
			( input.closest( 'label' ) ?? input ).hidden = true;
		} );
		return rows.has( row ) && ( ! inputs.length || others.length > 0 );
	};
	const rest = sections
		.map( ( section ) => ( {
			...section,
			rows: section.rows.flat().filter( isLeft ),
		} ) )
		.filter(
			( { title, rows: left, intro }, index ) =>
				// Such as a section that only says why it has no settings.
				left.length ||
				( title && intro && ! sections[ index ].rows.length )
		);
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
	].filter(
		( { rows: shown, intro }: FormSection ) => shown.length || intro
	);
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
	if ( ! getFormId( form ) ) {
		form.id = `admin-screen-form-${ ++count }`;
	}
	const sections: FormSection[] = [
		{ id: 'section-0', title: '', rows: [] },
	];
	const buttons: HTMLElement[] = [];
	const getSection = () => sections[ sections.length - 1 ];

	const visit = ( element: HTMLElement ) => {
		if ( element.matches( 'select, textarea' ) ) {
			// It is not in a table, so there is nothing around it.
			const holder = document.createElement( 'div' );
			element.replaceWith( holder );
			holder.append( element );
			getSection().rows.push( createRow( holder, null, holder ) );
			return;
		}
		if (
			element.matches(
				// The app marks required fields itself.
				`input[type="hidden"], script, style, template, h1, hr, .clear, :has(> .required-field-message:only-child), ${ HIDDEN }`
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
				const cell = cells.pop();
				let label: HTMLElement | undefined = cells[ 0 ];
				if ( label?.querySelector( CONTROLS ) ) {
					// Such as an option next to an example.
					cell?.prepend( ...label.childNodes, ' ' );
					label = undefined;
				}
				if ( cell ) {
					getSection().rows.push( createRow( cell, label, row ) );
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
		} else if ( hasContent( element ) ) {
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
