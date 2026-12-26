import { fireEvent } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { watchChanges } from '../watch-changes';

/* eslint-disable testing-library/no-node-access -- The markup is from PHP. */

const HTML = `
	<form>
		<input type="hidden" name="site_icon" value="0">
		<input name="title" value="Old">
		<textarea name="about">One\r\nTwo</textarea>
		<select name="zone"><option value="a"></option><option value="b"></option></select>
		<input type="checkbox" name="public" value="1" checked>
		<input type="password" name="pass" value="" disabled>
		<div class="application-passwords"><input name="app"></div>
		<div class="editor"><textarea></textarea></div>
		<ul></ul>
		<span class="admin-app__form-status"></span>
		<input type="submit" name="submit" value="Save" data-admin-app-save aria-disabled="true">
	</form>`;

describe( 'watchChanges', () => {
	const onChange = vi.fn();
	let container: HTMLElement;
	let stop = () => {};

	const find = < T extends HTMLElement = HTMLInputElement >(
		selector: string
	) => container.querySelector< T >( selector )!;
	const start = ( isSaved = false, html = HTML ) => {
		container.innerHTML = html;
		stop = watchChanges( container, isSaved, onChange );
	};
	const getButton = () => {
		const button = find( '[data-admin-app-save]' );
		return [ button.value, button.getAttribute( 'aria-disabled' ) ];
	};

	beforeEach( () => {
		container = document.body.appendChild(
			document.createElement( 'div' )
		);
		onChange.mockClear();
	} );
	afterEach( () => {
		stop();
		document.body.replaceChildren();
	} );

	it( 'waits for something to save', () => {
		start();
		expect( getButton() ).toEqual( [ 'Save', 'true' ] );
		expect( onChange ).not.toHaveBeenCalled();

		fireEvent.input( find( '[name="title"]' ), {
			target: { value: 'New' },
		} );
		expect( getButton() ).toEqual( [ 'Save', 'false' ] );
		expect( find( '.admin-app__form-status' ) ).toHaveTextContent(
			'You have unsaved changes.'
		);
		expect( onChange ).toHaveBeenLastCalledWith( true );

		fireEvent.input( find( '[name="title"]' ), {
			target: { value: 'Old' },
		} );
		expect( getButton() ).toEqual( [ 'Save', 'true' ] );
		expect( find( '.admin-app__form-status' ) ).toHaveTextContent( '' );
		expect( onChange ).toHaveBeenLastCalledWith( false );
	} );

	it( 'says when it is saved, until the next change', () => {
		start( true );
		expect( getButton() ).toEqual( [ 'Saved', 'true' ] );
		fireEvent.click( find( '[name="public"]' ) );
		expect( getButton() ).toEqual( [ 'Save', 'false' ] );
		fireEvent.click( find( '[name="public"]' ) );
		expect( getButton() ).toEqual( [ 'Save', 'true' ] );
	} );

	it( 'does not say that it is saved next to an error', () => {
		const notices = document.createElement( 'div' );
		notices.id = 'wp-admin-app-notices';
		notices.innerHTML = '<div class="notice notice-error"></div>';
		document.body.append( notices );
		start( true );
		expect( getButton() ).toEqual( [ 'Save', 'true' ] );
	} );

	it( 'does not send a form without changes', () => {
		start();
		const onClick = vi.fn( ( event: Event ) => event.preventDefault() );
		find( 'form' ).addEventListener( 'click', onClick );
		expect( fireEvent.click( find( '[data-admin-app-save]' ) ) ).toBe(
			false
		);
		expect( onClick ).not.toHaveBeenCalled();

		find< HTMLSelectElement >( 'select' ).value = 'b';
		fireEvent.change( find( 'select' ) );
		fireEvent.click( find( '[data-admin-app-save]' ) );
		expect( onClick ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'sees what a script changes without an event', async () => {
		start();
		// Before the user does anything, a script only prepares the form.
		find( '[name="site_icon"]' ).value = '1';
		fireEvent.pointerDown( container );
		fireEvent.click( container );
		expect( getButton() ).toEqual( [ 'Save', 'true' ] );

		find( '[name="site_icon"]' ).value = '2';
		await vi.waitFor( () =>
			expect( getButton() ).toEqual( [ 'Save', 'false' ] )
		);
		find( '[name="site_icon"]' ).value = '1';
		await vi.waitFor( () =>
			expect( getButton() ).toEqual( [ 'Save', 'true' ] )
		);

		// Such as a button for a new password.
		find( '[name="pass"]' ).disabled = false;
		find( '[name="pass"]' ).value = 'secret';
		fireEvent.click( container );
		expect( getButton() ).toEqual( [ 'Save', 'false' ] );
	} );

	it( 'detects an editor change made before watchChanges attaches when given initial values', () => {
		container.innerHTML = `
			<form>
				<div class="wp-editor-wrap html-active">
					<textarea name="content">Always.</textarea>
				</div>
				<input type="submit" value="Save" data-admin-app-save aria-disabled="true">
			</form>`;
		const textarea = find< HTMLTextAreaElement >( '[name="content"]' );
		const initialValues = new Map< Element, string >( [
			[ textarea, textarea.value ],
		] );
		textarea.value = 'Never.';
		stop = watchChanges( container, false, onChange, initialValues );
		expect( getButton() ).toEqual( [ 'Save', 'false' ] );
		expect( onChange ).toHaveBeenLastCalledWith( true );
	} );

	it( 'sees fields that a script adds', async () => {
		start();
		fireEvent.pointerDown( container );
		find( 'ul' ).innerHTML = '<li><input name="rows[]"></li>';
		await vi.waitFor( () =>
			expect( getButton() ).toEqual( [ 'Save', 'false' ] )
		);
	} );

	it( 'does not take the text of an editor for a change when it starts', () => {
		const getHtml = ( tabs: string ) =>
			HTML.replace(
				'<ul></ul>',
				`<div class="wp-editor-wrap html-active">${ tabs }<textarea name="text"></textarea></div>`
			);
		container.innerHTML = getHtml( '' );
		find( '[name="text"]' ).value = 'From the server';
		stop = watchChanges( container, false, onChange );
		// Without tabs, it is a text field, so the button knows whether there is something to save.
		expect( getButton() ).toEqual( [ 'Save', 'true' ] );
		fireEvent.pointerDown( container );
		fireEvent.input( find( '[name="text"]' ), {
			target: { value: 'New' },
		} );
		expect( getButton() ).toEqual( [ 'Save', 'false' ] );

		stop();
		start( false, getHtml( '<button class="wp-switch-editor"></button>' ) );
		expect( getButton() ).toEqual( [ 'Save', 'false' ] );
		expect( find( '.admin-app__form-status' ) ).toBeEmptyDOMElement();
	} );

	it( 'sees typing in an editor without a name', () => {
		start();
		fireEvent.input( find( '.editor textarea' ) );
		expect( getButton() ).toEqual( [ 'Save', 'false' ] );
	} );

	it( 'knows a change from an older version of the screen, when a field has the value of the server', () => {
		const html = HTML.replace(
			'<ul></ul>',
			'<input type="hidden" name="excerpt" value="New" data-admin-app-value="Old">'
		);
		start( false, html );
		expect( getButton() ).toEqual( [ 'Save', 'false' ] );
		expect( onChange ).toHaveBeenLastCalledWith( true );
		stop();

		start( false, html.replace( 'New', 'Old' ) );
		expect( getButton() ).toEqual( [ 'Save', 'true' ] );
		// Such as a checkbox that is off now.
		find( '[name="excerpt"]' ).disabled = true;
		fireEvent.click( container );
		expect( getButton() ).toEqual( [ 'Save', 'false' ] );
	} );

	it( 'knows the first password of a new user, but not a new one of others', () => {
		const field = '<input type="password" name="pass1" data-pw="a1b2"';
		for ( const [ html, isChange ] of [
			[ `<form>${ field } data-reveal="1"></form>`, false ],
			[ `<form>${ field } disabled></form>`, true ],
			// Someone was faster than this script.
			[ `<form>${ field }></form>`, true ],
		] as const ) {
			start( false, html );
			const password = find( '[name="pass1"]' );
			password.disabled = false;
			password.value = 'a1b2';
			fireEvent.click( document.body );
			expect( onChange ).toHaveBeenCalledTimes( isChange ? 1 : 0 );
			onChange.mockClear();
			stop();
		}

		start( false, `<form>${ field } data-reveal="1"></form>` );
		onChange.mockClear();
		fireEvent.input( find( '[name="pass1"]' ), {
			target: { value: 'mine' },
		} );
		expect( onChange ).toHaveBeenCalledWith( true );
	} );

	it( 'leaves out what is saved without the form', () => {
		start();
		fireEvent.input( find( '[name="app"]' ), {
			target: { value: 'My app' },
		} );
		expect( getButton() ).toEqual( [ 'Save', 'true' ] );
	} );

	it( 'does not disable a form whose changes it can not see', () => {
		start(
			false,
			HTML.replace( '<ul></ul>', '<div class="wp-editor-wrap"></div>' )
		);
		expect( getButton() ).toEqual( [ 'Save', 'false' ] );
	} );
} );
/* eslint-enable testing-library/no-node-access */
