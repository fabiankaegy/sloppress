import type { Block } from '@wordpress/blocks';
import type { BlockPattern } from '../../store/types';

/**
 * A pattern in the list, with its parsed blocks.
 */
export interface BlockPatternsListPattern extends Pick<
	BlockPattern,
	'title' | 'description' | 'type' | 'syncStatus' | 'synced'
> {
	/** Template patterns carry the template's string ID. */
	id?: number | string;
	name: string;
	blocks: Block[];
	viewportWidth?: number;
}

/**
 * The callbacks receive the pattern objects the list was given.
 */
export type OnClickPattern<
	P extends BlockPatternsListPattern = BlockPatternsListPattern,
> = ( pattern: P, blocks: Block[] ) => void;

export type OnHoverPattern<
	P extends BlockPatternsListPattern = BlockPatternsListPattern,
> = ( pattern: P | null ) => void;

export interface BlockPatternsListProps<
	P extends BlockPatternsListPattern = BlockPatternsListPattern,
> {
	blockPatterns: Array< P >;
	onClickPattern: OnClickPattern< P >;
	onHover?: OnHoverPattern< P >;
	isDraggable?: boolean;
	label?: string;
	minColumnWidth?: number;
}
