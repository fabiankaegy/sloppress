import {
	act,
	fireEvent,
	render,
	screen as page,
	waitFor,
} from '@testing-library/react';
import { useRef } from '@wordpress/element';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { AdminScreenState } from '@wordpress/routes-admin-app';
import type { Screen } from '../types';
import { useForms } from '../use-forms';

const canShowAgain = vi.fn();
const fetchAdmin = vi.fn();
const showMessage = vi.fn();

// The router comes from the server.
vi.mock( '@wordpress/routes-admin-app', () => ( {
	askToLogIn: () => new Error( 'Logged out' ),
	canShowAgain: () => canShowAgain(),
	createOfflineError: () => new Error( 'Offline' ),
	fetchAdmin: ( url: string ) => fetchAdmin( url ),
	showMessage: ( message: string ) => showMessage( message ),
	isAppUrl: ( { pathname }: URL ) => pathname.startsWith( '/wp-admin/' ),
	isSameWindow: ( target: string | null ) => ! target,
	isActionLink: ( link: HTMLAnchorElement ) =>
		link.search.includes( '_wpnonce' ),
} ) );

const HTML = `
	<form action="options.php" method="post">
		<input type="hidden" name="action" value="update">
		<input type="hidden" name="_wpnonce" value="0123456789">
		<input type="radio" name="front" value="posts" checked>
		<input type="radio" name="front" value="page">
		<select name="home" data-visible-when='["front","page"]'><option value="1"></option></select>
		<input name="title" value="Old">
		<button name="submit" value="Save">Save</button>
	</form>
	<form id="search" action="users.php"><input name="s" value="Ada"><button>Search</button></form>
	<a href="plugins.php?action=activate&_wpnonce=1">Activate</a>`;

describe( 'useForms', () => {
	const send = vi.fn( () => Promise.resolve() );
	const admin = {
		submit: vi.fn( async ( run ) => {
			await run( send );
			return true;
		} ),
		navigate: vi.fn(),
	} as unknown as AdminScreenState;

	function Form( { screen }: { screen: Screen } ) {
		const ref = useRef< HTMLDivElement >( null );
		useForms( ref, screen, admin );
		return <div ref={ ref } dangerouslySetInnerHTML={ { __html: HTML } } />;
	}

	function renderForm() {
		const { container, rerender } = render(
			<Form screen={ {} as Screen } />
		);
		return {
			// The markup is from PHP, and the tests are about its attributes.
			find: < T extends HTMLElement >( selector: string ) =>
				// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
				container.querySelector< T >( selector )!,
			showAnswer: () => rerender( <Form screen={ {} as Screen } /> ),
		};
	}

	beforeEach( () => {
		window.history.replaceState( null, '', '/wp-admin/options.php' );
		vi.clearAllMocks();
		canShowAgain.mockReturnValue( true );
	} );

	it( 'shows a row that depends on another field', () => {
		const { find } = renderForm();
		expect( find( 'select' ).hidden ).toBe( true );
		find< HTMLInputElement >( '[value="page"]' ).click();
		expect( find( 'select' ).hidden ).toBe( false );
	} );

	it( 'sends the form, whatever the names of its fields are', async () => {
		const { find } = renderForm();
		find< HTMLInputElement >( '[name="title"]' ).value = 'New';
		await act( async () => find( 'button' ).click() );

		expect( send ).toHaveBeenCalledTimes( 1 );
		const [ url, { method, body } ] = send.mock.calls[ 0 ] as any;
		expect( new URL( url ).pathname ).toBe( '/wp-admin/options.php' );
		expect( method ).toBe( 'POST' );
		expect( Object.fromEntries( body ) ).toEqual( {
			action: 'update',
			_wpnonce: '0123456789',
			front: 'posts',
			home: '1',
			title: 'New',
			submit: 'Save',
		} );
	} );

	it.each( [
		[ 'a new nonce', 'abcdef0123', 403, 2 ],
		[ 'the same nonce', '0123456789', 403, 1 ],
		[ 'another problem', 'abcdef0123', 500, 1 ],
	] )(
		'sends a form again only when the nonce was old: %s',
		async ( _, nonce, status, calls ) => {
			fetchAdmin.mockResolvedValue(
				new Response(
					`<form><input type="hidden" name="_wpnonce" value="ffffffffff"></form>` +
						HTML.replace( '0123456789', nonce )
				)
			);
			vi.mocked( admin.submit ).mockImplementationOnce( ( run ) =>
				run( send ).then(
					() => true,
					() => false
				)
			);
			send.mockRejectedValueOnce( { status } );
			const { find } = renderForm();
			find< HTMLInputElement >( '[name="title"]' ).value = 'New';
			await act( async () => find( 'button' ).click() );
			await waitFor( () =>
				expect( send ).toHaveBeenCalledTimes( calls )
			);
			const { body } = ( send.mock.lastCall as any )[ 1 ];
			expect( body.get( 'title' ) ).toBe( 'New' );
			expect( body.get( '_wpnonce' ) ).toBe(
				status === 403 ? nonce : '0123456789'
			);
		}
	);

	it( 'shows what the server saved', async () => {
		const { find, showAnswer } = renderForm();
		find< HTMLInputElement >( '[name="title"]' ).value = 'New';
		await act( async () => find( 'button' ).click() );
		showAnswer();
		expect( find< HTMLInputElement >( '[name="title"]' ).value ).toBe(
			'Old'
		);
	} );

	it( 'stays on the page without a connection, also when the form needs a page load', () => {
		canShowAgain.mockReturnValue( false );
		const { find } = renderForm();
		const form = find( 'form' );
		const online = vi
			.spyOn( window.navigator, 'onLine', 'get' )
			.mockReturnValue( false );
		// `fireEvent()` returns false when something has stopped the event.
		expect( fireEvent.submit( form ) ).toBe( false );
		expect( showMessage ).toHaveBeenCalledWith( 'Offline' );

		online.mockReturnValue( true );
		expect( fireEvent.submit( form ) ).toBe( true );
		expect( showMessage ).toHaveBeenCalledTimes( 1 );
		online.mockRestore();
	} );

	it( 'says that it saves, and takes that back when it did not work', async () => {
		const { find } = renderForm();
		const status = document.createElement( 'span' );
		status.className = 'admin-app__form-status';
		status.textContent = 'You have unsaved changes.';
		find( 'form' ).append( status );
		// Nothing is changed here, as for an editor whose changes nobody sees.
		let answer: ( isDone: boolean ) => void = () => {};
		( admin.submit as any ).mockImplementationOnce(
			() => new Promise< boolean >( ( done ) => ( answer = done ) )
		);
		await act( async () => find( 'button' ).click() );
		expect( status ).toHaveTextContent( 'Saving…' );
		await act( async () => answer( false ) );
		expect( status ).toHaveTextContent( 'You have unsaved changes.' );
	} );

	it( 'leaves a form that a script stopped alone', async () => {
		const { find } = renderForm();
		find( 'form' ).addEventListener( 'submit', ( event ) =>
			event.preventDefault()
		);
		await act( async () => find( 'button' ).click() );
		expect( send ).not.toHaveBeenCalled();
	} );

	it( 'opens the results of a search, and follows links that change something', async () => {
		const { find } = renderForm();
		await act( async () => find( '#search button' ).click() );
		expect( admin.navigate ).toHaveBeenCalledWith(
			expect.stringMatching( /\/wp-admin\/users\.php\?s=Ada$/ )
		);
		await act( async () => find( 'a' ).click() );
		expect( send ).toHaveBeenCalledWith(
			expect.stringContaining( 'action=activate' )
		);
	} );

	it.each( [
		[
			'lets the browser send a form when a script can not run twice',
			true,
		],
		[ 'keeps such a form when nobody is logged in anymore', false ],
	] )( '%s', async ( _title, isLoggedIn ) => {
		canShowAgain.mockReturnValue( false );
		vi.stubGlobal(
			'XMLHttpRequest',
			class {
				open = vi.fn();
				setRequestHeader = vi.fn();
				send = vi.fn();
				responseText = isLoggedIn
					? '{"success":false}'
					: '{"wp-auth-check":false,"server_time":1}';
			}
		);
		const submit = vi.mocked( admin.submit );
		submit.mockResolvedValueOnce( false );
		const { find } = renderForm();
		let isStopped;
		window.addEventListener(
			'submit',
			( event ) => {
				isStopped = event.defaultPrevented;
				event.preventDefault();
			},
			{ once: true }
		);
		await act( async () => find( 'button' ).click() );
		vi.unstubAllGlobals();
		submit.mockReset().mockImplementation( async ( run: any ) => {
			await run( send );
			return true;
		} );
		expect( isStopped ).toBe( ! isLoggedIn );
		expect( send ).not.toHaveBeenCalled();
	} );

	it( 'asks before changes are lost', () => {
		const { find } = renderForm();
		const leave = () => {
			const event = new Event( 'beforeunload', { cancelable: true } );
			window.dispatchEvent( event );
			return event.defaultPrevented;
		};
		expect( leave() ).toBe( false );
		const type = ( value: string ) => {
			find< HTMLInputElement >( '[name="title"]' ).value = value;
			find( '[name="title"]' ).dispatchEvent(
				new Event( 'input', { bubbles: true } )
			);
		};
		type( 'New' );
		expect( leave() ).toBe( true );
		type( 'Old' );
		expect( leave() ).toBe( false );
	} );

	it( 'also works for one form, and says when it was sent', async () => {
		const onSent = vi.fn();
		function OwnForm() {
			const ref = useRef< HTMLFormElement >( null );
			useForms( ref, {} as Screen, admin, onSent );
			return (
				<form ref={ ref } action="link.php" method="post">
					<input name="link_name" defaultValue="Bus" />
					<button>Save</button>
				</form>
			);
		}
		render( <OwnForm /> );
		fireEvent.click( page.getByRole( 'button' ) );
		await waitFor( () => expect( onSent ).toHaveBeenCalledTimes( 1 ) );
		expect( send ).toHaveBeenCalledWith(
			expect.stringMatching( /link\.php$/ ),
			expect.objectContaining( { method: 'POST' } )
		);
	} );
} );
