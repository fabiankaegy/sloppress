import { speak } from '@wordpress/a11y';
import { useEffect, useRef, useState } from '@wordpress/element';
import {
	NavigableToolbar,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { store as coreStore } from '@wordpress/core-data';
import {
	Popover as WCPopover,
	ToolbarButton,
	ToolbarDropdownMenu,
	ToolbarGroup,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import type { FieldAction } from '@wordpress/dataviews';
import { __ } from '@wordpress/i18n';
import { moreVertical } from '@wordpress/icons';
import { useShortcut } from '@wordpress/keyboard-shortcuts';
import { store as noticesStore } from '@wordpress/notices';
import { useFields } from '../../dataviews/fields-loader';
import { store as editorStore } from '../../store';

/**
 * Returns the actions of the title field, as controls for a toolbar.
 *
 * @return The controls. Empty when the title has no actions.
 */
function useTitleActions() {
	const { postType, item } = useSelect( ( select ) => {
		const { getCurrentPostType, getCurrentPostId } = select( editorStore );
		const type = getCurrentPostType()!;
		return {
			postType: type,
			item: select( coreStore ).getEditedEntityRecord(
				'postType',
				type,
				getCurrentPostId()!
			),
		};
	}, [] );
	const { fields } = useFields( { kind: 'postType', name: postType } );
	const { editPost } = useDispatch( editorStore );
	const { createErrorNotice } = useDispatch( noticesStore );
	const [ busyId, setBusyId ] = useState< string >();

	async function run( { id, callback }: FieldAction< any > ) {
		setBusyId( id );
		try {
			const title = await callback( { item } );
			if ( title !== undefined ) {
				editPost( { title } );
				speak( __( 'Title updated.' ) );
			}
		} catch ( error ) {
			createErrorNotice(
				( error as { message?: string } )?.message ||
					__( 'Something went wrong. Try again.' ),
				{ type: 'snackbar' }
			);
		}
		setBusyId( undefined );
	}

	const actions = fields.find( ( { id } ) => id === 'title' )?.actions ?? [];
	return actions
		.filter( ( { isEligible } ) => ! isEligible || isEligible( item ) )
		.map( ( action ) => ( {
			icon: action.icon,
			isBusy: action.id === busyId,
			isDisabled: !! busyId,
			key: action.id,
			onClick: () => run( action ),
			title: action.label,
		} ) );
}

/**
 * The buttons for the actions of the title. More than two are in a menu.
 *
 * @param props
 * @param props.controls The controls, see `useTitleActions`.
 */
function TitleActions( {
	controls,
}: {
	controls: ReturnType< typeof useTitleActions >;
} ) {
	return (
		<ToolbarGroup>
			{ controls.length > 2 ? (
				<ToolbarDropdownMenu
					controls={ controls }
					icon={ moreVertical }
					label={ __( 'Title actions' ) }
				/>
			) : (
				controls.map(
					( { icon, isBusy, isDisabled, key, onClick, title } ) => (
						<ToolbarButton
							key={ key }
							accessibleWhenDisabled
							disabled={ isDisabled }
							icon={ icon }
							isBusy={ isBusy }
							label={ icon ? title : undefined }
							onClick={ onClick }
						>
							{ icon ? undefined : title }
						</ToolbarButton>
					)
				)
			) }
		</ToolbarGroup>
	);
}

/**
 * The actions of the title in the toolbar of the Title block, which is the
 * title when the canvas shows the template.
 */
export function PostTitleActionsControls() {
	const controls = useTitleActions();
	return controls.length > 0 && <TitleActions controls={ controls } />;
}

function Toolbar( {
	onBlur,
	onFocus,
	title,
	toolbarRef,
}: {
	onBlur: () => void;
	onFocus: () => void;
	title: HTMLElement;
	toolbarRef: React.RefObject< HTMLDivElement | null >;
} ) {
	const controls = useTitleActions();
	const isHidden = useSelect(
		( select ) =>
			select( blockEditorStore ).isTyping() ||
			select( blockEditorStore ).getSettings().isDistractionFree,
		[]
	);
	const { stopTyping } = useDispatch( blockEditorStore );
	const [ focusOnMount, setFocusOnMount ] = useState( false );

	// Like the toolbar of a block, it is hidden while typing, and the shortcut
	// shows it and moves the focus there.
	useShortcut( 'core/block-editor/focus-toolbar', () => {
		setFocusOnMount( true );
		stopTyping();
	} );

	if ( isHidden || ! controls.length ) {
		return null;
	}

	return (
		<WCPopover
			animate={ false }
			anchor={ title }
			focusOnMount={ false }
			offset={ 8 }
			placement="top-start"
			resize={ false }
			variant="unstyled"
		>
			<div
				ref={ toolbarRef }
				className="editor-post-title-actions"
				onBlur={ onBlur }
				onFocus={ () => {
					setFocusOnMount( false );
					onFocus();
				} }
				onKeyDown={ ( event ) => {
					if ( event.key === 'Escape' ) {
						event.stopPropagation();
						title.focus();
					}
				} }
				role="presentation"
			>
				<NavigableToolbar
					aria-label={ __( 'Title tools' ) }
					focusOnMount={ focusOnMount }
				>
					<TitleActions controls={ controls } />
				</NavigableToolbar>
			</div>
		</WCPopover>
	);
}

/**
 * Shows the actions of the title in a toolbar, while the title or the toolbar
 * has the focus.
 *
 * @param props
 * @param props.title The element of the title.
 */
export default function PostTitleActionsToolbar( {
	title,
}: {
	title: HTMLElement | null;
} ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const toolbarRef = useRef< HTMLDivElement >( null );
	const timeoutRef = useRef< ReturnType< typeof setTimeout > >( undefined );

	function onFocus() {
		clearTimeout( timeoutRef.current );
		setIsOpen( true );
	}

	function onBlur() {
		clearTimeout( timeoutRef.current );
		// The next element has the focus after the event.
		timeoutRef.current = setTimeout( () => {
			const { current: toolbar } = toolbarRef;
			if ( ! toolbar?.contains( toolbar.ownerDocument.activeElement ) ) {
				setIsOpen( false );
			}
		} );
	}

	useEffect( () => {
		if ( ! title ) {
			return;
		}
		// The title of a new post has the focus already.
		if ( title.ownerDocument.activeElement === title ) {
			onFocus();
		}
		title.addEventListener( 'focus', onFocus );
		title.addEventListener( 'blur', onBlur );
		return () => {
			clearTimeout( timeoutRef.current );
			title.removeEventListener( 'focus', onFocus );
			title.removeEventListener( 'blur', onBlur );
		};
	}, [ title ] );

	return (
		isOpen &&
		title && (
			<Toolbar
				onBlur={ onBlur }
				// React also sends the focus of the menu here, which is
				// outside of the toolbar in the document.
				onFocus={ onFocus }
				title={ title }
				toolbarRef={ toolbarRef }
			/>
		)
	);
}
