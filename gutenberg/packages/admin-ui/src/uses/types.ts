/**
 * What a list knows about the uses of an item: the field `used_by` in the REST
 * API. With `maybe` and `counting`, there can be uses that WordPress does not know.
 */
export interface UsedBySummary {
	state: 'used' | 'maybe' | 'none' | 'counting';
	/** How many places use it. */
	total: number;
	/** The number of places for each type. */
	counts: Record< string, number >;
	/** The same to show, such as "3 pages". */
	places: { type: string; label: string; url: string | null }[];
	/** What a template is for that WordPress chooses on its own. */
	rule: string | null;
	complete: boolean;
}

export interface Place {
	type: string;
	/** `null` for one that the user can't see. */
	id: number | string | null;
	title: string | null;
	url: string | null;
}

/** All that is known about the uses of an item, from `getUses()`. */
export interface Uses {
	state: UsedBySummary[ 'state' ];
	/** The state and the numbers in a sentence. */
	message: string;
	/** Only the numbers, such as "3 pages, 7 posts, and 1 template part". */
	where: string;
	total: number;
	items: Place[];
	/** Signs of uses. */
	maybe: ( Place & { reason: string } )[];
	/** Whether all content is counted. */
	complete: boolean;
}

export interface UsedByProps {
	/** The uses, `undefined` while they load, or `null` if nobody knows them. */
	usedBy?: UsedBySummary | null;
	/**
	 * Shows the names of the places. Needed for places without a list of their
	 * own, such as templates.
	 */
	onShowPlaces?: () => void;
	/**
	 * Only shows the first type of places, and how many there are of others, for a
	 * list without much space.
	 */
	isCompact?: boolean;
}

export interface UsesBeforeDeleteProps {
	items: {
		/** The post type, such as `wp_block`. */
		type: string;
		id: number | string;
		title: string;
	}[];
	/** What `useUsesOfItems()` returned. */
	uses?: ( Uses | null )[];
}

export interface UsesOfItemProps {
	type: string;
	id: number | string;
	limit?: number;
}

export interface UsesDialogProps {
	type: string;
	id: number | string;
	title: string;
	onClose: () => void;
}

export interface UsesListProps {
	uses: Uses;
	/** Shown above the names, instead of the message of the uses. */
	message?: string;
	/** How many names to show. */
	limit?: number;
}
