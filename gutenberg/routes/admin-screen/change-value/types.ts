import type { ScreenData } from '@wordpress/routes-admin-app';

/** One place that has the value. See `WP_Value_Places::find()`. */
export interface Place {
	id: string;
	/** The name of the block, or "Title". */
	whereLabel?: string;
	/** How the value is written there. */
	written: string;
	sentence: string;
	/** Where the value starts in the sentence. It is not in there when nobody sees it, such as the address of a link. */
	position?: number;
	/** What comes before it, when there is no sentence, such as a heading. */
	before?: string;
	/** Why it is not chosen from the start. */
	reason?: string;
	/** Why it can not be changed here. */
	blocked?: string;
}

/** What has the value: a post, a pattern, or a site fact. */
export interface Item {
	type: string;
	id: string | number;
	title: string;
	typeLabel: string;
	/** Where people edit it. */
	url: string | null;
	/** Where visitors see it. */
	viewUrl: string | null;
	/** Where a pattern or a template shows up. */
	shown_in?: string;
	places?: Place[];
	/** For something that only a person can change. */
	reason?: string;
}

export interface Found {
	check: string;
	items: Item[];
	elsewhere: Item[];
}

/** What stayed as it is. */
export type Other = Pick< Item, 'type' | 'id' | 'title' | 'reason' >;

/** What a change did. */
export interface Change {
	id: string;
	/** Such as “Changed “240 €” to “265 €””. */
	title?: string;
	/** How many places. The server only knows the items of an older one. */
	placeCount?: number;
	itemCount: number;
	isUndone: boolean;
	others: Other[];
	/** How many there are. Only the first ones are in the list. */
	otherCount: number;
}

export interface ChangeValueData extends ScreenData {
	find: string;
	change: {
		id: string;
		title: string;
		count: number;
		isUndone: boolean;
	} | null;
}
