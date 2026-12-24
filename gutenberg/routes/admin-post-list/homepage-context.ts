import { createContext } from '@wordpress/element';
import type { ChosenPage, PageOption } from './types';

/** What the form of the homepage settings gets from the list that opened it. */
export const HomepageContext = createContext< {
	onClose: () => void;
	findPages: ( search: string ) => Promise< PageOption[] >;
	/** Saves the pages. Returns what is wrong, or nothing when they are saved. */
	save: (
		homepage: ChosenPage | null,
		posts: ChosenPage | null
	) => Promise< string | undefined >;
} >( {
	onClose: () => {},
	findPages: async () => [],
	save: async () => undefined,
} );
