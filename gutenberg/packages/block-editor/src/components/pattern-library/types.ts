import type { ReactNode } from 'react';
import type { Block } from '@wordpress/blocks';
import type { ParsedBlockPattern } from '../../store/types';
import type { PatternCategory } from '../inserter/types';

export type PatternKind =
	'recent' | 'favorite' | 'component' | 'page' | 'section' | 'part';

/**
 * Patterns that are listed together, under one name.
 */
export interface PatternGroup {
	name: string;
	label: string;
	kind: PatternKind;
	patterns: ParsedBlockPattern[];
}

/** The chosen options of a component. Defaults are left out. */
export type OptionValues = Record< string, string >;

/** The chosen options of components, by the name of the pattern. */
export type PatternOptionValues = Record< string, OptionValues | undefined >;

/**
 * What the block library's controls for the options of a component take. The
 * editors pass the component as the `patternOptionsKey` setting.
 */
export interface PatternOptionsControlProps {
	/** What an instance of the pattern has as its `ref`. */
	patternRef: number | string;
	/** Blocks of the pattern, when they are known. */
	blocks?: Block[];
	values?: OptionValues;
	onChange: ( values: OptionValues | undefined ) => void;
	/** Shows only the colors, small enough for a card. */
	isCompact?: boolean;
	tabIndex?: number;
	/** Shown below the options, with the blocks once they are known. */
	children?: ( blocks: Block[] ) => ReactNode;
}

export interface PatternOptionsProps {
	pattern: ParsedBlockPattern;
	values?: OptionValues;
	onChange: ( name: string, values: OptionValues | undefined ) => void;
	isCompact?: boolean;
	tabIndex?: number;
	children?: PatternOptionsControlProps[ 'children' ];
}

export interface PatternThumbnailProps {
	/** The pattern, to remember its size. */
	pattern: ParsedBlockPattern;
	/** The blocks to show. */
	blocks: Block[];
	/** The options that the blocks have. */
	options?: OptionValues;
	/** Whether the blocks have other content than the pattern. */
	isReplacement?: boolean;
}

/** Returns the blocks to show for a pattern. */
export type GetPatternBlocks = (
	pattern: ParsedBlockPattern,
	options?: OptionValues
) => Block[];

export interface PatternGridProps {
	patterns: ParsedBlockPattern[];
	/** Accessible name of the list. */
	label: string;
	/** The narrowest that a column gets. */
	minColumnWidth: number;
	options: PatternOptionValues;
	/** Not set where options cannot be chosen. */
	onChangeOptions?: PatternOptionsProps[ 'onChange' ];
	onSelect: ( pattern: ParsedBlockPattern ) => void;
	/** Names of the selected patterns. Leave out for no selection. */
	selected?: string[];
	onPreview?: ( pattern: ParsedBlockPattern ) => void;
	/** Names of patterns. */
	favorites: string[];
	/** Not set where favorites cannot be stored. */
	onToggleFavorite?: ( name: string ) => void;
	isDraggable?: boolean;
	/** Called with the pattern under the mouse, and with `null` after it. */
	onHover?: ( pattern: ParsedBlockPattern | null ) => void;
	onDragStart?: () => void;
	/** Called after a pattern was dragged to a place where it can be. */
	onDropped?: ( pattern: ParsedBlockPattern ) => void;
	getBlocks?: GetPatternBlocks;
	/** Returns something to know about a pattern before choosing it. */
	getNote?: ( pattern: ParsedBlockPattern ) => string | undefined;
}

export interface PatternPreviewProps {
	pattern: ParsedBlockPattern;
	/** The registered categories, for their labels. */
	categories: PatternCategory[];
	options?: OptionValues;
	onChangeOptions: PatternOptionsProps[ 'onChange' ];
	isFavorite?: boolean;
	onToggleFavorite?: ( name: string ) => void;
	getBlocks?: GetPatternBlocks;
	/** Buttons for what can be done with the pattern. */
	children?: ReactNode;
}
