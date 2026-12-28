import {
	__experimentalItem as WCItem,
	__experimentalItemGroup as ItemGroup,
	Button as WCButton,
} from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import {
	background,
	backup,
	blockDefault,
	chevronLeft,
	chevronRight,
	code,
	color,
	layout,
	shadow,
	styles as stylesIcon,
	typography,
} from '@wordpress/icons';
import {
	AdminScreen,
	refreshScreen,
	replaceAddress,
	useAdminScreen,
	type HeaderAction,
} from '@wordpress/routes-admin-app';
import { Icon, Spinner } from '@wordpress/ui';
import { ChoiceList, type ChoicesList } from './choice-list';
import { SitePreview, StyleBookPreview } from './site-preview';
import type { ChoiceKind, PreviewKind, StylesData } from './types';
import { useControls, type StylesScreenState } from './use-controls';

const getSections = () => ( {
	'/variations': { label: __( 'Browse styles' ), icon: stylesIcon },
	'/typography': { label: __( 'Typography' ), icon: typography },
	'/colors': { label: __( 'Colors' ), icon: color },
	'/background': { label: __( 'Background' ), icon: background },
	'/shadows': { label: __( 'Shadows' ), icon: shadow },
	'/layout': { label: __( 'Layout' ), icon: layout },
	'/blocks': { label: __( 'Blocks and elements' ), icon: blockDefault },
	'/revisions': { label: __( 'Revisions' ), icon: backup },
	'/css': { label: __( 'Additional CSS' ), icon: code },
} );

/** The sections that change every block, which one page of the site hardly shows. */
const STYLE_BOOK_SECTIONS = [ '/typography', '/colors', '/blocks' ];

type SectionPath = keyof ReturnType< typeof getSections >;

/**
 * The sections of the controls.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.closed The path of the section that was open before, which gets the focus.
 * @param props.onOpen Opens a section.
 */
function Sections( {
	screen,
	closed,
	onOpen,
}: {
	screen: StylesData;
	closed: string | null;
	onOpen: ( path: string ) => void;
} ) {
	const closedRef = useRef< HTMLElement >( null );
	useEffect( () => closedRef.current?.focus(), [] );

	const sections = getSections();
	const renderSection = ( path: SectionPath ) => (
		<WCItem
			key={ path }
			className="admin-app__styles-section"
			onClick={ () => onOpen( path ) }
			ref={ path === closed ? closedRef : undefined }
		>
			<Icon icon={ sections[ path ].icon } />
			<span>{ sections[ path ].label }</span>
			{ path === '/revisions' && (
				<span className="admin-app__styles-count">
					{ screen.revisions }
				</span>
			) }
			<Icon icon={ isRTL() ? chevronLeft : chevronRight } />
		</WCItem>
	);
	return (
		<nav aria-label={ __( 'Styles' ) }>
			<ItemGroup>
				{ ( screen.sections as SectionPath[] ).map( renderSection ) }
			</ItemGroup>
			<ItemGroup>
				{ screen.revisions > 0 && renderSection( '/revisions' ) }
				{ screen.canEditCss && renderSection( '/css' ) }
			</ItemGroup>
		</nav>
	);
}

/**
 * The screen with the styles of the site. The list of sections and the preview are
 * there at once. The controls of a section come from the editor, whose scripts load after that.
 *
 * @param props
 * @param props.screen What the server knows about the styles.
 * @param props.colors The colors of the theme to pick from.
 * @param props.fonts  The fonts of the theme to pick from.
 */
export function StylesScreen( {
	screen,
	colors,
	fonts,
}: {
	screen: StylesData;
	colors: ChoicesList;
	fonts: ChoicesList;
} ) {
	const admin = useAdminScreen( screen );
	const { isBlockTheme, previewUrl, theme } = screen;

	const [ section, setSection ] = useState( screen.section );
	// What someone chose stays while the screen is open.
	const [ preview, setPreview ] = useState( screen.preview );
	const [ opened, setOpened ] = useState( screen );
	if (
		opened.section !== screen.section ||
		opened.preview !== screen.preview
	) {
		// A link led to another section.
		setOpened( screen );
		setSection( screen.section );
		setPreview( screen.preview );
	}

	const show = useCallback(
		( path: string, kind: PreviewKind | null ) => {
			setSection( path );
			setPreview( kind );
			replaceAddress(
				screen.url +
					( path === '/'
						? ''
						: `&section=${ encodeURIComponent( path ) }` ) +
					( kind && isBlockTheme ? `&preview=${ kind }` : '' )
			);
		},
		[ screen.url, isBlockTheme ]
	);
	const openSection = useCallback(
		( path: string ) => show( path, preview ),
		[ show, preview ]
	);

	const controls = useControls();
	const [ state, setState ] = useState< StylesScreenState | null >( null );
	// What someone picked before the controls were there.
	const [ picked, setPicked ] = useState<
		Partial< Record< ChoiceKind, number > >
	>( {} );
	useEffect( () => {
		const kind = ( Object.keys( picked ) as ChoiceKind[] )[ 0 ];
		if ( state && kind ) {
			const { [ kind ]: index, ...rest } = picked;
			state.choose( kind, index! );
			setPicked( rest );
		}
	}, [ picked, state ] );
	const [ frame, setFrame ] = useState< HTMLIFrameElement | null >( null );
	const [ styleBook, setStyleBook ] = useState< HTMLElement | null >( null );
	const [ isPreviewOpen, setIsPreviewOpen ] = useState( false );

	// The path of the first level, such as `/blocks` for a block.
	const [ last, setLast ] = useState< string | null >( null );
	const current = section === '/' ? null : `/${ section.split( '/' )[ 1 ] }`;
	if ( current && current !== last ) {
		setLast( current );
	}
	const isStyleBook =
		! previewUrl ||
		( preview
			? preview === 'stylebook'
			: !! current && STYLE_BOOK_SECTIONS.includes( current ) );
	const controlsRef = useRef< HTMLDivElement >( null );
	const needsFocusRef = useRef( false );
	const isOpen = current !== null && !! state;
	useEffect( () => {
		if ( ! isOpen || ! needsFocusRef.current ) {
			return;
		}
		// The controls need a few renders until they are there.
		let request = 0;
		const focus = () => {
			const button = controlsRef.current?.querySelector( 'button' );
			if ( button ) {
				needsFocusRef.current = false;
				button.focus();
			} else {
				request = window.requestAnimationFrame( focus );
			}
		};
		focus();
		return () => window.cancelAnimationFrame( request );
	}, [ isOpen ] );

	const { change } = admin;
	const [ hasSaved, setHasSaved ] = useState( false );
	const save = useCallback( () => {
		if ( ! state?.isDirty ) {
			return;
		}
		change( async () => {
			const removed = await state.save();
			setHasSaved( true );
			// This waits until the change is done, so the change can not wait for it.
			void refreshScreen();
			if ( removed.length ) {
				return sprintf(
					/* translators: %s: Names of settings, such as "color.background". */
					__(
						'Saved, but WordPress does not accept these values from your role: %s.'
					),
					removed
						.map( ( place ) =>
							place.replace( /^(styles|settings)\./, '' )
						)
						.join( ', ' )
				);
			}
			return { content: __( 'Styles saved.' ), isVisible: true };
		}, __( 'The styles could not be saved. Please try again.' ) );
	}, [ change, state ] );

	const activate = () =>
		change( async () => {
			await state?.save();
			window.location.assign( theme!.activateUrl );
		}, __( 'The styles could not be saved. Please try again.' ) );

	useEffect( () => {
		if ( ! state ) {
			return;
		}
		const onBeforeUnload = ( event: BeforeUnloadEvent ) => {
			if ( state.isDirty ) {
				event.preventDefault();
			}
		};
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( ! ( event.metaKey || event.ctrlKey ) || event.altKey ) {
				return;
			}
			const key = event.key.toLowerCase();
			if ( key === 's' && ! event.shiftKey ) {
				event.preventDefault();
				save();
			} else if (
				key === 'z' &&
				! ( event.target as Element ).closest(
					'input, textarea, [contenteditable="true"]'
				)
			) {
				event.preventDefault();
				( event.shiftKey ? state.redo : state.undo )();
			}
		};
		window.addEventListener( 'beforeunload', onBeforeUnload );
		window.addEventListener( 'keydown', onKeyDown );
		return () => {
			window.removeEventListener( 'beforeunload', onBeforeUnload );
			window.removeEventListener( 'keydown', onKeyDown );
		};
	}, [ state, save ] );

	const actions: HeaderAction[] = [];
	if ( theme ) {
		actions.push( {
			id: 'close',
			label: __( 'Close preview' ),
			isPrimary: true,
			onClick: () => window.location.assign( theme.closeUrl ),
		} );
	}
	if ( isBlockTheme ) {
		actions.push( {
			id: 'reset',
			label: __( 'Reset styles' ),
			disabled: ! state?.canReset,
			onClick: () => state?.reset(),
		} );
		actions.unshift( {
			id: 'preview',
			label: __( 'Preview' ),
			opensPanel: true,
			variant: 'secondary',
			onClick: () => setIsPreviewOpen( true ),
		} );
	}

	if ( ! isBlockTheme ) {
		return (
			<AdminScreen admin={ admin }>
				{ controls && (
					<controls.StylesScreen
						path="/"
						onChangePath={ openSection }
						frame={ null }
						styleBook={ styleBook }
						isStatic
						onChangeState={ setState }
					/>
				) }
				<StyleBookPreview
					isReady={ !! state }
					setRef={ setStyleBook }
				/>
			</AdminScreen>
		);
	}
	const footer = theme ? (
		<WCButton
			variant="primary"
			__next40pxDefaultSize
			disabled={ ! state || admin.isChanging }
			accessibleWhenDisabled
			onClick={ activate }
		>
			{ state?.isDirty ? __( 'Activate and save' ) : __( 'Activate' ) }
		</WCButton>
	) : (
		<WCButton
			variant="primary"
			__next40pxDefaultSize
			disabled={ ! state?.isDirty || admin.isChanging }
			accessibleWhenDisabled
			onClick={ save }
		>
			{ hasSaved && ! state?.isDirty ? __( 'Saved' ) : __( 'Save' ) }
		</WCButton>
	);
	return (
		<AdminScreen
			admin={ admin }
			actions={ actions }
			footer={ isBlockTheme && footer }
			width="list"
			panels={
				<SitePreview
					theme={ theme?.title }
					url={ previewUrl }
					pages={ screen.pages }
					isStyleBook={ isStyleBook }
					onChange={ ( value ) => show( section, value ) }
					isReady={ !! state }
					isOpen={ isPreviewOpen }
					onClose={ () => setIsPreviewOpen( false ) }
					setFrame={ setFrame }
					setStyleBook={ setStyleBook }
				/>
			}
		>
			<div
				ref={ controlsRef }
				className={ `admin-app__styles-controls${
					section === '/' ? '' : ' is-section'
				}` }
			>
				{ section === '/' ? (
					<>
						<div className="admin-app__styles-choices">
							{ (
								[
									[ 'colors', __( 'Colors' ), colors ],
									[ 'fonts', __( 'Fonts' ), fonts ],
								] as const
							 ).map( ( [ kind, label, list ] ) => (
								<ChoiceList
									key={ kind }
									kind={ kind }
									label={ label }
									choices={ list.choices }
									current={
										picked[ kind ] ??
										state?.current[ kind ] ??
										list.current
									}
									onChoose={ ( index ) =>
										setPicked( {
											...picked,
											[ kind ]: index,
										} )
									}
								/>
							) ) }
						</div>
						<Sections
							screen={ screen }
							closed={ last }
							onOpen={ ( path ) => {
								needsFocusRef.current = true;
								openSection( path );
							} }
						/>
					</>
				) : (
					! state && (
						<div className="admin-app__styles-loading">
							<Spinner />
						</div>
					)
				) }
				{ controls && (
					<controls.StylesScreen
						path={ section }
						onChangePath={ openSection }
						frame={ frame }
						styleBook={ styleBook }
						onChangeState={ setState }
					/>
				) }
			</div>
		</AdminScreen>
	);
}
