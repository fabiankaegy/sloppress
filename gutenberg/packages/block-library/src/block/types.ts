import type { Block, BlockEditProps } from '@wordpress/blocks';

export interface BlockAttributes extends Record< string, unknown > {
	/** The ID of a `wp_block` post, or the slug of a registered pattern. */
	ref?: number | string;
	content?: Record< string, unknown >;
}

export interface PatternRecord {
	blocks?: Block[];
	content?: string | ( () => string ) | { raw?: string };
}

export interface ReusableBlockEditProps extends BlockEditProps< BlockAttributes > {
	__unstableParentLayout?: { type?: string };
}

export interface ReusableBlockControlProps {
	recordId?: number | string;
	canOverrideBlocks?: boolean;
	hasContent: boolean;
	handleEditOriginal?: () => void;
	resetContent: () => void;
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
