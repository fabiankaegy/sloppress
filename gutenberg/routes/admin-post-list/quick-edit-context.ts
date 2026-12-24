import { createContext } from '@wordpress/element';

/** The new values, by the ID of their field. */
export type Changes = Record< string, unknown >;

export interface QuickEditProblem {
	message: string;
	/** The messages for values that are not valid, by field. */
	fieldErrors?: Record< string, string >;
}

/** What the form of quick edit gets from the list that opened it. */
export const QuickEditContext = createContext< {
	onClose: () => void;
	/** The form does not show anymore, so the focus goes back to where it was. */
	onHide: () => void;
	/** Saves the changes, which the list shows until then. Returns what is wrong, or nothing when they are saved. */
	save: (
		ids: number[],
		changes: Changes,
		statusLabel?: string
	) => Promise< QuickEditProblem | undefined >;
} >( {
	onClose: () => {},
	onHide: () => {},
	save: async () => undefined,
} );
