import { createContext } from 'preact';

/** What `data-wp-context` directives provide to the elements in them. */
export const context = createContext< any >( {
	client: Object.create( null ),
	server: Object.create( null ),
} );
