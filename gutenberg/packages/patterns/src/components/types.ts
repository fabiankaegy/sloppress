import type { ComponentProps } from 'react';
import type { Modal } from '@wordpress/components';
import type { Block as PatternRecord, Term } from '@wordpress/core-data';
import type {
	PatternChoice,
	PatternOptionDefinition,
} from '../api/pattern-options';
import type { BlockMetadata, PatternCategoryMap } from '../types';

/**
 * The modal props a modal component passes on to its `Modal`.
 */
type PassedModalProps = Partial<
	Omit< ComponentProps< typeof Modal >, 'children' >
>;

export interface AllowOverridesModalProps {
	placeholder?: string;
	initialName?: string;
	onClose: () => void;
	onSave: ( name: string ) => void;
}

export interface DisallowOverridesModalProps {
	onClose: () => void;
	onSave: () => void;
}

export interface CategorySelectorProps {
	categoryTerms: Array< string >;
	onChange: ( terms: Array< string > ) => void;
	categoryMap: PatternCategoryMap;
}

/**
 * The outcome of creating a pattern.
 */
export interface CreatePatternResult {
	pattern: PatternRecord< 'edit' >;
	categoryId: string;
}

export interface CreatePatternModalContentsProps {
	confirmLabel?: string;
	defaultCategories?: Array< string >;
	/**
	 * The serialized blocks of the pattern, or a function returning them.
	 */
	content?: string | ( () => string );
	onClose: () => void;
	onError?: () => void;
	onSuccess: ( result: CreatePatternResult ) => void;
	defaultSyncType?: string;
	defaultTitle?: string;
}

export interface CreatePatternModalProps extends CreatePatternModalContentsProps {
	className?: string;
	modalTitle?: string;
}

/**
 * A theme or user pattern to duplicate.
 */
export interface DuplicatedPattern {
	type: string;
	content?: CreatePatternModalContentsProps[ 'content' ];
	title: string | { raw: string };
	/**
	 * The core category names of a theme pattern.
	 */
	categories?: Array< string >;
	/**
	 * The category term IDs of a user pattern.
	 */
	wp_pattern_category?: Array< number >;
	wp_pattern_sync_status?: string;
}

/**
 * The core and user pattern categories.
 */
export interface PatternCategories {
	core?: Array< { name: string; label: string } >;
	user?: Array< { id: number; label: string } >;
}

export interface DuplicatePatternPropsOptions {
	pattern?: DuplicatedPattern | null;
	onSuccess?: ( result: Pick< CreatePatternResult, 'pattern' > ) => void;
}

/**
 * The props of `CreatePatternModal` that duplicate a pattern.
 */
export type DuplicatePatternProps = Pick<
	CreatePatternModalContentsProps,
	| 'content'
	| 'defaultCategories'
	| 'defaultSyncType'
	| 'defaultTitle'
	| 'onSuccess'
>;

export interface DuplicatePatternModalProps extends DuplicatePatternPropsOptions {
	onClose: () => void;
}

export interface RenamePatternModalProps extends PassedModalProps {
	onClose: () => void;
	onError?: () => void;
	onSuccess?: ( savedRecord: PatternRecord< 'edit' > ) => void;
	pattern: {
		id: number;
		type: string;
		title: string;
	};
}

export interface RenamePatternCategoryModalProps extends PassedModalProps {
	category: {
		id: number;
		slug: string;
		name: string;
	};
	existingCategories: {
		patternCategories: Array< { id?: number; label: string } >;
	};
	onClose: () => void;
	onError?: () => void;
	onSuccess?: ( savedRecord: Term< 'edit' > ) => void;
}

export interface PatternsMenuItemsProps {
	rootClientId?: string;
}

export interface PatternConvertButtonProps {
	/**
	 * Client ids of selected blocks.
	 */
	clientIds: Array< string >;
	/**
	 * ID of the currently selected top-level block.
	 */
	rootClientId?: string;
	/**
	 * Callback to close the block settings menu dropdown.
	 */
	closeBlockSettingsMenu: () => void;
}

export interface PatternsManageButtonProps {
	clientId: string;
	onClose?: () => void;
}

export interface PatternOverridesControlsProps {
	clientId: string;
	attributes: {
		metadata?: BlockMetadata;
		href?: string;
	};
	name: string;
	onChange: ( metadata: BlockMetadata ) => void;
}

export interface ResetOverridesControlProps {
	attributes: {
		metadata?: BlockMetadata;
	};
	clientId: string;
}

/**
 * The props that the controls for options and slots get from the block editor.
 */
export interface PatternOptionsProps {
	clientId: string;
	name: string;
	attributes: Record< string, unknown > & { metadata?: BlockMetadata };
}

export interface PatternOptionChangeSettings {
	/**
	 * Value of the choice to show after the change.
	 */
	show?: string;
	/**
	 * Value of the choice that the change removes.
	 */
	removed?: string;
	/**
	 * Whether other blocks that have the option stay as they are.
	 */
	isOnlyThisBlock?: boolean;
	/**
	 * Whether someone types. Such changes in a row are a single step to undo.
	 */
	isTyping?: boolean;
}

export interface PatternOptionItemProps {
	name: string;
	option: PatternOptionDefinition;
	/**
	 * Whether other blocks have the option too.
	 */
	isShared: boolean;
	onChange: (
		change: ( option: PatternOptionDefinition ) => PatternOptionDefinition,
		settings?: PatternOptionChangeSettings
	) => void;
	onRemove: () => void;
}

export interface AddPatternOptionModalProps {
	blockTitle: string;
	existingOptions: Array< { name: string; label: string } >;
	onAdd: (
		label: string,
		choices: Array< { label: string } & Partial< PatternChoice > >
	) => void;
	onJoin: ( name: string ) => void;
	/** The presets of the theme. */
	presets: Array< { name: string; label: string } >;
	onUsePreset: ( name: string ) => void;
	onClose: () => void;
}

/** A slot, as the author of a pattern defines it in the `metadata` of a container. */
export interface Slot {
	type: 'free' | 'repeat';
	name?: string;
	allowedBlocks?: string[];
	allowedPatterns?: string[];
	allowedPatternCategories?: string[];
	min?: number;
	max?: number;
	optional?: boolean;
	design?: boolean;
	/** Names of options that all patterns in the slot have in common. */
	sharedOptions?: string[];
}
