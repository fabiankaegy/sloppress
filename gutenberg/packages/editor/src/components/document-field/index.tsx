import clsx from 'clsx';
import type { MouseEvent } from 'react';
import { useEffect, useRef } from '@wordpress/element';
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
import { store as commandsStore } from '@wordpress/commands';
import { chevronLeftSmall, chevronRightSmall, symbol } from '@wordpress/icons';
import { store as coreStore } from '@wordpress/core-data';
import { usePrevious, useReducedMotion } from '@wordpress/compose';
import { decodeEntities } from '@wordpress/html-entities';
import { displayShortcut } from '@wordpress/keycodes';
import { __unstableStripHTML as stripHTML } from '@wordpress/dom';
import { store as editorStore } from '../../store';
import usePageTypeBadge from '../../utils/pageTypeBadge';
import { getStylesCanvasTitle } from '../styles-canvas';
import { unlock } from '../../lock-unlock';
import PluginDocumentBadge from '../plugin-document-badge';
import type { DocumentSettings } from './types';
import useDocument from './use-document';
import useEditedSectionDetails from '../document-bar/useEditedSectionDetails';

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
		<span className="editor-document-field__step">
			<WCButton
				className="editor-document-field__parent"
				onClick={ onNavigate }
				size="small"
				label={ sprintf(
					/* translators: %s: The title of a post, a template or a pattern. */
					__( 'Back to %s' ),
					title
				) }
				showTooltip={ false }
			>
				<span>{ title }</span>
			</WCButton>
			<span className="editor-document-field__separator" aria-hidden>
				/
			</span>
		</span>
	);
}

/**
 * Says what people edit: its icon, its name and its kind. It is a button that opens the command
 * palette over it, with the actions of the document and what it uses. In something that is part of
 * the document, such as a header or a pattern, it is a path that leads back.
 *
 * @example
 * ```jsx
 * <DocumentField />
 * ```
 *
 * @param props       The component props.
 * @param props.title A title for the document, defaulting to the document or template title currently being edited.
 * @param props.icon  An icon for the document, defaulting to the one of its post type.
 *
 * @return The field.
 */
export default function DocumentField( props: {
	title?: string;
	icon?: IconType;
} ) {
	// Get action to lock the pattern design
	const { stopEditingContentOnlySection } = unlock(
		useDispatch( blockEditorStore )
	);

	const { open } = useDispatch( commandsStore );
	const isPaletteOpen = useSelect(
		( select ) => select( commandsStore ).isOpen(),
		[]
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
		stylesheet,
	} = useSelect( ( select ) => {
		const { getCurrentPostType, getCurrentPostId, getEditorSettings } =
			select( editorStore );
		const {
			getCurrentTheme,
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
		const settings = getEditorSettings() as DocumentSettings;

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
				settings.onNavigateToPreviousEntityRecord,
			previousEntityRecords: settings.previousEntityRecords,
			stylesheet: getCurrentTheme()?.stylesheet,
			stylesCanvasTitle: getStylesCanvasTitle(
				getStylesPath(),
				getShowStylebook()
			),
		};
	}, [] );
	const document = useDocument( postType, postId );
	const isPart = unlockedPatternInfo?.type === 'template-part';
	const part = useDocument(
		'wp_template_part',
		isPart ? `${ stylesheet }//${ unlockedPatternInfo.patternName }` : ''
	);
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
		icon = isPart ? part.icon : symbol;
		isShared = unlockedPatternInfo.type !== 'pattern';
		kind = isPart ? __( 'Template Part' ) : __( 'Pattern' );
	} else if ( customTitle ) {
		title = customTitle;
		kind = stylesCanvasTitle && ! props.title ? kind : undefined;
	}
	const goBack =
		( unlockedPatternInfo && stopEditingContentOnlySection ) ||
		parents.at( -1 )?.navigate ||
		onNavigateToPreviousEntityRecord;

	const previousDepth = usePrevious( depth );
	const button = useRef< HTMLButtonElement >( null );
	useEffect( () => {
		// Another document has a new path. The focus must not get lost with the old one.
		const { activeElement, body } = button.current?.ownerDocument ?? {};
		if (
			previousDepth !== undefined &&
			depth !== previousDepth &&
			activeElement === body
		) {
			button.current?.focus();
		}
	}, [ depth, previousDepth ] );
	const slideFromEnd = isRTL() ? '-15%' : '15%';
	const slideFromStart = isRTL() ? '15%' : '-15%';

	if ( isNotFound ) {
		return (
			<div className="editor-document-field">
				<WCText>{ __( 'Document not found' ) }</WCText>
			</div>
		);
	}

	function openPalette( event: MouseEvent< HTMLElement > ) {
		// Safari does not do it, and the focus has to come back here.
		event.currentTarget.focus();
		void open();
	}

	return (
		<div
			className={ clsx( 'editor-document-field', {
				'has-parent': depth > 0,
				'has-back-button': hasBackButton && ! unlockedPatternInfo,
			} ) }
		>
			{ goBack && (
				<WCButton
					className="editor-document-field__back"
					icon={ isRTL() ? chevronRightSmall : chevronLeftSmall }
					label={ __( 'Back' ) }
					onClick={ () => goBack() }
					size="small"
				/>
			) }
			<motion.div
				className="editor-document-field__path"
				// Force entry animation when people go into something, or back out of it.
				key={ depth }
				initial={
					previousDepth === undefined
						? false // Don't show entry animation when it mounts.
						: {
								opacity: 0,
								x:
									depth > previousDepth
										? slideFromEnd
										: slideFromStart,
							}
				}
				// No transform may stay, because the button covers the field and not only this.
				animate={ { opacity: 1, x: 0 } }
				transition={ isReducedMotion ? { duration: 0 } : undefined }
			>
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
				<WCButton
					ref={ button }
					__next40pxDefaultSize
					className={ clsx( 'editor-document-field__document', {
						'is-shared': isShared,
					} ) }
					data-command-palette="open"
					description={ __( 'Open another page or find a command' ) }
					aria-haspopup="dialog"
					aria-expanded={ isPaletteOpen }
					onClick={ openPalette }
				>
					<WCIcon icon={ props.icon ?? icon } size={ 20 } />
					<WCText
						className="editor-document-field__title"
						size="body"
						as="h1"
						color="inherit"
					>
						<span className="editor-document-field__post-title">
							{ stripHTML( title ) || __( 'No title' ) }
						</span>
						{ kind && (
							<span className="editor-document-field__post-type-label">
								{ kind }
							</span>
						) }
						{ ! unlockedPatternInfo && ! stylesCanvasTitle && (
							<PluginDocumentBadge.BarSlot />
						) }
					</WCText>
				</WCButton>
			</motion.div>
			<kbd className="editor-document-field__shortcut" aria-hidden>
				{ displayShortcut.primary( 'k' ) }
			</kbd>
		</div>
	);
}
