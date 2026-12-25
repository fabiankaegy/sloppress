import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { moreVertical, plus } from '@wordpress/icons';
import { Button, ButtonLink, Link } from '@wordpress/ui';
import type { ComponentProps, ReactElement, ReactNode, SVGProps } from 'react';
import { AdminPage, type AdminNavigationConfig } from './admin-page';
import {
	FrameIconButton,
	getButtonProps,
	loadOverlays,
	PlainIconButton,
	useOverlays,
} from './icon-button';
import { showMessage } from './messages';
import type { FrameMenuItem } from './overlays';
import type { PanelWidth } from './panel';
import type { Panel } from './panel-content';
import { placePrinted } from './screen-data';
import { Snackbars } from './snackbars';
import type { AdminScreenState } from './use-admin-screen';
import { watchContent } from './content-limits';

/**
 * Whether there is no room for the label of a button next to the title on a phone. This
 * depends on the text and not on its size, so that nothing moves after the first paint.
 *
 * @param label The label.
 */
const isLong = ( label: string ) => label.length > 12;

/**
 * The class of a button in the header.
 *
 * @param label The label.
 * @param names Other classes.
 */
const getActionClass = ( label: string, ...names: ( string | false )[] ) =>
	[ 'admin-app__action', isLong( label ) && 'has-long-label', ...names ]
		.filter( Boolean )
		.join( ' ' );

/**
 * The label of a button in the header.
 *
 * @param props
 * @param props.children The text.
 */
const ActionLabel = ( { children }: { children: string } ) => (
	<span className="admin-app__action-label">{ children }</span>
);

/** What PHP knows about every screen. See `wp_admin_app_get_screen()`. */
export interface ScreenData {
	title: string;
	/** The admin color scheme of the user. */
	colorScheme: string;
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
	/** For a button that turns something on and off. It only shows its icon. */
	isPressed?: boolean;
	disabled?: boolean;
	onClick: () => void;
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

/** The buttons of the classic screen for its help and its options, and what they open. */
const PANELS = {
	'contextual-help-link': 'contextual-help-wrap',
	'show-settings-link': 'screen-options-wrap',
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
 * @param props.onSubmit Gets the form of the screen options.
 */
function ScreenMenu( {
	data,
	actions,
	onSubmit,
}: {
	data: ScreenData;
	actions: HeaderAction[];
	onSubmit: ( form: HTMLFormElement ) => void;
} ) {
	const buttonRef = useRef< HTMLButtonElement >( null );
	// The menu shows when it has loaded.
	const [ isClicked, setIsClicked ] = useState( false );
	const overlays = useOverlays( buttonRef, isClicked );
	const [ panel, setPanel ] = useState< Panel | null >( null );
	const [ isPanelOpen, setIsPanelOpen ] = useState( false );

	if (
		! actions.length &&
		! data.links?.length &&
		! data.classicUrl &&
		! data.hasHelp &&
		! data.hasScreenSettings
	) {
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

	const items: FrameMenuItem[] = actions.map(
		( { id, label, disabled, onClick } ) => ( {
			id,
			label,
			disabled,
			onClick,
		} )
	);
	for ( const { label, url } of data.links ?? [] ) {
		items.push( {
			id: `link-${ label }`,
			label,
			// On a phone, there is no room for them in the header.
			isOnlyNarrow: true,
			...( url
				? { href: url }
				: { onClick: () => clickTitleAction( label ) } ),
		} );
	}
	for ( const [ id, panelId ] of Object.entries( PANELS ) ) {
		const label = document.getElementById( id )?.textContent;
		if (
			label &&
			( id !== 'show-settings-link' || data.hasScreenSettings )
		) {
			items.push( {
				id,
				label,
				onClick: () => {
					setPanel( { id: panelId, label } );
					setIsPanelOpen( true );
				},
			} );
		}
	}
	if ( data.classicUrl ) {
		items.push( {
			id: 'classic',
			label: data.classicLabel ?? '',
			info: data.classicInfo ?? undefined,
			href: data.classicUrl,
		} );
	}

	const button = {
		icon: moreVertical,
		label: __( 'Options' ),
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
		<>
			<overlays.FrameMenu
				button={ getButtonProps( button ) }
				items={ items }
				isInitialOpen={ isClicked }
			/>
			{ panel && (
				<overlays.PanelDialog
					panel={ panel }
					isOpen={ isPanelOpen }
					onClose={ () => setIsPanelOpen( false ) }
					onSubmit={ ( form ) => {
						setIsPanelOpen( false );
						onSubmit( form );
					} }
				/>
			) }
		</>
	);
}

/**
 * Returns the text for the `count` of a list.
 *
 * @param shown The number of items on the page.
 * @param total The number of all items.
 */
export function getItemCount( shown: number, total: number ) {
	return shown < total
		? sprintf(
				/* translators: 1: Number of items on the page. 2: Number of all items. */
				__( 'Showing %1$s of %2$s items' ),
				shown.toLocaleString(),
				total.toLocaleString()
			)
		: sprintf(
				/* translators: %s: Number of items. */
				_n( '%s item', '%s items', total ),
				total.toLocaleString()
			);
}

/**
 * A screen of the admin app: its frame, its header, and the admin notices.
 *
 * @param props
 * @param props.admin      What `useAdminScreen()` returned.
 * @param props.title      The title, when it is more than the text of the screen.
 * @param props.navigation The tabs below the title. The first one always shows.
 * @param props.actions    More actions for the header.
 * @param props.menu       A menu for the header, next to the one with what is less important.
 * @param props.count      How many items a list has, as text next to the title.
 * @param props.footer     What stays at the bottom, such as a button to save.
 * @param props.width      How wide the content is, next to panels.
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
	navigation,
	actions = [],
	menu,
	count,
	footer,
	width = 'fill',
	panels,
	form,
	children,
}: {
	admin: AdminScreenState;
	title?: ReactNode;
	navigation?: Omit< AdminNavigationConfig, 'items' > & {
		items: HeaderLink[];
	};
	actions?: HeaderAction[];
	menu?: ReactNode;
	count?: string;
	footer?: ReactNode;
	width?: PanelWidth;
	panels?: ReactNode;
	form?: ComponentProps< 'form' >;
	children: ReactNode;
} ) {
	useEffect( () => watchContent( document.getElementById( 'wpwrap' )! ), [] );
	const Surface = ( form ? 'form' : 'div' ) as 'form';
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

	return (
		<div className="admin-app">
			<Surface
				{ ...form }
				className={ `admin-app__surface ${
					form?.className ?? ''
				}`.trim() }
			>
				{ ( isNavigating || isChanging ) && (
					<div className="admin-app__progress" />
				) }
				<AdminPage
					className={ `admin-app__page admin-app__panel is-main is-${ width } is-open` }
					title={ title ?? data.title }
					ariaLabel={ data.title }
					badges={
						count && (
							<span
								className="admin-app__count"
								aria-live="polite"
							>
								{ count }
							</span>
						)
					}
					subTitle={
						data.description && (
							<>
								{ data.description.text }{ ' ' }
								{ data.description.link && (
									<Link
										href={ data.description.link.url }
										openInNewTab={
											! data.description.link.isScreen
										}
									>
										{ data.description.link.text }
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
							{ actions
								.filter(
									( { isPrimary, opensPanel } ) =>
										isPrimary || opensPanel
								)
								.map( ( action ) => {
									const {
										id,
										label,
										icon,
										isPressed,
										opensPanel,
										disabled,
										onClick,
									} = action;
									const narrow =
										!! opensPanel &&
										'admin-app__only-narrow';
									if ( isPressed !== undefined && icon ) {
										return (
											<FrameIconButton
												key={ id }
												className={
													narrow || undefined
												}
												icon={ icon }
												label={ label }
												aria-pressed={ isPressed }
												disabled={ disabled }
												onClick={ onClick }
											/>
										);
									}
									const variant =
										action.variant ??
										( opensPanel
											? 'primary'
											: 'secondary' );
									const hasPlus =
										action.hasPlus ||
										( opensPanel && ! action.variant );
									const shownIcon =
										icon ?? ( hasPlus ? plus : undefined );
									return (
										<Button
											key={ id }
											className={ getActionClass(
												label,
												narrow,
												!! shownIcon && 'has-icon'
											) }
											variant={
												variant === 'primary'
													? 'solid'
													: 'outline'
											}
											size="compact"
											disabled={ disabled }
											onClick={ onClick }
										>
											{ shownIcon && (
												<Button.Icon
													icon={ shownIcon }
												/>
											) }
											<ActionLabel>{ label }</ActionLabel>
										</Button>
									);
								} ) }
							{ data.links?.map( ( { label, url } ) =>
								url ? (
									<ButtonLink
										key={ label }
										className={ getActionClass(
											label,
											'is-link'
										) }
										variant="outline"
										size="compact"
										href={ url }
									>
										<ActionLabel>{ label }</ActionLabel>
									</ButtonLink>
								) : (
									<Button
										key={ label }
										className={ getActionClass(
											label,
											'is-link'
										) }
										variant="outline"
										size="compact"
										onClick={ () =>
											clickTitleAction( label )
										}
									>
										<ActionLabel>{ label }</ActionLabel>
									</Button>
								)
							) }
							{ data.primaryAction && (
								<ButtonLink
									className={ getActionClass(
										data.primaryAction.label,
										'has-icon'
									) }
									size="compact"
									href={ data.primaryAction.url }
								>
									<Button.Icon icon={ plus } />
									<ActionLabel>
										{ data.primaryAction.label }
									</ActionLabel>
								</ButtonLink>
							) }
							{ menu }
							<ScreenMenu
								data={ data }
								actions={ actions.filter(
									( { isPrimary, opensPanel } ) =>
										! isPrimary && ! opensPanel
								) }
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
				{ panels }
				<Snackbars messages={ messages } onRemove={ removeMessage } />
			</Surface>
		</div>
	);
}
