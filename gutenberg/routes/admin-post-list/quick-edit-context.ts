/** The new values, by the ID of their field. */
export type Changes = Record< string, unknown >;

export interface QuickEditProblem {
	message: string;
	/** The messages for values that are not valid, by field. */
	fieldErrors?: Record< string, string >;
}

/** What the form of quick edit gets from the list that opened it. */
export interface QuickEditContext {
	/** Whether it shows. It is still there while it slides out, and while the server has not answered. */
	isOpen: boolean;
	/** Someone wants to close it. */
	onClose: () => void;
	/** Someone saves it, so the list shows again. The form comes back when the server refuses the changes. */
	onSubmit: () => Promise< void >;
	onRefused: () => void;
	/** Nobody needs it anymore. */
	onEnd: () => void;
	/** Whether there is something to lose. */
	onChange: ( hasChanges: boolean ) => void;
	/** Moves the focus back to the post in the list. */
	focusPost: () => void;
	/** Saves the changes, which the list shows until then. Returns what is wrong, or nothing when they are saved. */
	save: (
		ids: number[],
		changes: Changes,
		statusLabel?: string
	) => Promise< QuickEditProblem | undefined >;
}
