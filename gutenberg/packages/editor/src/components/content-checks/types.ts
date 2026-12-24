import type { ComponentType } from 'react';
import type { Block as BlockWithUnknownAttributes } from '@wordpress/blocks';
import type {
	dispatch as globalDispatch,
	select as globalSelect,
} from '@wordpress/data';
import type { MarkRange } from '../plugin-canvas-mark/use-text-highlight';

export type Block = BlockWithUnknownAttributes< Record< string, any > >;
export type Select = typeof globalSelect;

export interface ContentProblemAction {
	label: string;
	/** Returns the attributes that fix the problem, or fixes it in another way. */
	callback?: (
		block: Block,
		registry: { select: Select; dispatch: typeof globalDispatch }
	) => Record< string, any > | void;
	/** Opens a page in a new tab, instead of a callback. */
	href?: string;
}

export interface ContentProblem {
	/** What is wrong, in one sentence. */
	message: string;
	/** The text in the block that it is about. */
	text?: string;
	/** The position of that text. */
	range?: MarkRange;
	/** Buttons that fix it. */
	actions?: ContentProblemAction[];
}

export interface ContentCheckEditProps {
	attributes: Record< string, any >;
	clientId: string;
	setAttributes: ( attributes: Record< string, any > ) => void;
}

export interface ContentCheckSettings {
	blockTypes?: string[];
	check: (
		block: Block,
		select: Select
	) => ContentProblem | ContentProblem[] | false | null | undefined | 0 | '';
	edit?: ComponentType< ContentCheckEditProps >;
}

export interface ContentCheck extends ContentCheckSettings {
	name: string;
	/**
	 * Runs once before the blocks. When it returns something else than before, the check
	 * runs again for all blocks. Only the checks of core have it.
	 */
	prepare?: ( blocks: Block[], select: Select ) => unknown;
}

export interface FoundProblem extends ContentProblem {
	key: string;
	clientId: string;
	check: ContentCheck;
}
