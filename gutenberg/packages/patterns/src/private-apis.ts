import { lock } from './lock-unlock';
import OverridesPanel from './components/overrides-panel';
import {
	default as CreatePatternModal,
	CreatePatternModalContents,
} from './components/create-pattern-modal';
import {
	default as DuplicatePatternModal,
	useDuplicatePatternProps,
} from './components/duplicate-pattern-modal';
import {
	default as CreateTemplatePartModal,
	CreateTemplatePartModalContents,
} from './components/create-template-part-modal';
import { isOverridableBlock } from './api';
import { applyChanges } from './api/pattern-options';
import {
	expandPatternPresets,
	getOptionPresets,
} from './api/pattern-option-presets';
import {
	getChoiceAttributes,
	getPatternOptions,
	withAttributes,
} from './api/pattern-choices';
import { getPatternRecord, getRecordBlocks } from './api/pattern-record';
import { applyPatternChanges, getPatternChanges } from './api/pattern-update';
import RenamePatternModal from './components/rename-pattern-modal';
import PatternsMenuItems from './components';
import RenamePatternCategoryModal from './components/rename-pattern-category-modal';
import PatternOptionsControls from './components/pattern-options-controls';
import ResetOverridesControl from './components/reset-overrides-control';
import CategorySelector from './components/category-selector';
import { useAddPatternCategory } from './private-hooks';
import {
	PATTERN_TYPES,
	PATTERN_DEFAULT_CATEGORY,
	PATTERN_USER_CATEGORY,
	EXCLUDED_PATTERN_SOURCES,
	PATTERN_SYNC_TYPES,
} from './constants';

export const privateApis = {};
lock( privateApis, {
	OverridesPanel,
	CreatePatternModal,
	CreatePatternModalContents,
	DuplicatePatternModal,
	CreateTemplatePartModal,
	CreateTemplatePartModalContents,
	isOverridableBlock,
	useDuplicatePatternProps,
	RenamePatternModal,
	PatternsMenuItems,
	RenamePatternCategoryModal,
	PatternOptionsControls,
	applyChanges,
	applyPatternChanges,
	expandPatternPresets,
	getOptionPresets,
	getPatternChanges,
	getChoiceAttributes,
	getPatternOptions,
	getPatternRecord,
	getRecordBlocks,
	withAttributes,
	ResetOverridesControl,
	useAddPatternCategory,
	CategorySelector,
	PATTERN_TYPES,
	PATTERN_DEFAULT_CATEGORY,
	PATTERN_USER_CATEGORY,
	EXCLUDED_PATTERN_SOURCES,
	PATTERN_SYNC_TYPES,
} );
