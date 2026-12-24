import type { Context } from './helpers';
import type { BaseEntityRecords as _BaseEntityRecords } from './base-entity-records';

declare module './base-entity-records' {
	export namespace BaseEntityRecords {
		// eslint-disable-next-line @typescript-eslint/no-unused-vars -- All records have a context.
		export interface Notice< C extends Context > {
			/**
			 * A name with a prefix, such as `my-plugin/key`.
			 */
			id: string;
			/**
			 * How important it is.
			 */
			status: 'error' | 'warning' | 'info' | 'success';
			/**
			 * What happened, as plain text.
			 */
			content: string;
			/**
			 * What it means, as plain text.
			 */
			details: string;
			/**
			 * What the user can do.
			 */
			actions: Array< { label: string; url: string } >;
			/**
			 * Whether the user can close it.
			 */
			isDismissible: boolean;
			/**
			 * Whether only the current user sees it.
			 */
			personal: boolean;
			/**
			 * When it was created or changed, as GMT.
			 */
			date: string;
		}
	}
}

export type Notice< C extends Context = 'edit' > =
	_BaseEntityRecords.Notice< C >;
