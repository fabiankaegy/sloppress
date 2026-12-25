export interface PreviousDocument {
	postId: string | number;
	postType: string;
	navigate: () => void;
}

/** The settings of the editor that open other documents in its place. */
export interface DocumentSettings {
	isPreviewMode?: boolean;
	onNavigateToEntityRecord?: ( document: {
		postId: string | number;
		postType: string;
	} ) => void;
	/** Goes back to the last document. */
	onNavigateToPreviousEntityRecord?: () => void;
	/** The documents that people came from. Only the post editor has them. */
	previousEntityRecords?: PreviousDocument[];
}
