import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	SlotFillProvider,
	SnackbarList,
} from '@wordpress/components';
import { Page } from '@wordpress/admin-ui';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { moreVertical, plus } from '@wordpress/icons';
import { ThemeProvider } from '@wordpress/theme';
import { Link, VisuallyHidden } from '@wordpress/ui';
import type {
	ComponentProps,
	CSSProperties,
	ReactElement,
	ReactNode,
} from 'react';
import { ADMIN_THEME_COLORS } from '../../packages/admin-ui/src/admin-theme-colors';
import { watchContent } from './content-limits';
import { Divider, useListWidth } from './divider';
import type { PanelWidth } from './panel';
import { PanelModal, type Panel } from './panel-modal';
import type { AdminScreenState } from './use-admin-screen';
import { useScreenCommands } from './use-commands';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './content-limits.css';

/**
 * Whether there is no room for the label of a button next to the title on a phone. This
 * depends on the text and not on its size, so that the server knows it too.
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

/** What PHP knows about every screen. See `wp_admin_app_get_screen()`. */
export interface ScreenData {
	title: string;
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
	icon?: ReactElement;
	/** For a button that turns a panel on and off. It only shows its icon, and only with room for the panel. */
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
 * Returns the class that says when a button shows: one that opens a panel without room for it,
 * and one that turns a panel on and off with room. The styles know that from the first HTML on.
 *
 * @param action
 * @param action.opensPanel Whether it opens a panel.
 * @param action.isPressed  Whether it is on, for one that turns something on and off.
 */
const getVisibilityClass = ( { opensPanel, isPressed }: HeaderAction ) => {
	if ( opensPanel ) {
		return 'admin-app__only-narrow';
	}
	return isPressed !== undefined && 'admin-app__only-wide';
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
 * The menu with what is less important for a screen.
 *
 * @param props
 * @param props.data    The data of the screen.
 * @param props.actions The actions of plugins.
 * @param props.onOpen  Opens the help or the screen options.
 */
function ScreenMenu( {
	data,
	actions,
	onOpen,
}: {
	data: ScreenData;
	actions: HeaderAction[];
	onOpen: ( panel: Panel ) => void;
} ) {
	const renderButton = (
		[ id, panel ]: [ string, string ],
		onClose: () => void
	) => {
		const label = document.getElementById( id )?.textContent;
		if (
			! label ||
			( id === 'show-settings-link' && ! data.hasScreenSettings )
		) {
			return null;
		}
		return (
			<MenuItem
				key={ id }
				onClick={ () => {
					onOpen( { id: panel, label } );
					onClose();
				} }
			>
				{ label }
			</MenuItem>
		);
	};

	if (
		! actions.length &&
		! data.links?.length &&
		! data.classicUrl &&
		! data.hasHelp &&
		! data.hasScreenSettings
	) {
		return null;
	}
	return (
		<DropdownMenu
			icon={ moreVertical }
			label={ __( 'Options' ) }
			toggleProps={ { size: 'compact' } }
		>
			{ ( { onClose } ) => (
				<MenuGroup>
					{ actions.map( ( { id, label, disabled, onClick } ) => (
						<MenuItem
							key={ id }
							disabled={ disabled }
							onClick={ () => {
								onClick();
								onClose();
							} }
						>
							{ label }
						</MenuItem>
					) ) }
					{ data.links?.map( ( { label, url } ) => (
						<MenuItem
							key={ label }
							className="admin-app__only-in-narrow-menu"
							href={ url ?? undefined }
							onClick={ () => {
								if ( ! url ) {
									clickTitleAction( label );
								}
								onClose();
							} }
						>
							{ label }
						</MenuItem>
					) ) }
					{ Object.entries( PANELS ).map( ( panel ) =>
						renderButton( panel, onClose )
					) }
					{ data.classicUrl && (
						<MenuItem
							href={ data.classicUrl }
							info={ data.classicInfo ?? undefined }
						>
							{ data.classicLabel }
						</MenuItem>
					) }
				</MenuGroup>
			) }
		</DropdownMenu>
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
 * @param props.header     What to show in the header instead of the title and its button.
 * @param props.title      The title, when it is more than the text of the screen.
 * @param props.navigation The tabs below the title. The first one always shows.
 * @param props.actions    More actions for the header.
 * @param props.menu       A menu for the header, next to the one with what is less important.
 * @param props.count      How many items a list has, as text next to the title.
 * @param props.width      How wide the content is, next to panels.
 * @param props.panels     One or two `AdminPanel`s next to the content.
 * @param props.hasDetails Whether one of them has the width `details`, and shows from the start when there is room.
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
	header,
	title,
	navigation,
	actions = [],
	menu,
	count,
	width = 'fill',
	panels,
	hasDetails = false,
	form,
	children,
}: {
	admin: AdminScreenState;
	header?: Pick<
		ComponentProps< typeof Page >,
		'breadcrumbs' | 'badges' | 'actions'
	>;
	title?: ReactNode;
	navigation?: Omit<
		NonNullable< ComponentProps< typeof Page >[ 'navigation' ] >,
		'items'
	> & { items: HeaderLink[] };
	actions?: HeaderAction[];
	menu?: ReactNode;
	count?: string;
	width?: PanelWidth;
	panels?: ReactNode;
	hasDetails?: boolean;
	form?: ComponentProps< 'form' >;
	children: ReactNode;
} ) {
	const [ panel, setPanel ] = useState< Panel | null >( null );
	const [ listWidth, setListWidth ] = useListWidth( data.listWidth );
	useEffect( () => watchContent( document.getElementById( 'wpwrap' )! ), [] );
	const Surface = ( form ? 'form' : 'div' ) as 'form';
	const { primary } = ( ADMIN_THEME_COLORS.get( data.colorScheme ) ??
		ADMIN_THEME_COLORS.get( 'modern' ) )!;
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
		...actions
			.filter( ( { disabled } ) => ! disabled )
			.map( ( { id, label, icon, onClick } ) => ( {
				name: `core/admin-app/${ id }`,
				label,
				icon,
				onRun: onClick,
			} ) ),
		...( data.links ?? [] ).map( ( { label, url } ) => ( {
			name: `core/admin-app/${ label }`,
			label,
			url: url ?? undefined,
			onRun: url ? undefined : () => clickTitleAction( label ),
		} ) ),
	] );
	useScreenCommands(
		( navigation?.items ?? [] ).map( ( { label, href } ) => ( {
			name: `core/admin-app/${ href }`,
			label,
			path: data.title,
			url: href,
		} ) ),
		false
	);

	return (
		<SlotFillProvider>
			{ /* This is for the content. The frame has no theme, because its shades take PHP a second to calculate. */ }
			<ThemeProvider isRoot color={ { primary } }>
				<div className="admin-app">
					<Surface
						{ ...form }
						className={ [
							'admin-app__surface',
							hasDetails && 'has-details',
							form?.className,
						]
							.filter( Boolean )
							.join( ' ' ) }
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
						<Page
							className={ `admin-app__page admin-app__panel is-main is-${ width } is-open` }
							title={
								header?.breadcrumbs
									? undefined
									: ( title ?? data.title )
							}
							ariaLabel={ data.title }
							breadcrumbs={ header?.breadcrumbs }
							badges={
								header?.badges ??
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
												href={
													data.description.link.url
												}
												openInNewTab={
													! data.description.link
														.isScreen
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
									{ header?.actions }
									{ actions
										.filter(
											( { isPrimary, opensPanel } ) =>
												isPrimary || opensPanel
										)
										.map( ( action ) => {
											const {
												hasPlus,
												isPressed,
												opensPanel,
											} = action;
											const isToggle =
												isPressed !== undefined;
											const isPlus =
												hasPlus ||
												( opensPanel &&
													! action.variant );
											return (
												<WCButton
													key={ action.id }
													className={ getActionClass(
														action.label,
														getVisibilityClass(
															action
														)
													) }
													variant={
														action.variant ??
														( opensPanel
															? 'primary'
															: 'secondary' )
													}
													icon={
														action.icon ??
														( isPlus
															? plus
															: undefined )
													}
													{ ...( isToggle && {
														variant: undefined,
														label: action.label,
														isPressed,
													} ) }
													size="compact"
													disabled={ action.disabled }
													accessibleWhenDisabled
													onClick={ action.onClick }
												>
													{ isToggle ? undefined : (
														<span className="admin-app__action-label">
															{ action.label }
														</span>
													) }
												</WCButton>
											);
										} ) }
									{ data.links?.map( ( { label, url } ) => (
										<WCButton
											key={ label }
											className={ getActionClass(
												label,
												'is-link'
											) }
											variant="secondary"
											size="compact"
											href={ url ?? undefined }
											onClick={
												url
													? undefined
													: () =>
															clickTitleAction(
																label
															)
											}
										>
											<span className="admin-app__action-label">
												{ label }
											</span>
										</WCButton>
									) ) }
									{ data.primaryAction && (
										<WCButton
											className={ getActionClass(
												data.primaryAction.label
											) }
											variant="primary"
											icon={ plus }
											size="compact"
											href={ data.primaryAction.url }
										>
											<span className="admin-app__action-label">
												{ data.primaryAction.label }
											</span>
										</WCButton>
									) }
									{ menu }
									<ScreenMenu
										data={ data }
										actions={ actions.filter(
											( { isPrimary, opensPanel } ) =>
												! isPrimary && ! opensPanel
										) }
										onOpen={ setPanel }
									/>
								</>
							}
						>
							{ /* PHP prints the notices in here, and scripts of plugins change them. */ }
							<div
								// eslint-disable-next-line no-restricted-syntax -- A page has one, and PHP looks for it.
								id="wp-admin-app-notices"
								className="admin-app__notices"
								suppressHydrationWarning
								dangerouslySetInnerHTML={ { __html: '' } }
							/>
							{ children }
							{ /* What scripts of plugins put at the end of the classic screen. */ }
							<div
								// eslint-disable-next-line no-restricted-syntax -- A page has one, and PHP looks for it.
								id="wp-admin-app-end"
								className="admin-app__end"
								suppressHydrationWarning
								dangerouslySetInnerHTML={ { __html: '' } }
							/>
						</Page>
						{ width === 'list' && panels && (
							<Divider
								width={ listWidth }
								onChange={ setListWidth }
							/>
						) }
						{ panels }
						<SnackbarList
							className="admin-app__snackbars"
							notices={ messages.filter(
								( { isVisible } ) => ! isVisible
							) }
							onRemove={ removeMessage }
						/>
						<VisuallyHidden role="status">
							{ messages
								.filter( ( { isVisible } ) => isVisible )
								.map( ( { content } ) => content )
								.join( ' ' ) }
						</VisuallyHidden>
						{ panel && (
							<PanelModal
								panel={ panel }
								onClose={ () => setPanel( null ) }
								onSubmit={ ( options ) => {
									const body = new FormData( options );
									setPanel( null );
									void submit( ( send ) =>
										send( window.location.href, {
											method: 'POST',
											body,
										} )
									);
								} }
							/>
						) }
					</Surface>
				</div>
			</ThemeProvider>
		</SlotFillProvider>
	);
}
