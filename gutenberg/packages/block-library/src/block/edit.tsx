import clsx from 'clsx';
import { useSelect, useDispatch } from '@wordpress/data';
import { useRef, useMemo, useState } from '@wordpress/element';
import { store as coreStore } from '@wordpress/core-data';
import {
	Placeholder,
	Spinner as WCSpinner,
	ToolbarButton,
	ToolbarGroup,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import {
	useInnerBlocksProps,
	RecursionProvider,
	useHasRecursion,
	useBlockProps,
	Warning,
	privateApis as blockEditorPrivateApis,
	store as blockEditorStore,
	BlockControls,
	InnerBlocks,
} from '@wordpress/block-editor';
import { privateApis as patternsPrivateApis } from '@wordpress/patterns';
import { getBlockBindingsSource, parse } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { decodeEntities } from '@wordpress/html-entities';
import { unlock } from '../lock-unlock';
import EditOriginalInspectorButton from '../utils/edit-original-inspector-button';
import PatternInstanceControls from './instance-controls';
import {
	createPatternInstance,
	getSlotOverrides,
	hasPatternCategories,
} from './instance';
import type { Overrides } from './instance';
import { getParentSlot } from './shared-options';
import type {
	PatternRecord,
	ReusableBlockControlProps,
	ReusableBlockEditProps,
} from './types';

const { useLayoutClasses } = unlock( blockEditorPrivateApis );
const { expandPatternPresets, getOptionPresets, isOverridableBlock } =
	unlock( patternsPrivateApis );

const fullAlignments = [ 'full', 'wide', 'left', 'right' ];

const useInferredLayout = (
	blocks: Block[],
	parentLayout?: { type?: string }
) => {
	const initialInferredAlignmentRef = useRef< 'full' | null | undefined >(
		undefined
	);

	return useMemo( () => {
		// Exit early if the pattern's blocks haven't loaded yet.
		if ( ! blocks?.length ) {
			return {};
		}

		let alignment = initialInferredAlignmentRef.current;

		// Only track the initial alignment so that temporarily removed
		// alignments can be reapplied.
		if ( alignment === undefined ) {
			const isConstrained = parentLayout?.type === 'constrained';
			const hasFullAlignment = blocks.some( ( block ) =>
				fullAlignments.includes( block.attributes.align as string )
			);

			alignment = isConstrained && hasFullAlignment ? 'full' : null;
			initialInferredAlignmentRef.current = alignment;
		}

		const layout = alignment ? parentLayout : undefined;

		return { alignment, layout };
	}, [ blocks, parentLayout ] );
};

function RecursionWarning() {
	const blockProps = useBlockProps();
	return (
		<div { ...blockProps }>
			<Warning>
				{ __( 'Block cannot be rendered inside itself.' ) }
			</Warning>
		</div>
	);
}

// Wrap the main Edit function for the pattern block with a recursion wrapper
// that allows short-circuiting rendering as early as possible, before any
// of the other effects in the block edit have run.
export default function ReusableBlockEditRecursionWrapper(
	props: ReusableBlockEditProps
) {
	const { ref } = props.attributes;
	const hasAlreadyRendered = useHasRecursion( ref );

	if ( hasAlreadyRendered ) {
		return <RecursionWarning />;
	}

	return (
		<RecursionProvider uniqueId={ ref }>
			<ReusableBlockEdit { ...props } />
		</RecursionProvider>
	);
}

function ReusableBlockControl( {
	recordId,
	canChangeInstance,
	hasChanges,
	handleEditOriginal,
	resetInstance,
}: ReusableBlockControlProps ) {
	const canUserEdit = useSelect(
		( select ) =>
			!! select( coreStore ).canUser( 'update', {
				kind: 'postType',
				name: 'wp_block',
				id: recordId,
			} ),
		[ recordId ]
	);

	return (
		<>
			{ canUserEdit && !! handleEditOriginal && (
				<BlockControls group="other">
					<ToolbarGroup>
						<ToolbarButton onClick={ handleEditOriginal }>
							{ __( 'Edit original' ) }
						</ToolbarButton>
					</ToolbarGroup>
				</BlockControls>
			) }

			{ canChangeInstance && (
				<BlockControls group="other">
					<ToolbarGroup>
						<ToolbarButton
							onClick={ resetInstance }
							disabled={ ! hasChanges }
						>
							{ __( 'Reset' ) }
						</ToolbarButton>
					</ToolbarGroup>
				</BlockControls>
			) }
		</>
	);
}

const EMPTY_OBJECT: Record< string, unknown > = {};
const EMPTY_ARRAY: Block[] = [];

function ReusableBlockEdit( {
	name,
	clientId,
	attributes,
	__unstableParentLayout: parentLayout,
	setAttributes,
}: ReusableBlockEditProps ) {
	const { ref, content, options, slots } = attributes;
	const { record, isResolving } = useSelect(
		( select ) => {
			// Prefer the `edit` record once it's loaded, for example by "Edit
			// original", so the pattern's edits and saves show up straight
			// away. core-data doesn't update `view` records.
			if (
				select( coreStore ).hasEntityRecord(
					'postType',
					'wp_block',
					ref
				)
			) {
				return {
					record: select( coreStore ).getEditedEntityRecord(
						'postType',
						'wp_block',
						ref
					) as PatternRecord | undefined,
					isResolving: false,
				};
			}
			// Otherwise use the `view` record, which every user who can read
			// the pattern can load, even if they can't edit it.
			const args: [
				string,
				string,
				number | string,
				{ context: string },
			] = [ 'postType', 'wp_block', ref!, { context: 'view' } ];
			const viewRecord = select( coreStore ).getEntityRecord(
				...args
			) as PatternRecord | undefined;
			return {
				record: viewRecord,
				// Not `isResolving`: resolution starts after a timeout, so on the
				// first render it'd read as missing and flash the warning.
				isResolving:
					! viewRecord &&
					! select( coreStore ).hasFinishedResolution(
						'getEntityRecord',
						args
					),
			};
		},
		[ ref ]
	);
	// The `view` record's content is an object with its raw value, the
	// `edit` record's is the raw value itself.
	const patternContent =
		typeof record?.content === 'object'
			? record.content?.raw
			: record?.content;
	const recordBlocks: Block[] = useMemo( () => {
		if ( record?.blocks ) {
			return record.blocks;
		}
		// Once the pattern is edited, its content is a function that
		// serializes its blocks, which are returned above.
		return typeof patternContent === 'string' && patternContent
			? parse( patternContent )
			: EMPTY_ARRAY;
	}, [ record?.blocks, patternContent ] );
	const optionPresets = useSelect(
		( select ) =>
			getOptionPresets( select( blockEditorStore ).getSettings() ),
		[]
	);
	const patternBlocks: Block[] = useMemo(
		() => expandPatternPresets( recordBlocks, optionPresets ),
		[ recordBlocks, optionPresets ]
	);
	const isMissing = ! isResolving && ! record;
	const [ instance ] = useState( createPatternInstance );
	const { sharedOptions, patterns } = useSelect(
		( select ) => ( {
			sharedOptions: getParentSlot( select, clientId )?.sharedOptions,
			patterns: hasPatternCategories( patternBlocks )
				? unlock( select( blockEditorStore ) ).getAllPatterns()
				: undefined,
		} ),
		[ clientId, patternBlocks ]
	);
	const instanceOptions = useMemo(
		() => ( sharedOptions ? { ...options, ...sharedOptions } : options ),
		[ options, sharedOptions ]
	);
	const slotOverrides = useMemo(
		() => getSlotOverrides( patternBlocks, content as Overrides ),
		[ patternBlocks, content ]
	);
	const blocks = instance.getBlocks( patternBlocks, slots, {
		options: instanceOptions,
		slotOverrides,
		patterns,
	} );

	const {
		__unstableMarkLastChangeAsPersistent,
		__unstableMarkNextChangeAsNotPersistent,
	} = useDispatch( blockEditorStore );

	const saveSlots = ( nextBlocks: Block[], isPersistent: boolean ) => {
		const nextSlots = instance.change( nextBlocks, isPersistent );
		if ( nextSlots === undefined ) {
			return;
		}
		if ( ! isPersistent ) {
			__unstableMarkNextChangeAsNotPersistent();
		}
		setAttributes( { slots: nextSlots } );
	};

	const {
		onNavigateToEntityRecord,
		hasPatternOverridesSource,
		supportedBlockTypesRaw,
	} = useSelect( ( select ) => {
		const { getSettings } = select( blockEditorStore );
		// For editing link to the site editor if the theme and user permissions support it.
		return {
			onNavigateToEntityRecord: getSettings().onNavigateToEntityRecord,
			hasPatternOverridesSource: !! getBlockBindingsSource(
				'core/pattern-overrides'
			),
			supportedBlockTypesRaw:
				getSettings().__experimentalBlockBindingsSupportedAttributes ||
				EMPTY_OBJECT,
		};
	}, [] );

	const canOverrideBlocks = useMemo( () => {
		const supportedBlockTypes = Object.keys( supportedBlockTypesRaw );
		const hasOverridableBlocks = (
			_blocks?: Block[]
		): boolean | undefined =>
			_blocks?.some( ( block ) => {
				if (
					supportedBlockTypes.includes( block.name ) &&
					isOverridableBlock( block )
				) {
					return true;
				}
				return hasOverridableBlocks( block.innerBlocks );
			} );
		return (
			hasPatternOverridesSource && hasOverridableBlocks( patternBlocks )
		);
	}, [ hasPatternOverridesSource, patternBlocks, supportedBlockTypesRaw ] );

	const { alignment, layout } = useInferredLayout( blocks, parentLayout );
	const layoutClasses = useLayoutClasses( { layout }, name );

	const title =
		typeof record?.title === 'object' ? record.title.raw : record?.title;
	const blockProps = useBlockProps( {
		// A page often has several patterns, and all are the same block.
		'aria-label': title
			? sprintf(
					/* translators: Accessibility text. %s: Title of a pattern. */
					__( 'Block: Pattern “%s”' ),
					decodeEntities( title )
				)
			: undefined,
		className: clsx(
			'block-library-block__reusable-block-container',
			layout && layoutClasses,
			{ [ `align${ alignment }` ]: alignment }
		),
	} );

	const innerBlocksProps = useInnerBlocksProps( blockProps, {
		layout,
		value: blocks,
		onInput: ( nextBlocks ) => saveSlots( nextBlocks, false ),
		onChange: ( nextBlocks ) => saveSlots( nextBlocks, true ),
		renderAppender: blocks?.length
			? undefined
			: InnerBlocks.ButtonBlockAppender,
	} );

	const handleEditOriginal = () => {
		onNavigateToEntityRecord!( {
			postId: ref!,
			postType: 'wp_block',
		} );
	};

	// The server registers the default of `content` as an empty array.
	const hasChanges =
		Object.keys( content ?? {} ).length > 0 || !! options || !! slots;
	const resetInstance = () => {
		if ( hasChanges ) {
			// Make sure any previous changes are persisted before resetting.
			__unstableMarkLastChangeAsPersistent();
			setAttributes( {
				content: undefined,
				options: undefined,
				slots: undefined,
			} );
		}
	};

	let children = null;

	if ( isMissing ) {
		children = (
			<Warning>
				{ typeof ref === 'string'
					? sprintf(
							/* translators: %s: Pattern slug. */
							__(
								'The pattern “%s” is missing. Its theme or plugin may have removed it. The content you entered here is kept, and shows again when the pattern is back.'
							),
							ref
						)
					: __( 'Block has been deleted or is unavailable.' ) }
			</Warning>
		);
	}

	if ( isResolving ) {
		children = (
			<Placeholder>
				<WCSpinner />
			</Placeholder>
		);
	}

	return (
		<>
			{ ! isResolving && ! isMissing && (
				<>
					<EditOriginalInspectorButton
						clientId={ clientId }
						postType="wp_block"
						postId={ ref }
					/>
					<ReusableBlockControl
						recordId={ ref }
						canChangeInstance={ canOverrideBlocks || hasChanges }
						hasChanges={ hasChanges }
						handleEditOriginal={
							onNavigateToEntityRecord
								? handleEditOriginal
								: undefined
						}
						resetInstance={ resetInstance }
					/>
					<PatternInstanceControls
						clientId={ clientId }
						patternBlocks={ patternBlocks }
						blocks={ blocks }
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				</>
			) }

			{ children === null ? (
				<div { ...innerBlocksProps } />
			) : (
				<div { ...blockProps }>{ children }</div>
			) }
		</>
	);
}
