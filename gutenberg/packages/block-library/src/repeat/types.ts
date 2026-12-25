import type { Block, BlockBindingsSourceField } from '@wordpress/blocks';

/** What the list is connected to. */
export interface ListBinding {
	source: string;
	args?: Record< string, unknown >;
}

export interface RepeatAttributes extends Record< string, unknown > {
	/** The items. The value of a field, and never saved in the block. */
	items?: unknown;
	/** How many items show. All of them when empty. */
	maxItems?: number;
	layout?: { type?: string; [ key: string ]: unknown };
	metadata?: {
		bindings?: { items?: ListBinding; [ key: string ]: unknown };
		[ key: string ]: unknown;
	};
}

/** A list that the block can show. */
export interface ListOption {
	label: string;
	binding: ListBinding;
	fields: BlockBindingsSourceField[];
}

export interface ItemProps {
	blocks: Block[];
	/** Whether there is something to edit in the item. */
	canActivate: boolean;
	fields: BlockBindingsSourceField[];
	index: number;
	isActive: boolean;
	isEditable: boolean;
	activateItem: ( index: number, hasKeyboard: boolean ) => void;
	setItem: ( index: number, value: unknown ) => void;
	/** Undefined when the items are not known, as in a template. */
	value: unknown;
}
