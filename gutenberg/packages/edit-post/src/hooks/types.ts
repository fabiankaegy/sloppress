export interface PostReference {
	postId: number | string;
	postType: string;
}

/** A document that the user came from. */
export interface PreviousPost extends PostReference {
	/** Goes back to it. */
	navigate: () => void;
}

export interface PostHistoryItem {
	post: PostReference;
	previousRenderingMode?: string;
	selectedBlockClientId?: string | null;
}

export type PostHistoryAction =
	| {
			type: 'push';
			steps?: undefined;
			post: PostReference;
			previousRenderingMode: string;
			selectedBlockClientId: string | null;
	  }
	| {
			type: 'pop';
			/** How many documents to go back. */
			steps: number;
			post?: undefined;
			previousRenderingMode?: undefined;
			selectedBlockClientId?: undefined;
	  };
