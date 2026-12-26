import { render } from 'vitest-browser-react';
import { page, userEvent } from 'vitest/browser';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { help } from '@wordpress/icons';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- The login looks like this one.
	Button,
	Checkbox,
	Field,
	// eslint-disable-next-line @wordpress/use-recommended-components -- The login looks like this one.
	IconButton,
	Input,
	Notice,
} from '@wordpress/ui';
import '@wordpress/theme/design-tokens.css';
import '../../../../src/wp-admin/css/login-design.css';

/*
 * The login has no React, so `login-design.css` draws its markup like the components. This compares both. When a
 * component changes, change the stylesheet too.
 */

const TEXT = [ 'fontFamily', 'fontSize', 'color' ];
const BOX = [
	'height',
	'backgroundColor',
	'borderTopColor',
	'borderTopWidth',
	'borderTopLeftRadius',
	'cursor',
];
const RING = [ 'outlineWidth', 'outlineColor', 'outlineOffset' ];

const Components = () => (
	<div style={ { width: 312 } }>
		<Field.Root>
			<Field.Label>Name</Field.Label>
			<Input data-testid="field" />
		</Field.Root>
		<Checkbox data-testid="checkbox" />
		<Checkbox data-testid="disabled-checkbox" checked disabled />
		<IconButton
			data-testid="icon-button"
			variant="minimal"
			tone="neutral"
			size="small"
			icon={ help }
			label="Help"
		/>
		<Button data-testid="primary">Log in</Button>
		<Button data-testid="disabled" disabled focusableWhenDisabled={ false }>
			Log in
		</Button>
		<Button data-testid="outline" variant="outline" tone="neutral">
			Change
		</Button>
		<Notice.Root intent="error" data-testid="notice">
			<Notice.Description data-testid="error-text">
				Error
			</Notice.Description>
		</Notice.Root>
		<Notice.Root intent="info" data-testid="info">
			<Notice.Description data-testid="info-text">
				Hello
			</Notice.Description>
		</Notice.Root>
		<Notice.Root intent="warning" data-testid="warning">
			<Notice.Title>Careful</Notice.Title>
			<Notice.Description data-testid="warning-text">
				Hello
			</Notice.Description>
		</Notice.Root>
	</div>
);

/** The markup of `wp-login.php`. */
const LOGIN = `<div id="login">
	<form>
		<p><label for="user_login">Name</label><input type="text" id="user_login" class="input ltr" data-testid="field"></p>
		<p class="forgetmenot"><input type="checkbox" data-testid="checkbox"><input type="checkbox" data-testid="disabled-checkbox" checked disabled></p>
		<button type="button" class="wp-tooltip__toggle" data-testid="icon-button"></button>
		<input type="submit" class="button button-primary button-large" value="Log in" data-testid="primary">
		<input type="submit" class="button button-primary button-large" value="Log in" data-testid="disabled" disabled>
		<input type="submit" class="button" value="Change" data-testid="outline">
	</form>
	<div class="notice notice-error" data-testid="notice"><svg width="24" height="24"></svg><div class="login-notice-text"><p data-testid="error-text">Error</p></div></div>
	<div class="notice notice-info message" data-testid="info"><svg width="24" height="24"></svg><div class="login-notice-text"><p data-testid="info-text">Hello</p></div></div>
	<div class="notice notice-warning" data-testid="warning"><svg width="24" height="24"></svg><div class="login-notice-text"><p><strong>Careful</strong></p><p data-testid="warning-text">Hello</p></div></div>
</div>`;

type State = 'rest' | 'hover' | 'focus' | 'checked';

const CASES: Array< [ string, string[], State[] ] > = [
	[
		'field',
		[ ...TEXT, ...BOX.filter( ( name ) => name !== 'cursor' ) ],
		[ 'rest', 'hover' ],
	],
	[
		'checkbox',
		[ 'width', ...BOX ],
		[ 'rest', 'hover', 'focus', 'checked' ],
	],
	[ 'disabled-checkbox', [ 'width', 'color', ...BOX ], [ 'rest' ] ],
	[
		'icon-button',
		[ 'width', 'height', 'backgroundColor', 'borderTopLeftRadius' ],
		[ 'rest', 'hover', 'focus' ],
	],
	[
		'primary',
		[ ...TEXT, ...BOX, 'fontWeight', 'paddingLeft' ],
		[ 'rest', 'hover', 'focus' ],
	],
	[ 'disabled', [ ...TEXT, ...BOX ], [ 'rest' ] ],
	[
		'outline',
		[ ...TEXT, ...BOX, 'fontWeight', 'paddingLeft' ],
		[ 'rest', 'hover', 'focus' ],
	],
	[ 'notice', [ ...BOX, 'paddingLeft' ], [ 'rest' ] ],
	[ 'info', [ ...BOX, 'paddingLeft' ], [ 'rest' ] ],
	[ 'warning', [ ...BOX, 'paddingLeft' ], [ 'rest' ] ],
	[ 'error-text', TEXT, [ 'rest' ] ],
	[ 'info-text', TEXT, [ 'rest' ] ],
	[ 'warning-text', TEXT, [ 'rest' ] ],
];

/** Reads the styles of all cases. The edge of a field is around the input there, and on the input here. */
const read = async () => {
	const styles: Record< string, Record< string, string > > = {};

	for ( const [ name, properties, states ] of CASES ) {
		const element = document.querySelector< HTMLElement >(
			`[data-testid="${ name }"]`
		)!;
		for ( const state of states ) {
			element.blur();
			await userEvent.unhover( element );
			if ( state === 'hover' ) {
				await userEvent.hover( element );
			} else if ( state === 'focus' ) {
				element.focus();
			} else if ( state === 'checked' ) {
				await userEvent.click( element );
				await userEvent.unhover( element );
				element.blur();
			}
			const own = window.getComputedStyle( element );
			const edge =
				own.borderTopWidth === '0px' && name === 'field'
					? window.getComputedStyle( element.parentElement! )
					: own;
			styles[ `${ name }, ${ state }` ] = Object.fromEntries(
				[ ...properties, ...( state === 'focus' ? RING : [] ) ].map(
					( property ) => [
						property,
						( TEXT.includes( property ) ? own : edge )[
							property as 'color'
						],
					]
				)
			);
		}
	}
	return styles;
};

describe( 'The design of the login', () => {
	const { className } = document.body;
	const style = document.createElement( 'style' );
	style.textContent = '* { transition: none !important; }';

	const { innerWidth, innerHeight } = window;

	beforeEach( async () => {
		// On a small screen, the text of a field is larger.
		await page.viewport( 1000, 800 );
		document.head.append( style );
	} );
	afterEach( async () => {
		await page.viewport( innerWidth, innerHeight );
		style.remove();
		document.body.className = className;
	} );

	it( 'is the one of the components', async () => {
		const { unmount } = await render( <Components /> );
		const components = await read();
		await unmount();

		// Only now, because its rules are also for elements without a class.
		document.body.className = 'login js';
		const container = document.createElement( 'div' );
		container.innerHTML = LOGIN;
		document.body.append( container );
		const login = await read();
		container.remove();

		expect( login ).toEqual( components );
	} );
} );
