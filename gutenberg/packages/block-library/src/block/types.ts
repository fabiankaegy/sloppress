import type { Block, BlockEditProps } from '@wordpress/blocks';

export interface BlockAttributes extends Record< string, unknown > {
	/** The ID of a `wp_block` post, or the slug of a registered pattern. */
	ref?: number | string;
	content?: Record< string, unknown >;
	/** Values of the chosen options, by name. */
	options?: Record< string, string >;
	/** Serialized `core/slot` blocks. */
	slots?: string;
}

export interface PatternRecord {
	title?: string | { raw?: string };
	blocks?: Block[];
	content?: string | ( () => string ) | { raw?: string };
}

export interface ReusableBlockEditProps extends BlockEditProps< BlockAttributes > {
	__unstableParentLayout?: { type?: string };
}

export interface ReusableBlockControlProps {
	recordId?: number | string;
	canChangeInstance?: boolean;
	hasChanges: boolean;
	handleEditOriginal?: () => void;
	resetInstance: () => void;
}

export interface LegacyContentEntry {
	values?: Record< string, unknown >;
}

export interface V2BlockAttributes extends Record< string, unknown > {
	ref?: number;
	content?: Record< string, LegacyContentEntry >;
}

export interface V1BlockAttributes extends BlockAttributes {
	overrides?: Record< string, unknown >;
}
