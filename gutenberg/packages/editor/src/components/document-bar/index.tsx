import clsx from 'clsx';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import { useSelect, useDispatch } from '@wordpress/data';
import {
	Button as WCButton,
	Icon as WCIcon,
	__experimentalText as WCText,
	__unstableMotion as motion,
	type IconType,
} from '@wordpress/components';
import { store as blockEditorStore } from '@wordpress/block-editor';
import {
	chevronDown,
	chevronLeftSmall,
	chevronRightSmall,
	symbol,
} from '@wordpress/icons';
import { store as coreStore } from '@wordpress/core-data';
import { usePrevious, useReducedMotion } from '@wordpress/compose';
import { decodeEntities } from '@wordpress/html-entities';
import { __unstableStripHTML as stripHTML } from '@wordpress/dom';
import { store as editorStore } from '../../store';
import usePageTypeBadge from '../../utils/pageTypeBadge';
import { getStylesCanvasTitle } from '../styles-canvas';
import { unlock } from '../../lock-unlock';
import PluginDocumentBadge from '../plugin-document-badge';
import PostActions from '../post-actions';
import type { OnActionPerformed } from '../post-actions/types';
import DocumentSwitcher, { type PreviousDocument } from './document-switcher';
import useDocument from './use-document';
import useEditedSectionDetails from './useEditedSectionDetails';

/**
 * A document that the current one is part of, or that people came from.
 *
 * @param props            The component props.
 * @param props.postType   The post type.
 * @param props.postId     The ID.
 * @param props.onNavigate Goes back to it.
 */
function DocumentParent( {
	postType,
	postId,
	onNavigate,
}: {
	postType?: string | null;
	postId?: string | number | null;
	onNavigate: () => void;
} ) {
	const title = useDocument( postType, postId ).title || __( 'No title' );
	return (
		<div className="editor-document-bar__step">
			<WCButton
				className="editor-document-bar__parent"
				onClick={ onNavigate }
				size="compact"
				label={ sprintf(
					/* translators: %s: The title of a post, a template or a pattern. */
					__( 'Back to %s' ),
					title
				) }
				showTooltip={ false }
			>
				{ /* Only visible without room for the name. */ }
				<WCIcon
					icon={ isRTL() ? chevronRightSmall : chevronLeftSmall }
				/>
				<span>{ title }</span>
			</WCButton>
			<WCIcon
				className="editor-document-bar__separator"
				icon={ isRTL() ? chevronLeftSmall : chevronRightSmall }
			/>
		</div>
	);
}

/**
 * Says what people edit: its icon, its name and its kind. The name opens a list of other
 * documents, and the button next to it has the actions. In something that is part of the
 * document, such as a header or a pattern, it is a path that leads back.
 *
 * @example
 * ```jsx
 * <DocumentBar />
 * ```
 *
 * @param props                   The component props.
 * @param props.title             A title for the document, defaulting to the document or template title currently being edited.
 * @param props.icon              An icon for the document, defaulting to the one of its post type.
 * @param props.onActionPerformed Called after an action, such as when the document was moved to the trash.
 *
 * @return The rendered DocumentBar component.
 */
export default function DocumentBar( props: {
	title?: string;
	icon?: IconType;
	onActionPerformed?: OnActionPerformed;
} ) {
	// Get action to lock the pattern design
	const { stopEditingContentOnlySection } = unlock(
		useDispatch( blockEditorStore )
	);

	// Get details about the currently edited content-only section
	const unlockedPatternInfo = useEditedSectionDetails();

	const {
		postId,
		postType,
		postTypeLabel,
		isNotFound,
		onNavigateToPreviousEntityRecord,
		previousEntityRecords,
		stylesCanvasTitle,
	} = useSelect( ( select ) => {
		const { getCurrentPostType, getCurrentPostId, getEditorSettings } =
			select( editorStore );
		const {
			getEditedEntityRecord,
			getPostType,
			isResolving: isResolvingSelector,
		} = select( coreStore );
		const _postType = getCurrentPostType();
		const _postId = getCurrentPostId();

		// Check if styles canvas is active and get its title
		const { getStylesPath, getShowStylebook } = unlock(
			select( editorStore )
		);
		const settings = getEditorSettings();

		return {
			postId: _postId,
			postType: _postType,
			postTypeLabel: getPostType( _postType! )?.labels?.singular_name,
			isNotFound:
				! getEditedEntityRecord( 'postType', _postType!, _postId! ) &&
				! isResolvingSelector( 'getEditedEntityRecord', [
					'postType',
					_postType,
					_postId,
				] ),
			onNavigateToPreviousEntityRecord:
				settings.onNavigateToPreviousEntityRecord as
					( () => void ) | undefined,
			previousEntityRecords: settings.previousEntityRecords as
				PreviousDocument[] | undefined,
			stylesCanvasTitle: getStylesCanvasTitle(
				getStylesPath(),
				getShowStylebook()
			),
		};
	}, [] );
	const document = useDocument( postType, postId );
	const pageTypeBadge = usePageTypeBadge( postId! );
	const isReducedMotion = useReducedMotion();

	const parents = previousEntityRecords ?? [];
	// The site editor does not know the name of the document that people came from.
	const hasBackButton =
		!! onNavigateToPreviousEntityRecord && ! parents.length;
	const depth =
		parents.length +
		Number( hasBackButton ) +
		Number( !! unlockedPatternInfo );

	const customTitle = props.title || stylesCanvasTitle;
	let { title, icon, isShared } = document;
	let kind: string | false | undefined =
		pageTypeBadge ||
		( postTypeLabel ? decodeEntities( postTypeLabel ) : undefined );
	if ( unlockedPatternInfo ) {
		title = unlockedPatternInfo.patternTitle ?? '';
		icon = unlockedPatternInfo.icon ?? symbol;
		isShared = unlockedPatternInfo.type !== 'pattern';
		kind =
			unlockedPatternInfo.type === 'template-part'
				? __( 'Template Part' )
				: __( 'Pattern' );
	} else if ( customTitle ) {
		title = customTitle;
		kind = stylesCanvasTitle && ! props.title ? kind : undefined;
	}
	// Only the document itself has actions, and only it can be left for another one.
	const isDocument = ! unlockedPatternInfo && ! customTitle;

	const previousDepth = usePrevious( depth );
	const slideFromEnd = isRTL() ? 'translateX(-15%)' : 'translateX(15%)';
	const slideFromStart = isRTL() ? 'translateX(15%)' : 'translateX(-15%)';

	if ( isNotFound ) {
		return (
			<div className="editor-document-bar">
				<WCText>{ __( 'Document not found' ) }</WCText>
			</div>
		);
	}

	const name = (
		<>
			<WCIcon
				className={ clsx( 'editor-document-bar__icon', {
					'is-shared': isShared,
				} ) }
				icon={ props.icon ?? icon }
			/>
			<WCText
				className="editor-document-bar__title"
				size="body"
				as="h1"
				color="inherit"
			>
				<span className="editor-document-bar__post-title">
					{ stripHTML( title ) || __( 'No title' ) }
				</span>
				{ kind && (
					<span className="editor-document-bar__post-type-label">
						<span aria-hidden="true">·</span> { kind }
					</span>
				) }
				{ ! unlockedPatternInfo && ! stylesCanvasTitle && (
					<PluginDocumentBadge.BarSlot />
				) }
			</WCText>
		</>
	);

	return (
		<div className="editor-document-bar">
			<motion.div
				className="editor-document-bar__path"
				// Force entry animation when people go into something, or back out of it.
				key={ depth }
				initial={
					previousDepth === undefined
						? false // Don't show entry animation when DocumentBar mounts.
						: {
								opacity: 0,
								transform:
									depth > previousDepth
										? slideFromEnd
										: slideFromStart,
							}
				}
				animate={ { opacity: 1, transform: 'translateX(0%)' } }
				transition={ isReducedMotion ? { duration: 0 } : undefined }
			>
				{ hasBackButton && ! unlockedPatternInfo && (
					<WCButton
						className="editor-document-bar__back"
						icon={ isRTL() ? chevronRightSmall : chevronLeftSmall }
						onClick={ () => onNavigateToPreviousEntityRecord() }
						size="compact"
					>
						{ __( 'Back' ) }
					</WCButton>
				) }
				{ parents.map( ( parent, index ) => (
					<DocumentParent
						key={ index }
						postType={ parent.postType }
						postId={ parent.postId }
						onNavigate={ parent.navigate }
					/>
				) ) }
				{ unlockedPatternInfo && (
					<DocumentParent
						postType={ postType }
						postId={ postId }
						onNavigate={ stopEditingContentOnlySection }
					/>
				) }
				{ isDocument ? (
					<DocumentSwitcher>{ name }</DocumentSwitcher>
				) : (
					<div className="editor-document-bar__document">
						{ name }
					</div>
				) }
				{ isDocument && (
					<PostActions
						postType={ postType! }
						postId={ postId! }
						onActionPerformed={ props.onActionPerformed }
						trigger={
							<WCButton
								className="editor-document-bar__actions"
								icon={ chevronDown }
								label={ __( 'Document menu' ) }
								size="compact"
								accessibleWhenDisabled
							/>
						}
					/>
				) }
			</motion.div>
		</div>
	);
}
