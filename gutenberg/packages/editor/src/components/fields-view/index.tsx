import clsx from 'clsx';
import { RecordForm, type Form } from '@wordpress/dataviews';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEvent } from '@wordpress/compose';
import { useEffect, useRef, useState } from '@wordpress/element';
import { addFilter, removeFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { formInput } from '@wordpress/icons';
import { store as preferencesStore } from '@wordpress/preferences';
import { inertValue } from '@wordpress/react-inert-value';
import type { ReactNode } from 'react';
import { store as editorStore } from '../../store';
import type { FieldsViewSetting } from '../../store/utils/fields-view';
import { unlock } from '../../lock-unlock';
import usePostRecordForm from '../post-record-form';

const LIVE_STATUSES = [ 'publish', 'private', 'future' ];

/**
 * Shows the template in the canvas while the fields are open, because it is what
 * shows the fields. Whoever chose to hide the template does not get it.
 *
 * The template stays when the canvas opens, so that it is the page that was next
 * to the fields.
 *
 * @param isActive Whether the fields are open.
 * @param postType The post type.
 */
function useTemplateInCanvas( isActive: boolean, postType: string ) {
	const isMissing = useSelect(
		( select ) => {
			const { getCurrentTemplateId, getRenderingMode } =
				select( editorStore );
			if (
				! isActive ||
				! getCurrentTemplateId() ||
				getRenderingMode() === 'template-locked'
			) {
				return false;
			}
			const theme = select( coreStore ).getCurrentTheme()?.stylesheet;
			const choices = select( preferencesStore ).get(
				'core',
				'renderingModes'
			);
			return !! theme && ! choices?.[ theme ]?.[ postType ];
		},
		[ isActive, postType ]
	);
	const { setRenderingMode } = useDispatch( editorStore );
	useEffect( () => {
		if ( isMissing ) {
			setRenderingMode( 'template-locked' );
		}
	}, [ isMissing, setRenderingMode ] );
}

/** Adds the fields to the menu with the modes of the editor. */
function useEditingView() {
	const { registerEditingView, unregisterEditingView } = unlock(
		useDispatch( editorStore )
	);
	useEffect( () => {
		registerEditingView( {
			name: 'fields',
			label: __( 'Fields' ),
			description: __( 'Fill in a form, next to the page.' ),
			icon: formInput,
		} );
		return () => {
			unregisterEditingView( 'fields' );
		};
	}, [ registerEditingView, unregisterEditingView ] );
}

function FieldsAndCanvas( {
	setting,
	mode,
	children,
}: {
	setting: FieldsViewSetting;
	mode: string;
	children: ReactNode;
} ) {
	const isActive = mode === 'fields';
	// Many people never open the fields. The checks before a save do not need the form.
	const [ hasForm, setHasForm ] = useState( isActive );
	if ( isActive && ! hasForm ) {
		setHasForm( true );
	}
	useTemplateInCanvas( isActive, setting.postType );
	useEditingView();
	const { postId, titlePlaceholder, isReadOnly } = useSelect( ( select ) => {
		const { getCurrentPostId, getEditorSettings } = select( editorStore );
		return {
			postId: getCurrentPostId() as number,
			titlePlaceholder: getEditorSettings().titlePlaceholder as string,
			// What locks the canvas locks the fields too.
			isReadOnly:
				!! select( blockEditorStore ).getSettings().isPreviewMode,
		};
	}, [] );
	const { isReady, validate, formProps } = usePostRecordForm( {
		postType: setting.postType,
		postId,
		form: setting.form as Form,
		titlePlaceholder,
		isReadOnly,
	} );
	const { formRef } = formProps;
	const { switchEditorMode } = useDispatch( editorStore );
	const { getCurrentPostAttribute, isCleanNewPost } =
		useSelect( editorStore );
	const canvasRef = useRef< HTMLDivElement >( null );
	const refusedSaveRef = useRef< { isDraft: boolean } >( undefined );

	// The fields cannot get the focus while the canvas covers them.
	const showProblems = useEvent( () => {
		if ( isActive && refusedSaveRef.current ) {
			validate( refusedSaveRef.current );
			refusedSaveRef.current = undefined;
		}
	} );
	useEffect( showProblems, [ isActive, showProblems ] );

	// Only a draft can be saved while required fields are empty.
	const checkFields = useEvent(
		(
			edits: Record< string, unknown >,
			options?: { isAutosave?: boolean }
		) => {
			const savedStatus = getCurrentPostAttribute( 'status' ) as string;
			const status = ( edits.status as string ) ?? savedStatus;
			const isDraft =
				! LIVE_STATUSES.includes( status ) &&
				( status !== 'pending' || savedStatus === 'pending' );
			if ( options?.isAutosave || ! isReady || validate( { isDraft } ) ) {
				return edits;
			}

			if ( ! isActive ) {
				refusedSaveRef.current = { isDraft };
				switchEditorMode( 'fields' );
			}
			throw Object.assign(
				new Error( __( 'Not saved. Check the marked fields.' ) ),
				{ code: 'invalid_fields' }
			);
		}
	);
	useEffect( () => {
		const hook = [ 'editor.preSavePost', 'core/fields-view' ] as const;
		addFilter( ...hook, checkFields );
		return () => {
			removeFilter( ...hook );
		};
	}, [ checkFields ] );

	const focusNewPost = useEvent( () => {
		if ( isActive && isReady && isCleanNewPost() ) {
			formRef.current
				?.querySelector< HTMLElement >( 'input, textarea' )
				?.focus();
		}
	} );
	useEffect( focusNewPost, [ isReady, focusNewPost ] );

	return (
		<div
			className={ clsx( 'editor-fields-view', {
				'is-active': isActive,
			} ) }
			hidden={ mode === 'text' }
		>
			<div
				className="editor-fields-view__fields"
				inert={ inertValue( ! isActive ) }
			>
				{ isReady && hasForm && (
					<RecordForm { ...formProps } label={ __( 'Fields' ) } />
				) }
			</div>
			<div className="editor-fields-view__canvas">
				<div
					ref={ canvasRef }
					className="editor-fields-view__canvas-content"
					inert={ inertValue( isActive ) }
				>
					{ children }
				</div>
				{ isActive && (
					<button
						type="button"
						className="editor-fields-view__open-canvas"
						aria-label={ __( 'Open the visual editor' ) }
						onClick={ () => {
							switchEditorMode( 'visual' );
							// The button is gone after this.
							window.requestAnimationFrame( () =>
								canvasRef.current
									?.querySelector( 'iframe' )
									?.focus()
							);
						} }
					/>
				) }
			</div>
		</div>
	);
}

/**
 * Shows the fields of a post as a form, with the canvas as a small live preview
 * next to it. In the visual mode, the canvas covers the form.
 *
 * The canvas stays mounted, so that switching keeps its state and is instant.
 *
 * @param props
 * @param props.mode     The mode of the editor.
 * @param props.children The canvas.
 */
export default function FieldsView( {
	mode,
	children,
}: {
	mode: string;
	children: ReactNode;
} ) {
	const setting = useSelect(
		( select ) => unlock( select( editorStore ) ).getFieldsView(),
		[]
	) as FieldsViewSetting | undefined;

	return setting ? (
		<FieldsAndCanvas setting={ setting } mode={ mode }>
			{ children }
		</FieldsAndCanvas>
	) : (
		children
	);
}
