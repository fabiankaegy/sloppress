import { render } from 'vitest-browser-react';
import { page } from 'vitest/browser';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import '@wordpress/theme/design-tokens.css';
import '@wordpress/components/src/style.scss';
import { registerBundle } from '../bundles';
import * as overlays from '../overlays';
import { AdminScreen, type HeaderAction } from '../screen';
import type { AdminScreenState } from '../use-admin-screen';
import '../style.css';

const initialViewport = {
	width: window.innerWidth,
	height: window.innerHeight,
};
afterEach( async () => {
	await page.viewport( initialViewport.width, initialViewport.height );
} );

const onClick = () => {};
const preview: HeaderAction = {
	id: 'preview',
	label: 'Preview',
	opensPanel: true,
	onClick,
};
const reset: HeaderAction = {
	id: 'reset',
	label: 'Reset',
	isPrimary: true,
	onClick,
};
const save: HeaderAction = {
	id: 'save',
	label: 'Save',
	isPrimary: true,
	variant: 'primary',
	onClick,
};

/** What the header needs from `useAdminScreen()`. */
const admin = {
	screen: {
		title: 'Styles',
		colorScheme: 'modern',
		listWidth: { name: 'test', value: 0 },
		hasScreenSettings: false,
		hasHelp: false,
	},
	messages: [],
} as unknown as AdminScreenState;

const renderHeader = async ( width: number, actions: HeaderAction[] ) => {
	await page.viewport( width, 800 );
	await render(
		<AdminScreen admin={ admin } actions={ actions }>
			<p>Content</p>
		</AdminScreen>
	);
};
const button = ( name: string ) =>
	page.getByRole( 'button', { name, exact: true } );

describe( 'The header of a screen', () => {
	beforeAll( () => registerBundle( 'overlays', overlays ) );

	it( 'has one button on a phone, and the others in its menu', async () => {
		await renderHeader( 390, [ preview, reset ] );

		await expect.element( button( 'Preview' ) ).toBeVisible();
		await expect.element( button( 'Reset' ) ).not.toBeInTheDocument();
		await button( 'Options' ).click();
		await expect
			.element( page.getByRole( 'menuitem', { name: 'Reset' } ) )
			.toBeVisible();
	} );

	it( 'keeps a button that saves, next to the one for a panel', async () => {
		await renderHeader( 390, [ preview, reset, save ] );

		await expect.element( button( 'Preview' ) ).toBeVisible();
		await expect.element( button( 'Save' ) ).toBeVisible();
		await button( 'Options' ).click();
		await expect
			.element( page.getByRole( 'menuitem', { name: 'Reset' } ) )
			.toBeVisible();
		await expect
			.element( page.getByRole( 'menuitem', { name: 'Save' } ) )
			.not.toBeInTheDocument();
	} );

	it( 'has all buttons and no menu for them when there is room', async () => {
		await renderHeader( 700, [ preview, reset, save ] );

		await expect.element( button( 'Reset' ) ).toBeVisible();
		await expect.element( button( 'Save' ) ).toBeVisible();
		await expect.element( button( 'Options' ) ).not.toBeInTheDocument();
	} );
} );
