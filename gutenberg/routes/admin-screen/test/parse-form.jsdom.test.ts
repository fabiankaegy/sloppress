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
			// The form does not show it, unless a script does.
			[ 'secret', 'Hidden', 'text', false ],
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
			[ 'digest', 'secret' ]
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

	it( 'finds elements that a layout wants, and says what options do', () => {
		const form = getForm(
			`<table class="form-table">${ row(
				'Structure',
				'<label><input type="radio" name="selection" value="" aria-describedby="plain"> Plain</label> <code id="plain">/?p=1</code><label><input type="radio" name="selection" value="custom"> Custom</label><div class="tags"><button type="button">%year%</button></div>'
			) }</table>`
		);
		const { sections } = parseForm( form, {
			sections: [
				{
					id: 'a',
					title: 'A',
					fields: [ 'selection', '.tags', '.missing' ],
				},
			],
		} );

		const [ selection, tags ] = getRows( sections[ 0 ].rows );
		expect( selection.control ).toMatchObject( {
			options: [
				{ value: '', label: 'Plain', description: '/?p=1' },
				{ value: 'custom', label: 'Custom' },
			],
		} );
		expect( tags.markup ).toHaveTextContent( '%year%' );
		// Everything in the row shows in the section of the layout.
		expect( sections ).toHaveLength( 1 );
	} );

	it( 'has controls and texts that are not in a table', () => {
		const form = getForm( `
			<table class="form-table">${ row( 'City', '<input type="text" name="city">' ) }</table>
			<h2>Services</h2>
			<textarea name="services"></textarea>
			<h2>Sharing</h2>
			<p>Your site is private.</p>` );
		const { sections } = parseForm( form, {
			sections: [
				{ id: 'a', title: 'A', fields: [ 'city' ] },
				{ id: 'b', title: 'B', fields: [ 'services' ] },
			],
		} );

		expect( sections.map( ( { title } ) => title ) ).toEqual( [
			'A',
			'B',
			'Sharing',
		] );
		expect( sections[ 1 ].rows ).toMatchObject( [
			{ id: 'services', control: { type: 'textarea' } },
		] );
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

	it( 'marks required fields once, and not a choice that can be empty', () => {
		const form = getForm( `
			<input type="hidden" name="id" value="2">
			<p><span class="required-field-message">Required fields are marked *</span></p>
			<table class="form-table">
				${ row( '<label for="t">Title <span class="required">*</span></label>', '<input type="text" name="title" id="t" required>' ) }
				${ row( 'Language', '<select name="language"><option value="" selected>English</option></select>', 'class="form-required"' ) }
				${ row( 'User *', '<input type="text" class="wp-suggest-user" name="user" required>' ) }
				<tr><td colspan="2" class="note">They get an email.</td></tr>
			</table>` );
		const { sections } = parseForm( form, {
			sections: [
				{
					id: 'a',
					title: 'A',
					fields: [ 'title', 'language', 'user', '.note' ],
				},
			],
		} );

		expect( sections ).toHaveLength( 1 );
		expect(
			getRows( sections[ 0 ].rows ).map( ( { label, isRequired } ) => [
				label,
				isRequired,
			] )
		).toEqual( [
			[ 'Title', true ],
			[ 'Language', false ],
			[ 'User (Required)', true ],
			[ '', false ],
		] );
		// Also when a control has the name "id".
		expect( new FormData( form ).has( 'user' ) ).toBe( true );
	} );

	it( 'keeps an option that is where a label usually is', () => {
		const { sections } = parseForm(
			getForm( `<table class="form-table">
				${ row( '<label><input type="radio" name="base" value="shop"> Shop</label>', '<code>/shop/</code>' ) }
			</table>` )
		);
		const [ { markup, label } ] = getRows( sections[ 0 ].rows );

		expect( label ).toBe( '' );
		expect( markup ).toHaveTextContent( 'Shop /shop/' );
		expect( markup?.querySelector( '[name="base"]' ) ).not.toBeNull();
	} );

	it( 'keeps the classes around a row, and the controls of its other forms', () => {
		const form = getForm( `
			<table class="form-table my-table">
				${ row( 'Password', '<span class="wp-pwd"><input type="password" name="pass"><button type="button">Show</button></span>', 'class="my-row hidden"' ) }
			</table>` );
		form.insertAdjacentHTML(
			'afterend',
			'<form class="my-form"><input type="hidden" name="action" value="create"><button>Create</button></form>'
		);
		document.body.id = 'wpbody-content';
		const { sections } = parseForm( form, {
			sections: [
				{ id: 'a', title: 'A', fields: [ 'pass', '.my-form' ] },
			],
			fields: { '.my-form': { label: 'New' } },
		} );
		document.body.id = '';

		expect( sections ).toHaveLength( 1 );
		const [ password, create ] = getRows( sections[ 0 ].rows );
		expect( password.markup?.className ).toBe( 'form-table my-table' );
		expect( password.markup?.firstElementChild?.className ).toBe(
			'my-row'
		);
		expect( password.markup?.querySelector( '[hidden]' ) ).toBeNull();
		// The row is hidden, but its form still sends it.
		expect( new FormData( form ).has( 'pass' ) ).toBe( true );

		expect( create.label ).toBe( 'New' );
		const button = create.markup?.querySelector( 'button' );
		expect( button?.form?.className ).toBe( 'my-form' );
	} );
} );
