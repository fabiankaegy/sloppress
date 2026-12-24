import { CheckboxControl as WCCheckboxControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useState, useMemo, useEffect } from '@wordpress/element';
import {
	store as blockEditorStore,
	privateApis as blockEditorPrivateApis,
} from '@wordpress/block-editor';
import { useSelect, useDispatch } from '@wordpress/data';
import type { SelectFunction } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import type { Block } from '@wordpress/blocks';
import { store as preferencesStore } from '@wordpress/preferences';
import { store as interfaceStore } from '@wordpress/interface';
import {
	ATTACHMENT_POST_TYPE,
	TEMPLATE_POST_TYPE,
	TEMPLATE_PART_POST_TYPE,
} from '../../store/constants';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

const { PatternLibraryModal } = unlock( blockEditorPrivateApis );

interface StartPattern {
	name: string;
	title: string;
	blocks: Block[];
	content: string;
	categories?: string[];
	postTypes?: string[];
	[ key: string ]: unknown;
}

// Where the content of the post is, which can be in its template.
const getContentClientId = ( select: SelectFunction ) =>
	select( editorStore ).getRenderingMode() === 'post-only'
		? ''
		: select( blockEditorStore ).getBlocksByName(
				'core/post-content'
			)?.[ 0 ];

/**
 * Returns the patterns that can start the current post.
 *
 * @return The start patterns.
 */
export function useStartPatterns(): StartPattern[] {
	// A pattern is a start pattern if it includes 'core/post-content' in its blockTypes,
	// and it has no postTypes declared and the current post type is page or if
	// the current post type is part of the postTypes declared.
	const { blockPatternsWithPostContentBlockType, postType } = useSelect(
		( select ) => {
			const { getPatternsByBlockTypes } = select( blockEditorStore );
			const { getCurrentPostType } = select( editorStore );
			return {
				blockPatternsWithPostContentBlockType: getPatternsByBlockTypes(
					'core/post-content',
					getContentClientId( select )
				) as StartPattern[] | undefined,
				postType: getCurrentPostType(),
			};
		},
		[]
	);

	return useMemo( () => {
		if ( ! blockPatternsWithPostContentBlockType?.length ) {
			return [];
		}

		/*
		 * Filter patterns without postTypes declared if the current postType is page
		 * or patterns that declare the current postType in its post type array.
		 */
		return blockPatternsWithPostContentBlockType.filter( ( pattern ) => {
			return (
				( postType === 'page' && ! pattern.postTypes ) ||
				( Array.isArray( pattern.postTypes ) &&
					pattern.postTypes.includes( postType! ) )
			);
		} );
	}, [ postType, blockPatternsWithPostContentBlockType ] );
}

function StartPageOptionsModal( { onClose }: { onClose: () => void } ) {
	const [ showStartPatterns, setShowStartPatterns ] = useState( true );
	const { set: setPreference } = useDispatch( preferencesStore );
	const startPatterns = useStartPatterns();
	const starters = useMemo(
		() => startPatterns.map( ( { name } ) => name ),
		[ startPatterns ]
	);
	const rootClientId = useSelect( getContentClientId, [] );

	if ( ! starters.length ) {
		return null;
	}

	return (
		<PatternLibraryModal
			rootClientId={ rootClientId }
			starters={ starters }
			footer={
				<WCCheckboxControl
					checked={ showStartPatterns }
					label={ __( 'Always show starter patterns for new pages' ) }
					onChange={ setShowStartPatterns }
				/>
			}
			onClose={ () => {
				onClose();
				setPreference(
					'core',
					'enableChoosePatternModal',
					showStartPatterns
				);
			} }
		/>
	);
}

export default function StartPageOptions() {
	const [ isOpen, setIsOpen ] = useState( false );
	const { isEditedPostEmpty } = useSelect( editorStore );
	const { getEntityRecordNonTransientEdits } = useSelect( coreStore );
	const { isModalActive } = useSelect( interfaceStore );
	const { enabled, postType, postId, isWelcomeGuideActive } = useSelect(
		( select ) => {
			const { getCurrentPostId, getCurrentPostType } =
				select( editorStore );
			const choosePatternModalEnabled = select( preferencesStore ).get(
				'core',
				'enableChoosePatternModal'
			);
			const currentPostType = getCurrentPostType();
			return {
				postType: currentPostType,
				postId: getCurrentPostId(),
				// Read reactively so that dismissing the guide re-renders this
				// component and shows the queued modal.
				isWelcomeGuideActive: unlock(
					select( editorStore )
				).isWelcomeGuideOpen(),
				enabled:
					choosePatternModalEnabled &&
					ATTACHMENT_POST_TYPE !== currentPostType &&
					TEMPLATE_POST_TYPE !== currentPostType &&
					TEMPLATE_PART_POST_TYPE !== currentPostType,
			};
		},
		[]
	);

	// Note: The `postId` ensures the effect re-runs when pages are switched without remounting the component.
	// Examples: changing pages in the List View, creating a new page via Command Palette.
	useEffect( () => {
		// Read non-transient edits directly. `isEditedPostDirty` /
		// `hasEditsForEntityRecord` also return true while the CRDT
		// sync manager's phantom save (fired off `receiveEntityRecords`
		// at boot) is in flight, which would suppress the modal.
		const hasEdits =
			Object.keys(
				getEntityRecordNonTransientEdits(
					'postType',
					postType!,
					postId!
				) ?? {}
			).length > 0;
		const isFreshPage = ! hasEdits && isEditedPostEmpty();
		// Prevents immediately opening when features is enabled via preferences modal.
		const isPreferencesModalActive = isModalActive( 'editor/preferences' );
		if ( ! enabled || ! isFreshPage || isPreferencesModalActive ) {
			return;
		}

		// Open the modal after the initial render for a new page.
		setIsOpen( true );
	}, [
		enabled,
		postType,
		postId,
		getEntityRecordNonTransientEdits,
		isEditedPostEmpty,
		isModalActive,
	] );

	// In the admin app, people can write before the editor is there. They have started
	// already, and the modal would be on top of what they write.
	const isStarted = useSelect(
		( select ) => {
			const {
				getEditedPostAttribute,
				isEditedPostEmpty: isCurrentPostEmpty,
			} = select( editorStore );
			return (
				isOpen &&
				enabled &&
				( !! getEditedPostAttribute( 'title' ) ||
					! isCurrentPostEmpty() )
			);
		},
		[ isOpen, enabled ]
	);
	useEffect( () => {
		if ( isStarted ) {
			setIsOpen( false );
		}
	}, [ isStarted ] );

	// Checked at render rather than in the effect above. The welcome guide
	// registers itself from its own effect, which can run after this one, so a
	// check in the effect could miss the guide and open on top of it. Checking
	// here doesn't depend on that order: the modal stays queued while a guide is
	// registered and appears once it is dismissed.
	// A template can open in place of an empty post, so `enabled` matters here too.
	if ( ! isOpen || ! enabled || isStarted || isWelcomeGuideActive ) {
		return null;
	}

	return <StartPageOptionsModal onClose={ () => setIsOpen( false ) } />;
}
