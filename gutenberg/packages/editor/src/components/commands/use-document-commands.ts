import { store as blockEditorStore } from '@wordpress/block-editor';
import { parse } from '@wordpress/blocks';
import type { CommandConfig, CommandLoaderHook } from '@wordpress/commands';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import { arrowLeft, arrowRight } from '@wordpress/icons';
import {
	PATTERN_POST_TYPE,
	TEMPLATE_PART_POST_TYPE,
	TEMPLATE_POST_TYPE,
} from '../../store/constants';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import useDocument, { getDocument } from '../document-field/use-document';
import type { DocumentSettings } from '../document-field/types';

interface UsedDocument {
	postType: string;
	postId: string | number;
}

interface ParsedBlock {
	name: string;
	attributes: { ref?: number | string; slug?: string; theme?: string };
	innerBlocks: ParsedBlock[];
}

interface EditedTemplate {
	blocks?: ParsedBlock[];
	content?: unknown;
}

const NOTHING: [] = [];

const flatten = ( blocks: ParsedBlock[] ): ParsedBlock[] =>
	blocks.flatMap( ( block ) => [ block, ...flatten( block.innerBlocks ) ] );

/**
 * Returns the template of the open document, and the parts and synced patterns in both, in the
 * order in which they are on the page.
 */
function useUsedDocuments(): UsedDocument[] {
	const { templateId, template, theme } = useSelect( ( select ) => {
		const { getCurrentPostType, getCurrentTemplateId } =
			select( editorStore );
		const id =
			getCurrentPostType() !== TEMPLATE_POST_TYPE &&
			getCurrentTemplateId();
		return {
			templateId: id || undefined,
			template: ( id
				? select( coreStore ).getEditedEntityRecord(
						'postType',
						TEMPLATE_POST_TYPE,
						id
					)
				: undefined ) as EditedTemplate | undefined,
			theme: select( coreStore ).getCurrentTheme()?.stylesheet,
		};
	}, [] );
	const blocks = useSelect(
		( select ) => select( editorStore ).getEditorBlocks() as ParsedBlock[],
		[]
	);
	return useMemo( () => {
		const templateBlocks =
			template?.blocks ??
			( typeof template?.content === 'string'
				? ( parse( template.content ) as ParsedBlock[] )
				: NOTHING );
		const used = new Map< string, UsedDocument >();
		const add = ( postType: string, postId: string | number ) =>
			used.set( `${ postType }-${ postId }`, { postType, postId } );
		if ( templateId ) {
			add( TEMPLATE_POST_TYPE, templateId );
		}
		flatten( [ ...templateBlocks, ...blocks ] ).forEach(
			( { name, attributes } ) => {
				if ( name === 'core/template-part' && attributes.slug ) {
					add(
						TEMPLATE_PART_POST_TYPE,
						`${ attributes.theme ?? theme }//${ attributes.slug }`
					);
				} else if ( name === 'core/block' && attributes.ref ) {
					add( PATTERN_POST_TYPE, attributes.ref );
				}
			}
		);
		return Array.from( used.values() );
	}, [ blocks, template?.blocks, template?.content, templateId, theme ] );
}

/**
 * The hook of the loader for the documents around the one that is open: the way back, and what it
 * uses. They open without leaving the editor.
 */
const useDocumentCommands: CommandLoaderHook = () => {
	const {
		postType,
		postId,
		isEditingSection,
		isPreviewMode,
		onNavigateToEntityRecord,
		onNavigateToPreviousEntityRecord,
		previousEntityRecords,
	} = useSelect( ( select ) => {
		const { getCurrentPostId, getCurrentPostType, getEditorSettings } =
			select( editorStore );
		const settings = getEditorSettings() as DocumentSettings;
		return {
			postType: getCurrentPostType(),
			postId: getCurrentPostId(),
			isEditingSection: !! unlock(
				select( blockEditorStore )
			).getEditedContentOnlySection(),
			isPreviewMode: settings.isPreviewMode,
			onNavigateToEntityRecord: settings.onNavigateToEntityRecord,
			onNavigateToPreviousEntityRecord:
				settings.onNavigateToPreviousEntityRecord,
			previousEntityRecords: settings.previousEntityRecords,
		};
	}, [] );
	const { stopEditingContentOnlySection } = unlock(
		useDispatch( blockEditorStore )
	);
	const used = useUsedDocuments();
	const titles = useSelect(
		( select ) =>
			used.map(
				( { postType: type, postId: id } ) =>
					getDocument( select, type, id ).title
			),
		[ used ]
	);
	const icons = useSelect(
		( select ) =>
			used.map(
				( { postType: type, postId: id } ) =>
					getDocument( select, type, id ).icon
			),
		[ used ]
	);
	const editable = useSelect(
		( select ) => {
			const { canUser } = select( coreStore );
			return used.map( ( { postType: name, postId: id } ) =>
				canUser( 'update', { kind: 'postType', name, id } )
			);
		},
		[ used ]
	);
	const isLoading = useSelect(
		( select ) => {
			const { hasFinishedResolution } = select( coreStore );
			return used.some(
				( { postType: name, postId: id } ) =>
					! hasFinishedResolution( 'getEditedEntityRecord', [
						'postType',
						name,
						id,
					] ) ||
					// `canUser()` stays undefined when its request is refused.
					! hasFinishedResolution( 'canUser', [
						'update',
						{ kind: 'postType', name, id },
					] )
			);
		},
		[ used ]
	);
	const { title } = useDocument( postType, postId );
	const previous = previousEntityRecords?.at( -1 );
	const { title: previousTitle } = useDocument(
		previous?.postType,
		previous?.postId
	);

	const commands = useMemo( () => {
		if ( isPreviewMode ) {
			return NOTHING;
		}
		const list: CommandConfig[] = [
			{
				name: `${ postType }-${ postId }`,
				label: title || __( 'No title' ),
				isCurrent: true,
				callback: ( { close } ) => close(),
			},
		];
		const goBack = isEditingSection
			? stopEditingContentOnlySection
			: onNavigateToPreviousEntityRecord;
		if ( goBack ) {
			const target = isEditingSection ? title : previousTitle;
			list.push( {
				name: 'core/switch-to-previous-entity',
				label:
					isEditingSection || previous
						? sprintf(
								/* translators: %s: The title of a post, a template or a pattern. */
								__( 'Back to %s' ),
								target || __( 'No title' )
							)
						: __( 'Back' ),
				icon: isRTL() ? arrowRight : arrowLeft,
				callback: ( { close } ) => {
					close();
					goBack();
				},
			} );
		}
		const kinds: Record< string, string > = {
			[ TEMPLATE_POST_TYPE ]: __( 'Template' ),
			[ TEMPLATE_PART_POST_TYPE ]: __( 'Template Part' ),
			[ PATTERN_POST_TYPE ]: __( 'Pattern' ),
		};
		used.forEach( ( document, index ) => {
			if (
				onNavigateToEntityRecord &&
				titles[ index ] &&
				editable[ index ]
			) {
				list.push( {
					name: `${ document.postType }-${ document.postId }`,
					label: titles[ index ],
					kind: kinds[ document.postType ],
					icon: icons[ index ] as CommandConfig[ 'icon' ],
					isUsedHere: true,
					callback: ( { close } ) => {
						close();
						onNavigateToEntityRecord( document );
					},
				} );
			}
		} );
		return list.map( ( command ) => ( {
			...command,
			category: 'edit' as const,
		} ) );
	}, [
		editable,
		icons,
		isEditingSection,
		isPreviewMode,
		onNavigateToEntityRecord,
		onNavigateToPreviousEntityRecord,
		postId,
		postType,
		previous,
		previousTitle,
		stopEditingContentOnlySection,
		title,
		titles,
		used,
	] );

	return { commands, isLoading };
};

export default useDocumentCommands;
