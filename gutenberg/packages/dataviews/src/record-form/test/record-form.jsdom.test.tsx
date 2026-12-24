import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { useEffect, useState } from '@wordpress/element';
import RecordForm, { useRecordForm } from '../index';
import type { EditConfigRepeater, Field, Form } from '../../types';

globalThis.wpVitest.mockMatchMedia();

type Item = Record< string, any >;

function Screen( {
	initialData = {},
	fields,
	form,
	errors,
	onSave,
	onData,
}: {
	initialData?: Item;
	fields: Field< Item >[];
	form?: Form;
	errors?: Record< string, string >;
	onSave?: ( data: Item ) => void;
	onData?: ( data: Item ) => void;
} ) {
	const [ data, setData ] = useState( initialData );
	const [ defaultForm ] = useState( {
		fields: fields.map( ( { id } ) => id ),
	} );
	const record = useRecordForm( {
		data,
		fields,
		form: form ?? defaultForm,
		errors,
		onChange: ( edits ) => {
			setData( { ...data, ...edits } );
			onData?.( { ...data, ...edits } );
		},
	} );
	const save = ( isDraft = false ) => {
		if ( record.validate( { isDraft } ) ) {
			onSave?.( data );
			record.setDirty( false );
		}
	};
	return (
		<>
			<button onClick={ () => save() }>Save</button>
			<button onClick={ () => save( true ) }>Save draft</button>
			<p>{ record.isDirty ? 'Changed' : 'Saved' }</p>
			<RecordForm { ...record.formProps } onSubmit={ () => save() } />
		</>
	);
}

it( 'keeps numbers as they were entered', async () => {
	const user = userEvent.setup();
	const onData = vi.fn();
	const onSave = vi.fn();
	render(
		<Screen
			initialData={ { rooms: 4, latitude: 52.370216, year: 2026 } }
			fields={ [
				{
					id: 'rooms',
					label: 'Rooms',
					type: 'integer',
					isValid: { required: true },
				},
				{
					id: 'latitude',
					label: 'Latitude',
					type: 'number',
					format: { decimals: 'any' },
				},
				{
					id: 'year',
					label: 'Year',
					type: 'integer',
					format: { separatorThousand: '' },
					readOnly: true,
				},
				{
					id: 'longitude',
					label: 'Longitude',
					type: 'number',
					format: { separatorThousand: '', decimals: 'any' },
					getValue: () => 1234.895168,
					readOnly: true,
				},
			] }
			onData={ onData }
			onSave={ onSave }
		/>
	);

	expect( screen.getByText( '2026' ) ).toBeVisible();
	expect( screen.getByText( '1234.895168' ) ).toBeVisible();

	await user.click( screen.getByRole( 'spinbutton', { name: 'Latitude' } ) );
	await user.tab();
	expect( onData ).not.toHaveBeenCalled();

	const rooms = screen.getByRole( 'spinbutton', { name: /Rooms/ } );
	await user.clear( rooms );
	await user.tab();
	expect( rooms ).toHaveValue( null );
	expect( onData ).toHaveBeenLastCalledWith(
		expect.objectContaining( { rooms: undefined } )
	);

	await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
	expect( onSave ).not.toHaveBeenCalled();
	await waitFor( () => expect( rooms ).toHaveFocus() );
} );

it.each( [
	{ type: 'card', isOpened: false } as const,
	{ type: 'details' } as const,
] )( 'opens a closed $type with a problem', async ( layout ) => {
	const user = userEvent.setup();
	render(
		<Screen
			fields={ [
				{
					id: 'city',
					label: 'City',
					type: 'text',
					isValid: { required: true },
				},
			] }
			form={ {
				fields: [
					{
						id: 'address',
						label: 'Address',
						layout,
						children: [ 'city' ],
					},
				],
			} }
		/>
	);
	const city = screen.getByLabelText( /City/ );
	expect( city ).not.toBeVisible();

	await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
	await waitFor( () => expect( city ).toHaveFocus() );
	expect( city ).toBeVisible();
} );

const REPEATER: EditConfigRepeater = {
	control: 'repeater',
	addLabel: 'Add step',
	fields: [
		{
			id: 'name',
			label: 'Name',
			type: 'text',
			isValid: { required: true },
		},
		{ id: 'minutes', label: 'Minutes', type: 'integer' },
	],
};

const STEPS: Field< Item > = { id: 'steps', label: 'Steps', Edit: REPEATER };

describe( 'RecordForm', () => {
	it( 'does not wait for options that are still loading', async () => {
		const onSave = vi.fn();
		const author: Field< Item > = {
			id: 'author',
			label: 'Author',
			type: 'text',
			isValid: { elements: true },
			getElements: () => new Promise( () => {} ),
		};
		render(
			<Screen
				initialData={ { author: 'ada' } }
				fields={ [ author ] }
				onSave={ onSave }
			/>
		);

		await userEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect( onSave ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'shows the problems and moves the focus to the first one', async () => {
		const onSave = vi.fn();
		const user = userEvent.setup();
		render(
			<Screen
				fields={ [
					{ id: 'note', label: 'Note', type: 'text' },
					{
						id: 'name',
						label: 'Name',
						type: 'text',
						isValid: { required: true },
					},
				] }
				onSave={ onSave }
			/>
		);
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

		const name = screen.getByRole( 'textbox', { name: /Name/ } );
		await waitFor( () => expect( name ).toHaveFocus() );
		expect( name ).toHaveAccessibleDescription( /./ );
		expect( onSave ).not.toHaveBeenCalled();

		await user.type( name, 'Apple pie{Enter}' );
		expect( onSave ).toHaveBeenCalledWith( { name: 'Apple pie' } );
	} );

	it( 'saves a draft with empty required fields, but not with wrong ones', async () => {
		const onSave = vi.fn();
		const user = userEvent.setup();
		render(
			<Screen
				initialData={ { steps: [ { minutes: 5 } ] } }
				fields={ [
					STEPS,
					{
						id: 'mail',
						label: 'Mail',
						type: 'email',
					},
				] }
				onSave={ onSave }
			/>
		);
		const draft = screen.getByRole( 'button', { name: 'Save draft' } );
		await user.click( draft );
		expect( onSave ).toHaveBeenCalledTimes( 1 );

		const mail = screen.getByRole( 'textbox', { name: 'Mail' } );
		await user.type( mail, 'nobody' );
		await user.click( draft );
		expect( onSave ).toHaveBeenCalledTimes( 1 );
		await waitFor( () => expect( mail ).toHaveFocus() );
	} );

	it( 'shows the message of the server until the field changes', async () => {
		const user = userEvent.setup();
		const fields: Field< Item >[] = [
			{ id: 'slug', label: 'Slug', type: 'text' },
		];
		const form: Form = {
			fields: [
				{ id: 'card', layout: { type: 'card' }, children: [ 'slug' ] },
			],
		};
		const props = { fields, form, initialData: { slug: 'pie' } };
		const { rerender } = render( <Screen { ...props } /> );
		rerender(
			<Screen { ...props } errors={ { slug: 'Already taken.' } } />
		);

		const slug = screen.getByRole( 'textbox', { name: 'Slug' } );
		await waitFor( () => expect( slug ).toHaveFocus() );
		expect( slug ).toHaveAccessibleDescription( 'Already taken.' );
		await user.type( slug, 's' );
		expect( slug ).not.toHaveAccessibleDescription( 'Already taken.' );
	} );

	it( 'knows whether something changed', async () => {
		const user = userEvent.setup();
		render(
			<Screen
				fields={ [ { id: 'name', label: 'Name', type: 'text' } ] }
			/>
		);
		expect( screen.getByText( 'Saved' ) ).toBeVisible();
		await user.type( screen.getByRole( 'textbox' ), 'a' );
		expect( screen.getByText( 'Changed' ) ).toBeVisible();
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect( screen.getByText( 'Saved' ) ).toBeVisible();
	} );

	it( 'submits with the save shortcut', async () => {
		const onSave = vi.fn();
		const user = userEvent.setup();
		render( <Screen fields={ [] } onSave={ onSave } /> );
		await user.keyboard( '{Control>}s{/Control}' );
		expect( onSave ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'sends everything that is in it together', async () => {
		function FormWithInputs() {
			const { formProps } = useRecordForm< Item >( {
				data: {},
				fields: [],
				form: { fields: [] },
				onChange: () => {},
			} );
			return (
				<RecordForm
					{ ...formProps }
					label="Book"
					attributes={ { id: 'post', method: 'post' } }
					header={ <input name="top" defaultValue="1" /> }
					aside={ <input name="side" defaultValue="3" /> }
				>
					<input name="main" defaultValue="2" />
				</RecordForm>
			);
		}
		render( <FormWithInputs /> );
		const form: HTMLFormElement = screen.getByRole( 'form', {
			name: 'Book',
		} );
		expect( form ).toHaveAttribute( 'id', 'post' );
		// The order is also the one of the keyboard.
		expect( [ ...new window.FormData( form ).keys() ] ).toEqual( [
			'top',
			'main',
			'side',
		] );
	} );

	it( 'leaves its submit event to scripts when it has an action', async () => {
		const onSubmit = vi.fn();
		const onEvent = vi.fn( ( event: Event ) => {
			expect( event.defaultPrevented ).toBe( false );
			event.preventDefault();
		} );
		function FormWithAction() {
			const { formProps } = useRecordForm< Item >( {
				data: {},
				fields: [],
				form: { fields: [] },
				onChange: () => {},
			} );
			return (
				<RecordForm
					{ ...formProps }
					attributes={ { action: 'post.php' } }
					onSubmit={ onSubmit }
				>
					<button type="submit">Save</button>
				</RecordForm>
			);
		}
		window.addEventListener( 'submit', onEvent, { once: true } );
		const user = userEvent.setup();
		render( <FormWithAction /> );
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect( onEvent ).toHaveBeenCalledTimes( 1 );
		expect( onSubmit ).not.toHaveBeenCalled();

		await user.keyboard( '{Control>}s{/Control}' );
		expect( onSubmit ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps an `Edit` mounted while other fields change', async () => {
		const onMount = vi.fn();
		function Hosted() {
			useEffect( () => {
				onMount();
			}, [] );
			return <input aria-label="From a plugin" />;
		}
		const user = userEvent.setup();
		render(
			<Screen
				fields={ [
					{ id: 'name', label: 'Name', type: 'text' },
					{ id: 'hosted', label: 'Hosted', Edit: Hosted },
				] }
			/>
		);
		await user.type(
			screen.getByRole( 'textbox', { name: 'Name' } ),
			'abc'
		);
		expect( onMount ).toHaveBeenCalledTimes( 1 );
	} );
} );

describe( 'Read-only fields', () => {
	it( 'do not stop a save', async () => {
		const user = userEvent.setup();
		const onSave = vi.fn();
		render(
			<Screen
				fields={ [
					{ id: 'title', label: 'Title', type: 'text' },
					{
						id: 'budget',
						label: 'Budget',
						type: 'integer',
						readOnly: true,
						isValid: { required: true },
					},
				] }
				onSave={ onSave }
			/>
		);
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect( onSave ).toHaveBeenCalled();
	} );
} );

describe( 'Conditional fields', () => {
	it( 'shows a field, and the group it is in, when the rules are met', async () => {
		const user = userEvent.setup();
		render(
			<Screen
				fields={ [
					{ id: 'online', label: 'Online', type: 'boolean' },
					{
						id: 'link',
						label: 'Link',
						type: 'url',
						visibleWhen: {
							field: 'online',
							value: true,
						},
					},
				] }
				form={ {
					fields: [
						'online',
						{
							id: 'details',
							label: 'Online details',
							layout: { type: 'card' },
							children: [ 'link' ],
						},
					],
				} }
			/>
		);
		expect(
			screen.queryByText( 'Online details' )
		).not.toBeInTheDocument();
		await user.click( screen.getByRole( 'checkbox', { name: 'Online' } ) );
		expect( screen.getByText( 'Online details' ) ).toBeVisible();
		expect( screen.getByRole( 'textbox', { name: 'Link' } ) ).toBeVisible();
	} );
} );

describe( 'Group', () => {
	it( 'edits the properties of an object', async () => {
		const onData = vi.fn();
		const user = userEvent.setup();
		render(
			<Screen
				initialData={ { address: { city: 'Rome', zip: '1' } } }
				fields={ [
					{
						id: 'address',
						label: 'Address',
						Edit: {
							control: 'group',
							fields: [
								{ id: 'city', label: 'City', type: 'text' },
							],
						},
					},
				] }
				onData={ onData }
			/>
		);
		const group = screen.getByRole( 'group', { name: 'Address' } );
		await user.type( within( group ).getByRole( 'textbox' ), 's' );
		expect( onData ).toHaveBeenLastCalledWith( {
			address: { city: 'Romes', zip: '1' },
		} );
	} );
} );

describe( 'Repeater', () => {
	it( 'adds, moves and removes items', async () => {
		const onData = vi.fn();
		const user = userEvent.setup();
		render( <Screen fields={ [ STEPS ] } onData={ onData } /> );

		const add = screen.getByRole( 'button', { name: 'Add step' } );
		await user.click( add );
		expect( screen.getByRole( 'textbox', { name: /Name/ } ) ).toHaveFocus();
		await user.keyboard( 'Mix' );
		await user.click( add );
		await user.keyboard( 'Bake' );
		expect( onData ).toHaveBeenLastCalledWith( {
			steps: [ { name: 'Mix' }, { name: 'Bake' } ],
		} );

		const second = screen.getAllByRole( 'listitem' )[ 1 ];
		await user.click(
			within( second ).getByRole( 'button', { name: 'Move up' } )
		);
		expect( onData ).toHaveBeenLastCalledWith( {
			steps: [ { name: 'Bake' }, { name: 'Mix' } ],
		} );
		// The row moves with its state.
		expect( screen.getAllByRole( 'listitem' )[ 0 ] ).toBe( second );

		await user.click(
			within( second ).getByRole( 'button', { name: 'Remove' } )
		);
		expect( onData ).toHaveBeenLastCalledWith( {
			steps: [ { name: 'Mix' } ],
		} );
	} );

	it( 'opens an item to show its problem', async () => {
		const onSave = vi.fn();
		const user = userEvent.setup();
		render(
			<Screen
				initialData={ { steps: [ { name: 'Mix' }, { minutes: 3 } ] } }
				fields={ [ STEPS ] }
				onSave={ onSave }
			/>
		);
		const [ first, second ] = screen.getAllByRole( 'listitem' );
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect( onSave ).not.toHaveBeenCalled();

		expect(
			within( first ).getByRole( 'button', { name: 'Mix' } )
		).toHaveAttribute( 'aria-expanded', 'false' );
		expect(
			within( second ).getByRole( 'button', { name: /Item 2/ } )
		).toHaveAttribute( 'aria-expanded', 'true' );
		await waitFor( () =>
			expect(
				within( second ).getByRole( 'textbox', { name: /Name/ } )
			).toHaveFocus()
		);
	} );

	it( 'shows a problem in the layout of an item', async () => {
		const user = userEvent.setup();
		const form = {
			fields: [
				{
					id: 'row',
					layout: { type: 'row' as const },
					children: [ 'name', 'minutes' ],
				},
			],
		};
		render(
			<Screen
				fields={ [ { ...STEPS, Edit: { ...REPEATER, form } } ] }
				initialData={ { steps: [ { minutes: 3 } ] } }
			/>
		);
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
		await waitFor( () =>
			expect(
				screen.getByRole( 'textbox', { name: /Name/ } )
			).toHaveFocus()
		);
	} );

	it( 'limits the number of items', async () => {
		const user = userEvent.setup();
		render(
			<Screen
				fields={ [
					{ ...STEPS, isValid: { minLength: 1, maxLength: 1 } },
				] }
				initialData={ { steps: [ { name: 'Mix' } ] } }
			/>
		);
		const add = screen.getByRole( 'button', { name: 'Add step' } );
		expect( add ).toHaveAttribute( 'aria-disabled', 'true' );
		await user.click( screen.getByRole( 'button', { name: 'Remove' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect( screen.getByText( 'Add at least 1 item.' ) ).toBeVisible();
	} );

	it( 'keeps the focus when the definitions of the fields are new objects', async () => {
		const user = userEvent.setup();
		const props = { initialData: { steps: [ { name: 'Mix' } ] } };
		const { rerender } = render(
			<Screen { ...props } fields={ [ STEPS ] } />
		);
		await user.click( screen.getByRole( 'button', { name: 'Mix' } ) );
		const name = screen.getByRole( 'textbox', { name: /Name/ } );
		await user.click( name );
		rerender( <Screen { ...props } fields={ [ { ...STEPS } ] } /> );
		expect( name ).toHaveFocus();
	} );
} );
