/**
 * The fields of a list item that the edit actions read.
 */
export interface PostActionItem {
	id?: string | number;
	/** The slug of a theme pattern, which has no ID. */
	name?: string;
	type: string;
	status?: string;
	synced?: boolean;
}
