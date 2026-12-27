import {
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { moreVertical, plus } from '@wordpress/icons';
import { Button, ButtonLink, Link } from '@wordpress/ui';
import type {
	ComponentProps,
	CSSProperties,
	MouseEvent,
	ReactElement,
	ReactNode,
	RefObject,
	SVGProps,
} from 'react';
import { AdminPage, type AdminNavigationConfig } from './admin-page';
import {
	FrameIconButton,
	getButtonProps,
	loadOverlays,
	PlainIconButton,
	useLoadedOverlays,
	useOverlays,
} from './icon-button';
import { useListWidth } from './list-width';
import { showMessage } from './messages';
import { ItemTitle, type ParentLink } from './page-title';
import type { PanelWidth } from './panel';
import { useMovementClass, watchPanels } from './panel-movement';
import { usePluginActions, type PluginAction } from './plugin-actions';
import { placePrinted } from './screen-data';
import { Snackbars } from './snackbars';
import type { AdminScreenState } from './use-admin-screen';
import { useScreenCommands } from './use-commands';

/** What PHP knows about every screen. See `wp_admin_app_get_screen()`. */
export interface ScreenData {
	title: string;
	/** The list that the item of this screen belongs to. A link before the title leads there. */
	parent?: ParentLink | null;
	/** The admin color scheme of the user. */
	colorScheme: string;
	/** The setting of the user for the width of a list with a preview. */
	listWidth: { name: string; value: number };
	/** Whether a plugin adds to the screen options. */
	hasScreenSettings: boolean;
	/** What the screen is for. */
	description?: {
		text: string;
		/** With `isScreen`, the URL is a screen of the admin, and not a help page. */
		link: { text: string; url: string; isScreen?: boolean } | null;
	} | null;
	/** Whether there is a help for the screen. */
	hasHelp: boolean;
	/** The classic version of the screen, when there is one. */
	classicUrl?: string;
	classicLabel?: string;
	/** What is only on the classic version. */
	classicInfo?: string | null;
	/** The main button, such as the one for a new post. */
	primaryAction?: { label: string; url: string } | null;
	/** The other links next to the title of the classic screen. A button that a script listens to has no URL. */
	links?: { label: string; url: string | null }[];
	/** What plugins add to the header. */
	headerActions?: PluginAction[];
	/** The markup of the classic screen that the app shows. */
	html?: string;
	/** The same for a screen that the app draws, with the markup of plugins in some places. */
	parts?: Record< string, string > | null;
}

/** A button of the header. Those that are not primary are in the menu. */
export interface HeaderAction {
	id: string;
	label: string;
	isPrimary?: boolean;
	/** Whether it is for a panel. It only shows when that panel has no room. */
	opensPanel?: boolean;
	/**
	 * `primary` is for the main button of a screen, such as the one that saves. A button for a panel
	 * is the one that adds something, with a plus, unless this is `secondary`.
	 */
	variant?: 'primary' | 'secondary';
	/** Whether it adds something. */
	hasPlus?: boolean;
	/** Another icon. */
	icon?: ReactElement< SVGProps< SVGSVGElement > >;
	/** For a button that turns a panel on and off. It only shows its icon, and only with room for the panel. */
	isPressed?: boolean;
	disabled?: boolean;
	/** For a link, which the function can keep from opening. */
	href?: string;
	/**
	 * Whether the footer has it too, with the class `NOT_ON_PHONE`. A phone has no room for it there,
	 * so it is in the menu then.
	 */
	isInFooter?: boolean;
	onClick: ( event?: MouseEvent ) => void;
}

/** What a button of the header does, no matter where it comes from. */
interface HeaderButton extends Omit< HeaderAction, 'onClick' > {
	onClick?: HeaderAction[ 'onClick' ];
}

/** The class of the buttons that are in the menu on a phone. */
export const NOT_ON_PHONE = 'admin-app__not-on-phone';

/**
 * On a phone, a button with a longer label only shows its icon. The number of characters decides, so that nothing
 * moves after the first paint.
 */
const MAX_LABEL = 12;

/**
 * Whether the header has no room for these buttons. The styles decide that.
 *
 * @param panel The panel with the buttons.
 */
export function isInMenu( panel = '.admin-app__panel.is-main' ) {
	const button = document.querySelector( `${ panel } .${ NOT_ON_PHONE }` );
	return !! button && getComputedStyle( button ).display === 'none';
}

/** A view of a list, or a part of a screen. */
export interface HeaderLink {
	label: string;
	href: string;
	/** The number of items. A view without any only shows while it is the current one. */
	count?: number | null;
}

/**
 * Moves the notices that PHP printed into their place.
 *
 * @param element The place.
 */
const placeNotices = ( element: HTMLElement | null ) => {
	if ( element ) {
		placePrinted( 'notices', element );
	}
};

/**
 * Clicks a button next to the title of the classic screen, which is still in its markup.
 *
 * @param label The text of the button.
 */
function clickTitleAction( label: string ) {
	Array.from(
		document.querySelectorAll< HTMLElement >(
			'.admin-app__server-html .page-title-action'
		)
	)
		.find( ( { textContent } ) => textContent?.trim() === label )
		?.click();
}

/**
 * The menu with what is less important for a screen, and the dialogs that it opens.
 *
 * @param props
 * @param props.data     The data of the screen.
 * @param props.actions  The actions of plugins.
 * @param props.buttons  The buttons of the header that are in here on a phone.
 * @param props.onSubmit Gets the form of the screen options.
 */
function ScreenMenu( {
	data,
	actions,
	buttons,
	onSubmit,
}: {
	data: ScreenData;
	actions: HeaderButton[];
	buttons: HeaderButton[];
	onSubmit: ( form: HTMLFormElement ) => void;
} ) {
	const buttonRef = useRef< HTMLButtonElement >( null );
	// The menu shows when it has loaded.
	const [ isClicked, setIsClicked ] = useState( false );
	const overlays = useOverlays( buttonRef, isClicked );

	const isOnlyForButtons =
		! actions.length &&
		! data.classicUrl &&
		! data.hasHelp &&
		! data.hasScreenSettings;
	if ( isOnlyForButtons && ! buttons.length ) {
		return null;
	}

	const loadMenu = () => {
		setIsClicked( true );
		loadOverlays().catch( () => {
			setIsClicked( false );
			showMessage(
				__(
					'The menu could not be loaded. Check your connection and try again.'
				)
			);
		} );
	};

	const button = {
		icon: moreVertical,
		label: __( 'Options' ),
		className: isOnlyForButtons ? 'admin-app__only-phone' : undefined,
	};
	if ( ! overlays ) {
		return (
			<PlainIconButton
				{ ...button }
				buttonRef={ buttonRef }
				aria-haspopup="menu"
				aria-expanded={ false }
				onClick={ loadMenu }
			/>
		);
	}
	return (
		<overlays.ScreenMenuOverlay
			button={ getButtonProps( button ) }
			data={ data }
			actions={ actions }
			buttons={ buttons }
			isInitialOpen={ isClicked }
			onSubmit={ onSubmit }
		/>
	);
}

/**
 * A button of the header.
 *
 * @param props
 * @param props.button   What it is.
 * @param props.isInMenu Whether it is in the menu on a phone.
 */
function HeaderControl( {
	button: {
		label,
		icon,
		href,
		isPressed,
		opensPanel,
		variant,
		// A button for a panel is the one that adds something.
		hasPlus = opensPanel && ! variant,
		disabled,
		onClick,
	},
	isInMenu: isAlsoInMenu,
}: {
	button: HeaderButton;
	isInMenu: boolean;
} ) {
	const shownIcon = icon ?? ( hasPlus ? plus : undefined );
	const className =
		[
			opensPanel && 'admin-app__only-narrow',
			isAlsoInMenu && NOT_ON_PHONE,
			shownIcon && label.length > MAX_LABEL && 'admin-app__long-action',
		]
			.filter( Boolean )
			.join( ' ' ) || undefined;
	if ( isPressed !== undefined && icon ) {
		return (
			<FrameIconButton
				className="admin-app__only-wide"
				icon={ icon }
				label={ label }
				aria-pressed={ isPressed }
				disabled={ disabled }
				onClick={ onClick }
			/>
		);
	}
	const isMain =
		( variant ?? ( opensPanel ? 'primary' : 'secondary' ) ) === 'primary';
	const props = {
		className,
		variant: isMain ? 'solid' : 'outline',
		tone: isMain ? 'brand' : 'neutral',
		size: 'compact',
		children: (
			<>
				{ shownIcon && <Button.Icon icon={ shownIcon } /> }
				<span className="admin-app__action-label">{ label }</span>
			</>
		),
	} as const;
	return href ? (
		<ButtonLink { ...props } href={ href } onClick={ onClick } />
	) : (
		<Button { ...props } disabled={ disabled } onClick={ onClick } />
	);
}

/** Until a dialog is closed, in milliseconds. It gives the focus to what opened it, which can be gone. */
const DIALOG_CLOSES = 300;

/**
 * Moves the focus to the content of the screen when a change took away what had it, such as a row or a
 * dialog. Otherwise, the next Tab starts at the top of the page.
 *
 * @param isChanging Whether a change runs.
 * @param ref        The app.
 */
function useFocusAfterChange(
	isChanging: boolean,
	ref: RefObject< HTMLElement | null >
) {
	const wasChangingRef = useRef( false );
	useEffect( () => {
		if ( isChanging === wasChangingRef.current ) {
			return;
		}
		wasChangingRef.current = isChanging;
		if ( isChanging ) {
			return;
		}
		const timer = window.setTimeout( () => {
			const { activeElement, body } = document;
			if ( activeElement === body ) {
				ref.current
					?.querySelector< HTMLElement >( '.admin-app__page.is-main' )
					?.focus( { preventScroll: true } );
			}
		}, DIALOG_CLOSES );
		return () => window.clearTimeout( timer );
	}, [ isChanging, ref ] );
}

/**
 * A screen of the admin app: its frame, its header, and the admin notices.
 *
 * @param props
 * @param props.admin      What `useAdminScreen()` returned.
 * @param props.title      The title, when it is more than the text of the screen.
 * @param props.badges     What is next to the title, in place of the count.
 * @param props.navigation The tabs below the title. The first one always shows.
 * @param props.actions    More actions for the header.
 * @param props.menu       A menu for the header, next to the one with what is less important.
 * @param props.count      How many items a list has, as text next to the title.
 * @param props.footer     What stays at the bottom, such as a button to save.
 * @param props.width      How wide the content is, next to panels.
 * @param props.start      A list that is before the content, as an `AdminPanel`.
 * @param props.panels     One or two `AdminPanel`s next to the content.
 * @param props.form       The attributes of a form around the content and the panels. The notices can not have a form then.
 * @param props.children   The content.
 */
export function AdminScreen( {
	admin: {
		screen: data,
		isNavigating,
		isChanging,
		submit,
		messages,
		removeMessage,
	},
	title,
	badges,
	navigation,
	actions = [],
	menu,
	count,
	footer,
	width = 'fill',
	start,
	panels,
	form,
	children,
}: {
	admin: AdminScreenState;
	title?: ReactNode;
	badges?: ReactNode;
	navigation?: Omit< AdminNavigationConfig, 'items' > & {
		items: HeaderLink[];
	};
	actions?: HeaderAction[];
	menu?: ReactNode;
	count?: string;
	footer?: ReactNode;
	width?: PanelWidth;
	start?: ReactNode;
	panels?: ReactNode;
	form?: ComponentProps< 'form' >;
	children: ReactNode;
} ) {
	const heading = title ?? data.title;
	const [ listWidth, setListWidth ] = useListWidth( data.listWidth );
	const overlays = useLoadedOverlays();
	const plugins = usePluginActions( data.headerActions );
	const movement = useMovementClass();
	const Surface = ( form ? 'form' : 'div' ) as 'form';
	const appRef = useRef< HTMLDivElement >( null );
	useLayoutEffect( () =>
		watchPanels( appRef.current!.firstElementChild as HTMLElement )
	);
	const links = navigation?.items
		.filter(
			( link, index ) =>
				link.count !== 0 ||
				index === 0 ||
				link.href === navigation.currentHref
		)
		.map( ( link ) => ( {
			href: link.href,
			label: (
				<>
					{ link.label }
					{ typeof link.count === 'number' && (
						<>
							{ ' ' }
							<span className="admin-app__link-count">
								{ link.count.toLocaleString() }
							</span>
						</>
					) }
				</>
			),
		} ) );

	useScreenCommands( [
		...( data.primaryAction
			? [
					{
						...data.primaryAction,
						name: `core/admin-app/${ data.primaryAction.url }`,
					},
				]
			: [] ),
		...[ ...actions, ...plugins.actions ]
			.filter( ( { disabled } ) => ! disabled )
			.map( ( { id, label, icon, href, onClick } ) => ( {
				name: `core/admin-app/${ id }`,
				label,
				icon,
				url: href,
				onRun: href ? undefined : () => onClick(),
			} ) ),
		...( data.links ?? [] ).map( ( { label, url } ) => ( {
			name: `core/admin-app/${ label }`,
			label,
			url: url ?? undefined,
			onRun: url ? undefined : () => clickTitleAction( label ),
		} ) ),
		...( navigation?.items ?? [] ).map( ( { label, href } ) => ( {
			name: `core/admin-app/${ href }`,
			label,
			path: data.title,
			url: href,
			isHidden: true,
		} ) ),
	] );

	const pluginButtons = plugins.actions.filter(
		( { isPrimary } ) => isPrimary
	);
	const buttons: HeaderButton[] = [
		...pluginButtons,
		...actions.filter(
			( { isPrimary, opensPanel } ) => isPrimary || opensPanel
		),
		...( data.links ?? [] ).map( ( { label, url } ) => ( {
			id: `link-${ label }`,
			label,
			href: url ?? undefined,
			onClick: url ? undefined : () => clickTitleAction( label ),
		} ) ),
		...( data.primaryAction
			? [
					{
						id: 'primary-action',
						label: data.primaryAction.label,
						href: data.primaryAction.url,
						variant: 'primary' as const,
						hasPlus: true,
					},
				]
			: [] ),
	];
	// On a phone, the title needs the room. So only the most important button stays.
	const mainButton =
		buttons.find( ( { opensPanel } ) => opensPanel ) ??
		buttons.find( ( { variant } ) => variant === 'primary' ) ??
		buttons.find(
			( button ) =>
				button.isPressed === undefined &&
				! pluginButtons.includes( button as HeaderAction )
		);
	const menuButtons = [
		...actions.filter( ( { isInFooter } ) => isInFooter ),
		...buttons.filter(
			( button ) =>
				button !== mainButton &&
				button.isPressed === undefined &&
				// One that saves is only of use where people see it.
				! actions.some(
					( { id, variant } ) =>
						id === button.id && variant === 'primary'
				)
		),
	];

	useFocusAfterChange( isChanging, appRef );

	return (
		<div ref={ appRef } className="admin-app">
			<Surface
				{ ...form }
				className={ `admin-app__surface ${
					form?.className ?? ''
				}`.trim() }
				style={
					listWidth
						? ( {
								'--admin-app-list-width': `${ listWidth }px`,
							} as CSSProperties )
						: undefined
				}
			>
				{ ( isNavigating || isChanging ) && (
					<div className="admin-app__progress" />
				) }
				{ start }
				{ start && overlays && (
					<overlays.Divider
						width={ listWidth }
						onChange={ setListWidth }
					/>
				) }
				<AdminPage
					className={ `admin-app__page admin-app__panel is-main is-${ width } is-open ${ movement }`.trim() }
					title={ data.parent ? undefined : heading }
					ariaLabel={ data.title }
					breadcrumbs={
						data.parent && (
							<ItemTitle parent={ data.parent }>
								{ heading }
							</ItemTitle>
						)
					}
					badges={
						badges ??
						( count && (
							<span
								className="admin-app__count"
								aria-live="polite"
							>
								{ count }
							</span>
						) )
					}
					subTitle={
						data.description && (
							<>
								{ data.description.text }{ ' ' }
								{ data.description.link && (
									<Link
										className="admin-app__description-link"
										href={ data.description.link.url }
										openInNewTab={
											! data.description.link.isScreen
										}
										// The sentence before it says what it is about.
										{ ...( ! data.description.link
											.isScreen && {
											'aria-label':
												data.description.link.text,
										} ) }
									>
										{ data.description.link.isScreen
											? data.description.link.text
											: __( 'Learn more' ) }
									</Link>
								) }
							</>
						)
					}
					navigation={
						links && links.length > 1
							? { ...navigation, items: links }
							: undefined
					}
					actions={
						<>
							{ buttons.map( ( button ) => (
								<HeaderControl
									key={ button.id }
									button={ button }
									isInMenu={ menuButtons.includes( button ) }
								/>
							) ) }
							{ menu }
							<ScreenMenu
								data={ data }
								actions={ [
									...actions,
									...plugins.actions,
								].filter(
									( { isPrimary, opensPanel, isInFooter } ) =>
										! isPrimary &&
										! opensPanel &&
										! isInFooter
								) }
								buttons={ menuButtons }
								onSubmit={ ( options ) => {
									const body = new FormData( options );
									void submit( ( send ) =>
										send( window.location.href, {
											method: 'POST',
											body,
										} )
									);
								} }
							/>
						</>
					}
				>
					{ /* The notices of PHP move in here, and scripts of plugins change them. */ }
					<div
						ref={ placeNotices }
						// eslint-disable-next-line no-restricted-syntax -- A page has one.
						id="wp-admin-app-notices"
						className="admin-app__notices"
					/>
					{ children }
					{ /* What scripts of plugins put at the end of the classic screen. */ }
					<div
						// eslint-disable-next-line no-restricted-syntax -- A page has one, and PHP looks for it.
						id="wp-admin-app-end"
						className="admin-app__end"
					/>
					{ footer && (
						<div className="admin-app__panel-footer">
							{ footer }
						</div>
					) }
				</AdminPage>
				{ width === 'list' && panels && overlays && (
					<overlays.Divider
						width={ listWidth }
						onChange={ setListWidth }
					/>
				) }
				{ panels }
				{ plugins.dialog }
				<Snackbars messages={ messages } onRemove={ removeMessage } />
			</Surface>
		</div>
	);
}
