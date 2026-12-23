/** What `@wordpress/react-server` is in Node.js. */

import { registerClientReference, registerServerReference } from 'react-server-dom-webpack/server';

export const client = ( id, name ) =>
	registerClientReference(
		() => {
			throw new Error(
				`Attempted to call ${ name }() from the server but ${ name } is on the client. It's not possible to invoke a client function from the server, it can only be rendered as a Component or passed to props of a Client Component.`
			);
		},
		id,
		name
	);

export const server = ( fn, id, name ) => registerServerReference( fn, id, name );
