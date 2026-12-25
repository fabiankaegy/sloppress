import { expect, it } from 'vitest';
import { withPluginMessage } from '../plugin-message';

const message = {
	content: 'Post updated.',
	actions: [ { label: 'View post', url: '/post' } ],
	topic: 'post-form',
};

it( 'keeps the message without one of a plugin', () => {
	expect( withPluginMessage( message, null ) ).toBe( message );
} );

it( 'makes buttons of the links of a plugin', () => {
	expect(
		withPluginMessage(
			message,
			'Ticket &amp; seat <strong>saved</strong>. <a href="https://example.com/ticket?a=1&amp;b=2">View\n ticket</a>.'
		)
	).toEqual( {
		content: 'Ticket & seat saved.',
		actions: [
			{ label: 'View ticket', url: 'https://example.com/ticket?a=1&b=2' },
		],
		topic: 'post-form',
	} );
} );

it( 'has a text when everything is a link, and runs no script', () => {
	expect(
		withPluginMessage(
			message,
			'<a href="javascript:alert(1)">Ticket saved</a>'
		)
	).toEqual( {
		content: 'Ticket saved',
		actions: [],
		topic: 'post-form',
	} );
} );
