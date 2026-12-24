import { createContext } from '@wordpress/element';
import type { ServerFunctions } from './types';

/** What the form of quick edit gets from the list that opened it. */
export const QuickEditContext = createContext< {
	onClose: () => void;
	onSaved: ( message: string ) => void;
	saveQuickEdit: ServerFunctions[ 'saveQuickEdit' ] | null;
} >( {
	onClose: () => {},
	onSaved: () => {},
	saveQuickEdit: null,
} );
