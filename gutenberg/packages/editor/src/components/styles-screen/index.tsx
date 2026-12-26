import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { createPortal, useEffect, useMemo, useRef } from '@wordpress/element';
import {
	mergeGlobalStyles,
	type GlobalStylesConfig,
} from '@wordpress/global-styles-engine';
import { useGlobalStylesRevisions } from '@wordpress/global-styles-ui';
import type { ComponentProps, ReactNode } from 'react';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import GlobalStylesUIWrapper from '../global-styles';
import { useGlobalStyles } from '../global-styles/hooks';
import { StyleBookPreview } from '../style-book';
import { applyStyles } from './apply-styles';
import {
	applyChoice,
	getChoices,
	getCurrentChoice,
	type Choice,
	type ChoiceKind,
	type StylesConfig,
} from './choices';

const { ToolsPanelPopoverPropsContext } = unlock( blockEditorPrivateApis );

/** The popovers of the controls open next to the column that the controls are in. */
const TOOLS_PANEL_POPOVER_PROPS = {
	dropdown: { placement: 'right-start', offset: 32 },
	item: { placement: 'right-start', offset: 32, shift: true },
};

/** What the header of the screen needs to know and to do. */
export interface StylesScreenState {
	/** Whether something is not saved. */
	isDirty: boolean;
	/** Whether the styles are not only those of the theme. */
	canReset: boolean;
	/** Saves the styles. Returns the places of what WordPress did not accept, such as `styles.color.background`. */
	save: () => Promise< string[] >;
	reset: () => void;
	undo: () => void;
	redo: () => void;
	/** Which colors and fonts of the theme the site has, or -1 for other ones. */
	current: Record< ChoiceKind, number >;
	choose: ( kind: ChoiceKind, index: number ) => void;
}

export interface StylesScreenProps {
	/** The section of the controls, such as `/colors`. The screen itself shows the first one, `/`. */
	path: string;
	onChangePath: ( path: string ) => void;
	/** The frame with the site. */
	frame: HTMLIFrameElement | null;
	/** Where the Style Book goes, when it is open. */
	styleBook: HTMLElement | null;
	/** Whether there is only a Style Book, for a classic theme. */
	isStatic?: boolean;
	onChangeState: ( state: StylesScreenState ) => void;
}

/**
 * Shows the styles in the preview of the site. The page has them from PHP, so this waits until
 * they are different.
 *
 * @param props
 * @param props.frame    The frame with the site.
 * @param props.isSaved  Whether the styles are those that the site has.
 * @param props.revision The revision to show instead.
 */
function SiteStyles( {
	frame,
	isSaved,
	revision,
}: {
	frame: HTMLIFrameElement;
	isSaved: boolean;
	revision?: GlobalStylesConfig;
} ) {
	const { base, merged } = useGlobalStyles();
	const config = useMemo(
		() => ( revision ? mergeGlobalStyles( base, revision ) : merged ),
		[ base, merged, revision ]
	);
	const hasChanged = useRef( false );

	useEffect( () => {
		hasChanged.current ||= ! isSaved || !! revision;
		const apply = () => {
			if ( hasChanged.current && frame.contentDocument ) {
				applyStyles( frame.contentDocument, config );
			}
		};
		// Dragging a color changes the styles more often than the screen can show them.
		const request = window.requestAnimationFrame( apply );
		frame.addEventListener( 'load', apply );
		return () => {
			window.cancelAnimationFrame( request );
			frame.removeEventListener( 'load', apply );
		};
	}, [ frame, config, isSaved, revision ] );

	return null;
}

/**
 * Finds the revision that someone looks at.
 *
 * @param props
 * @param props.id       The ID of the revision.
 * @param props.children Gets its styles.
 */
function Revision( {
	id,
	children,
}: {
	id: string;
	children: ( config?: GlobalStylesConfig ) => ReactNode;
} ) {
	const { revisions } = useGlobalStylesRevisions();
	return children(
		revisions.find( ( revision ) => String( revision.id ) === id ) as
			GlobalStylesConfig | undefined
	);
}

/**
 * The parts of the screen "Styles" that are only in the browser: the controls, the styles in the
 * preview of the site, and the Style Book. The admin app has the rest of the screen.
 *
 * @param props
 * @param props.path
 * @param props.onChangePath
 * @param props.frame
 * @param props.styleBook
 * @param props.isStatic
 * @param props.onChangeState
 */
export function StylesScreen( {
	path,
	onChangePath,
	frame,
	styleBook,
	isStatic,
	onChangeState,
}: StylesScreenProps ) {
	const { base, user, setUser, isReady } = useGlobalStyles();
	const { id, isDirty, settings, variations } = useSelect( ( select ) => {
		const {
			__experimentalGetCurrentGlobalStylesId,
			hasEditsForEntityRecord,
		} = select( coreStore );
		const stylesId = __experimentalGetCurrentGlobalStylesId();
		return {
			id: stylesId,
			isDirty:
				!! stylesId &&
				hasEditsForEntityRecord( 'root', 'globalStyles', stylesId ),
			settings: select( editorStore ).getEditorSettings(),
			variations:
				select(
					coreStore
				).__experimentalGetCurrentThemeGlobalStylesVariations(),
		};
	}, [] );
	const { saveEditedEntityRecord, clearEntityRecordEdits, undo, redo } =
		useDispatch( coreStore );

	const canReset =
		Object.keys( user.styles ?? {} ).length > 0 ||
		Object.keys( user.settings ?? {} ).length > 0;

	const choices = useMemo(
		(): Record< ChoiceKind, Choice[] > | null =>
			variations
				? {
						colors: getChoices(
							'colors',
							variations as unknown as StylesConfig[],
							base
						),
						fonts: getChoices(
							'fonts',
							variations as unknown as StylesConfig[],
							base
						),
					}
				: null,
		[ variations, base ]
	);

	useEffect( () => {
		if ( isReady && id && choices ) {
			onChangeState( {
				isDirty,
				canReset,
				save: async () => {
					const record = await saveEditedEntityRecord(
						'root',
						'globalStyles',
						id,
						{ throwOnError: true }
					);
					// See `WP_Unchanged_Global_Styles` in PHP.
					return (
						( record as { removed?: string[] } | undefined )
							?.removed ?? []
					);
				},
				reset: () => setUser( { styles: {}, settings: {} } ),
				undo,
				redo,
				current: {
					colors: getCurrentChoice( 'colors', choices.colors, user ),
					fonts: getCurrentChoice( 'fonts', choices.fonts, user ),
				},
				choose: ( kind, index ) =>
					setUser(
						applyChoice(
							kind,
							choices[ kind ][ index ],
							user
						) as GlobalStylesConfig
					),
			} );
		}
	}, [
		isReady,
		id,
		isDirty,
		canReset,
		choices,
		user,
		onChangeState,
		saveEditedEntityRecord,
		setUser,
		undo,
		redo,
	] );

	// Whoever leaves the screen with changes was asked about that.
	useEffect( () => {
		if ( ! id ) {
			return;
		}
		return () => {
			void clearEntityRecordEdits( 'root', 'globalStyles', id );
		};
	}, [ id, clearEntityRecordEdits ] );

	const showStyles = ( revision?: GlobalStylesConfig ) => (
		<>
			{ frame && (
				<SiteStyles
					frame={ frame }
					isSaved={ ! isDirty }
					revision={ revision }
				/>
			) }
			{ styleBook &&
				createPortal(
					<StyleBookPreview
						path={ path }
						onPathChange={ onChangePath }
						isStatic={ isStatic }
						userConfig={ revision }
					/>,
					styleBook
				) }
		</>
	);

	if ( ! isReady ) {
		return null;
	}
	const revisionId = path.match( /^\/revisions\/(.+)$/ )?.[ 1 ];
	return (
		<>
			{ path !== '/' && ! isStatic && (
				<ToolsPanelPopoverPropsContext.Provider
					value={ TOOLS_PANEL_POPOVER_PROPS }
				>
					<GlobalStylesUIWrapper
						path={ path }
						onPathChange={ onChangePath }
						settings={
							settings as ComponentProps<
								typeof GlobalStylesUIWrapper
							>[ 'settings' ]
						}
					/>
				</ToolsPanelPopoverPropsContext.Provider>
			) }
			{ revisionId ? (
				<Revision id={ revisionId }>{ showStyles }</Revision>
			) : (
				showStyles()
			) }
		</>
	);
}
