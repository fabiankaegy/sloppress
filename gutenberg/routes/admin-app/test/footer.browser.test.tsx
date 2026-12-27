import { render } from 'vitest-browser-react';
import { page } from 'vitest/browser';
import { afterEach, describe, expect, it } from 'vitest';
import { Button as WCButton } from '@wordpress/components';
import '@wordpress/theme/design-tokens.css';
import '@wordpress/components/src/style.scss';
import { AdminPanel } from '../panel';
import '../style.css';

const initialViewport = {
	width: window.innerWidth,
	height: window.innerHeight,
};
afterEach( async () => {
	await page.viewport( initialViewport.width, initialViewport.height );
} );

/** A form in a panel, and a form that is made from the markup of WordPress. */
const Forms = () => (
	<div className="admin-app">
		<div className="admin-app__surface">
			<AdminPanel
				title="Details"
				isOpen
				onClose={ () => {} }
				footer={
					<>
						<WCButton
							__next40pxDefaultSize
							variant="tertiary"
							isDestructive
						>
							Delete file
						</WCButton>
						<WCButton variant="primary" __next40pxDefaultSize>
							Save file
						</WCButton>
					</>
				}
			>
				<p>Fields</p>
			</AdminPanel>
		</div>
		<form>
			<div className="admin-app__form-footer">
				<div id="delete-link">
					<a href="#delete">Delete category</a>
				</div>
				<input
					type="submit"
					className="button button-primary"
					value="Save category"
				/>
			</div>
		</form>
	</div>
);

const get = ( role: 'button' | 'link', name: string ) =>
	page.getByRole( role, { name } ).element();

describe( 'The footer of a form', () => {
	it( 'is the same in a panel and at the end of a page', async () => {
		await page.viewport( 1280, 800 );
		await render( <Forms /> );
		const saveButtons = [
			get( 'button', 'Save file' ),
			get( 'button', 'Save category' ),
		];
		const deleteButtons = [
			get( 'button', 'Delete file' ),
			get( 'link', 'Delete category' ),
		];

		const [ panel, form ] = saveButtons.map( ( button, index ) => {
			const footer = button.parentElement!.getBoundingClientRect();
			const { height, right } = button.getBoundingClientRect();
			const start = deleteButtons[ index ].getBoundingClientRect().left;
			const { color, fontWeight } = getComputedStyle(
				deleteButtons[ index ]
			);
			return {
				height,
				end: footer.right - right,
				start: start - footer.left,
				color,
				fontWeight,
			};
		} );
		expect( panel ).toEqual( form );
		expect( panel.start ).toBe( panel.end );
	} );

	it( 'has one button with the color of the scheme', async () => {
		document.body.classList.add( 'has-admin-app' );
		await render(
			<>
				<WCButton __next40pxDefaultSize variant="primary">
					Save
				</WCButton>
				<WCButton __next40pxDefaultSize variant="secondary">
					Preview
				</WCButton>
				<WCButton
					__next40pxDefaultSize
					variant="secondary"
					isDestructive
				>
					Reset
				</WCButton>
				<p
					data-testid="neutral"
					style={ {
						color: 'var(--wpds-color-foreground-interactive-neutral)',
					} }
				/>
			</>
		);
		const getColor = ( name: string ) =>
			getComputedStyle( get( 'button', name ) ).color;
		const { color } = getComputedStyle(
			page.getByTestId( 'neutral' ).element()
		);
		expect( getColor( 'Preview' ) ).toBe( color );
		expect( getColor( 'Save' ) ).not.toBe( color );
		expect( getColor( 'Reset' ) ).not.toBe( color );
		document.body.classList.remove( 'has-admin-app' );
	} );
} );
