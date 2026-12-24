import { describe, expect, it } from 'vitest';
import { canSubmit, getRequest } from '../form';
import { parseForm, type FormRow } from '../parse-form';
import type { FormLayout } from '../types';

function getForm( html: string ) {
	document.body.innerHTML = `<form method="post" action="http://localhost/wp-admin/profile.php">${ html }</form>`;
	return document.body.querySelector( 'form' ) as HTMLFormElement;
}

const row = ( label: string, control: string, attributes = '' ) =>
	`<tr ${ attributes }><th>${ label }</th><td>${ control }</td></tr>`;

const PROFILE = `
<input type="hidden" name="_wpnonce" value="abc">
<h2>Name</h2>
<table class="form-table">
	${ row( '<label for="user_login">Username</label>', '<input type="text" name="user_login" id="user_login" value="ada" disabled> <span class="description">It cannot be changed.</span>' ) }
	${ row( '<label for="email">Email <span class="description">(required)</span></label>', '<input type="email" name="email" id="email" value="a@example.org">', 'class="form-required"' ) }
	${ row( 'Role', '<select name="role"><option value="editor">Editor</option><option value="author" selected>Author</option></select>' ) }
	${ row( 'Toolbar', '<label for="bar"><input type="checkbox" name="admin_bar_front" id="bar" value="1" checked> Show the toolbar</label>', 'class="show-admin-bar"' ) }
	${ row( 'Digest', '<label><input type="radio" name="digest" value="daily" checked> Daily</label><label><input type="radio" name="digest" value="weekly"> Weekly</label>' ) }
	${ row( 'Hidden', '<input type="text" name="secret">', 'class="hide-if-js"' ) }
</table>
<h2>Plugin</h2>
<p>From a plugin.</p>
<table class="form-table">
	${ row( '<label for="city">Location</label>', '<input type="text" name="city" id="city"> <button type="button" class="find">Find</button>', 'class="my-location"' ) }
</table>
<p class="submit"><input type="submit" name="save" value="Update Profile"></p>`;

const getRows = ( rows: ( FormRow | FormRow[] )[] ) => rows.flat() as FormRow[];

describe( 'the form of a screen', () => {
	it( 'has its sections, and a field for each simple control', () => {
		const { sections, buttons } = parseForm( getForm( PROFILE ) );

		expect( sections.map( ( { title } ) => title ) ).toEqual( [
			'Name',
			'Plugin',
		] );
		expect(
			getRows( sections[ 0 ].rows ).map(
				( { id, label, control, isRequired } ) => [
					id,
					label,
					control?.type,
					isRequired,
				]
			)
		).toEqual( [
			[ 'user_login', 'Username', 'text', false ],
			[ 'email', 'Email', 'text', true ],
			[ 'role', 'Role', 'select', false ],
			[ 'admin_bar_front', 'Toolbar', 'checkbox', false ],
			[ 'digest', 'Digest', 'radio', false ],
		] );
		expect( getRows( sections[ 0 ].rows )[ 0 ].description ).toBe(
			'It cannot be changed.'
		);
		expect( sections[ 1 ].intro ).toHaveTextContent( 'From a plugin.' );
		expect( buttons ).toHaveLength( 1 );
	} );

	it( 'keeps the elements of a row with more than a control', () => {
		const form = getForm( PROFILE );
		const button = form.querySelector( '.find' );
		const [ location ] = getRows( parseForm( form ).sections[ 1 ].rows );

		expect( location.control ).toBeUndefined();
		expect( location.markup?.contains( button ) ).toBe( true );
		expect( location.labelFor ).toBe( 'city' );
		// It moves to the app, but still belongs to the form.
		document.body.append( location.markup as HTMLElement );
		expect( new FormData( form ).has( 'city' ) ).toBe( true );
	} );

	it( 'moves its rows into the sections of a layout', () => {
		const layout: FormLayout = {
			sections: [
				{
					id: 'account',
					title: 'Account',
					fields: [ 'user_login', [ 'email', 'role' ], 'missing' ],
				},
				{
					id: 'options',
					title: 'Options',
					description: 'How it looks.',
					fields: [ 'show-admin-bar' ],
				},
			],
			fields: {
				'show-admin-bar': { label: 'Show it', control: 'toggle' },
			},
		};
		const { sections } = parseForm( getForm( PROFILE ), layout );

		expect( sections.map( ( { title } ) => title ) ).toEqual( [
			'Account',
			'Options',
			'Name',
			'Plugin',
		] );
		const [ login, side ] = sections[ 0 ].rows;
		expect( ( login as FormRow ).id ).toBe( 'user_login' );
		expect( ( side as FormRow[] ).map( ( { id } ) => id ) ).toEqual( [
			'email',
			'role',
		] );
		expect( sections[ 1 ].rows ).toMatchObject( [
			{
				id: 'admin_bar_front',
				label: 'Show it',
				layout: { control: 'toggle' },
			},
		] );
		// What the layout does not mention still shows.
		expect( getRows( sections[ 2 ].rows ).map( ( { id } ) => id ) ).toEqual(
			[ 'digest' ]
		);
	} );

	it( 'finds a control of a layout inside of another row', () => {
		const form = getForm(
			`<table class="form-table">${ row( 'Notifications', '<label><input type="checkbox" name="mail" value="1"> Send an email</label><label><input type="checkbox" name="sms" value="1"> Send a message</label>' ) }</table>`
		);
		const { sections } = parseForm( form, {
			sections: [ { id: 'a', title: 'A', fields: [ 'mail' ] } ],
		} );

		expect( sections[ 0 ].rows ).toMatchObject( [
			{ id: 'mail', label: 'Send an email' },
		] );
		const [ rest ] = getRows( sections[ 1 ].rows );
		expect(
			rest.markup?.querySelector( '[name="mail"]' )?.closest( 'label' )
		).not.toBeVisible();
		expect(
			rest.markup?.querySelector( '[name="sms"]' )?.closest( 'label' )
				?.hidden
		).toBe( false );
	} );

	it( 'keeps an editor in one piece', () => {
		const form = getForm(
			`<table class="form-table">${ row(
				'Description',
				'<div class="wp-editor-wrap"><button type="button">Visual</button><textarea name="description"></textarea></div>'
			) }</table>`
		);
		const { sections } = parseForm( form, {
			sections: [ { id: 'a', title: 'A', fields: [ 'description' ] } ],
		} );

		expect( sections ).toHaveLength( 1 );
		expect( sections[ 0 ].rows ).toMatchObject( [
			{ label: 'Description', control: undefined },
		] );
	} );

	it( 'sends a control that is alone in the markup of another row', () => {
		const form = getForm(
			`<table class="form-table">${ row(
				'Extra',
				'<b id="note">Note</b> <input type="text" name="extra" value="1">'
			) }</table>`
		);
		const { sections } = parseForm( form, {
			sections: [ { id: 'a', title: 'A', fields: [ 'extra' ] } ],
		} );

		expect( sections ).toHaveLength( 1 );
		expect( new FormData( form ).get( 'extra' ) ).toBe( '1' );
	} );

	it( 'sends what the browser would send', () => {
		const form = getForm( PROFILE );
		const { buttons, sections } = parseForm( form );
		const [ city ] = getRows( sections[ 1 ].rows );
		document.body.append( city.markup as HTMLElement );
		const [ url, init ] = getRequest( form, buttons[ 0 ] );

		expect( url ).toBe( 'http://localhost/wp-admin/profile.php' );
		expect( Object.fromEntries( init?.body as FormData ) ).toEqual( {
			_wpnonce: 'abc',
			email: 'a@example.org',
			role: 'author',
			admin_bar_front: '1',
			digest: 'daily',
			secret: '',
			city: '',
			save: 'Update Profile',
		} );
	} );

	it( 'lets a script stop it', () => {
		const form = getForm( PROFILE );

		expect( canSubmit( form ) ).toBe( true );
		form.addEventListener( 'submit', ( event ) => event.preventDefault() );
		expect( canSubmit( form ) ).toBe( false );
	} );
} );
