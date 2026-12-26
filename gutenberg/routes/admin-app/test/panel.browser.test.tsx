import { render } from 'vitest-browser-react';
import { page, userEvent } from 'vitest/browser';
import { afterEach, expect, it } from 'vitest';
import { useState } from '@wordpress/element';
import '@wordpress/theme/design-tokens.css';
import { AdminPanel } from '../panel';
import '../style.css';

const initialViewport = {
	width: window.innerWidth,
	height: window.innerHeight,
};
afterEach( async () => {
	await page.viewport( initialViewport.width, initialViewport.height );
} );

/** Files with their details next to them, like the media library. */
function Files() {
	const [ isOpen, setIsOpen ] = useState( true );
	const [ file, setFile ] = useState( '' );
	return (
		<div className="admin-app">
			<div className="admin-app__surface">
				<div className="admin-app__panel is-main is-open">
					<button onClick={ () => setFile( 'Tea' ) }>Tea</button>
					<button onClick={ () => setIsOpen( ! isOpen ) }>
						Toggle
					</button>
				</div>
				<AdminPanel
					title={ file || 'Details' }
					width="details"
					isOpen={ isOpen }
					isEmpty={ ! file }
					canClose
					onClose={ () =>
						file ? setFile( '' ) : setIsOpen( false )
					}
				>
					{ file ? <input aria-label="Name" /> : 'Click a file.' }
				</AdminPanel>
			</div>
		</div>
	);
}

const getButton = ( name: string ) =>
	page.getByRole( 'button', { name, exact: true } );
const hint = page.getByText( 'Click a file.' );

it( 'shows an empty panel only when there is room, and returns the focus', async () => {
	await page.viewport( 1280, 800 );
	const user = userEvent.setup();
	await render( <Files /> );
	await expect.element( hint ).toBeVisible();

	await user.click( getButton( 'Tea' ) );
	// The file is still visible, so the focus stays.
	await expect.element( getButton( 'Tea' ) ).toHaveFocus();
	await user.click( page.getByRole( 'textbox', { name: 'Name' } ) );
	await user.keyboard( '{Escape}' );
	await expect.element( hint ).toBeVisible();

	getButton( 'Close' ).element().focus();
	await user.keyboard( '{Enter}' );
	await expect.element( hint ).not.toBeVisible();
	await expect.element( getButton( 'Tea' ) ).toHaveFocus();
} );

it( 'shows the first panel in place of an empty one without room for two', async () => {
	await page.viewport( 600, 800 );
	const user = userEvent.setup();
	await render( <Files /> );
	await expect.element( getButton( 'Tea' ) ).toBeVisible();
	await expect.element( hint ).not.toBeVisible();

	await user.click( getButton( 'Tea' ) );
	await expect
		.element( page.getByRole( 'textbox', { name: 'Name' } ) )
		.toBeVisible();
	await expect
		.element( page.getByText( 'Click a file.' ) )
		.not.toBeInTheDocument();
	expect(
		document.querySelector( '.admin-app__panel.is-details:focus' )
	).not.toBeNull();

	await user.click( getButton( 'Back' ) );
	await expect.element( getButton( 'Tea' ) ).toBeVisible();
	await expect.element( getButton( 'Tea' ) ).toHaveFocus();
	await expect.element( hint ).not.toBeVisible();
} );

/** A panel that is only there after someone clicks a button, such as the steps to connect something. */
function Steps() {
	const [ isOpen, setIsOpen ] = useState( false );
	const [ hasButton, setHasButton ] = useState( true );
	return (
		<div className="admin-app">
			<div className="admin-app__surface">
				<div
					className="admin-app__panel is-main is-open"
					data-testid="main"
					tabIndex={ -1 }
				>
					{ hasButton && (
						<button onClick={ () => setIsOpen( true ) }>
							Connect
						</button>
					) }
					<button>Another one</button>
				</div>
				{ isOpen && (
					<AdminPanel
						title="Steps"
						takesFocus
						width="details"
						isOpen
						canClose
						onClose={ () => setIsOpen( false ) }
					>
						<button
							onClick={ () => {
								setHasButton( false );
								setIsOpen( false );
							} }
						>
							Finish
						</button>
					</AdminPanel>
				) }
			</div>
		</div>
	);
}

it( 'has the focus when a button opens it, and gives it back', async () => {
	await page.viewport( 1280, 800 );
	const user = userEvent.setup();
	await render( <Steps /> );
	await user.click( getButton( 'Connect' ) );
	expect(
		document.querySelector( '.admin-app__panel.is-details:focus' )
	).not.toBeNull();
	await user.keyboard( '{Escape}' );
	await expect.element( getButton( 'Connect' ) ).toHaveFocus();

	// The button can be gone by then.
	await user.keyboard( '{Enter}' );
	await user.click( getButton( 'Finish' ) );
	await expect.element( page.getByTestId( 'main' ) ).toHaveFocus();
} );
