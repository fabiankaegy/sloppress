import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	SlotFillProvider,
	SnackbarList,
} from '@wordpress/components';
import { Page } from '@wordpress/admin-ui';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { moreVertical } from '@wordpress/icons';
import { ThemeProvider } from '@wordpress/theme';
import { Link } from '@wordpress/ui';
import type { ComponentProps, ReactElement, ReactNode } from 'react';
import { ADMIN_THEME_COLORS } from '../../packages/admin-ui/src/admin-theme-colors';
import { PanelModal, type Panel } from './panel-modal';
import type { AdminScreenState } from './use-admin-screen';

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
		link: { text: string; url: string } | null;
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
}

/** A button of the header. Those that are not primary are in the menu. */
export interface HeaderAction {
	id: string;
	label: string;
	isPrimary?: boolean;
	/** The look, when it is the main button of the screen. */
	variant?: 'primary';
	icon?: ReactElement;
	/** For a button that turns something on and off. It only shows its icon. */
	isPressed?: boolean;
	disabled?: boolean;
	onClick: () => void;
}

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
 * A screen of the admin app: its frame, its header, and the admin notices.
 *
 * @param props
 * @param props.admin      What `useAdminScreen()` returned.
 * @param props.navigation The tabs below the title.
 * @param props.actions    More actions for the header.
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
	navigation,
	actions = [],
	children,
}: {
	admin: AdminScreenState;
	navigation?: ComponentProps< typeof Page >[ 'navigation' ];
	actions?: HeaderAction[];
	children: ReactNode;
} ) {
	const [ panel, setPanel ] = useState< Panel | null >( null );
	const { primary, background } = ( ADMIN_THEME_COLORS.get(
		data.colorScheme
	) ?? ADMIN_THEME_COLORS.get( 'modern' ) )!;

	return (
		<SlotFillProvider>
			{ /* This is for the content. The frame has no theme, because its shades take PHP a second to calculate. */ }
			<ThemeProvider isRoot color={ { primary } }>
				<div
					className="admin-app"
					style={ { backgroundColor: background } }
				>
					<div className="admin-app__surface">
						{ ( isNavigating || isChanging ) && (
							<div className="admin-app__progress" />
						) }
						<Page
							className="admin-app__page"
							title={ data.title }
							subTitle={
								data.description && (
									<>
										{ data.description.text }{ ' ' }
										{ data.description.link && (
											<Link
												href={
													data.description.link.url
												}
												openInNewTab
											>
												{ data.description.link.text }
											</Link>
										) }
									</>
								)
							}
							navigation={ navigation }
							actions={
								<>
									{ actions
										.filter(
											( { isPrimary } ) => isPrimary
										)
										.map( ( action ) => {
											const isToggle =
												action.isPressed !== undefined;
											return (
												<WCButton
													key={ action.id }
													variant={
														isToggle
															? undefined
															: ( action.variant ??
																'secondary' )
													}
													size="compact"
													icon={ action.icon }
													label={
														isToggle
															? action.label
															: undefined
													}
													isPressed={
														action.isPressed
													}
													disabled={ action.disabled }
													accessibleWhenDisabled
													onClick={ action.onClick }
												>
													{ isToggle
														? undefined
														: action.label }
												</WCButton>
											);
										} ) }
									{ data.links?.map( ( { label, url } ) => (
										<WCButton
											key={ label }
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
											{ label }
										</WCButton>
									) ) }
									{ data.primaryAction && (
										<WCButton
											variant="primary"
											size="compact"
											href={ data.primaryAction.url }
										>
											{ data.primaryAction.label }
										</WCButton>
									) }
									<ScreenMenu
										data={ data }
										actions={ actions.filter(
											( { isPrimary } ) => ! isPrimary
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
						</Page>
						<SnackbarList
							className="admin-app__snackbars"
							notices={ messages }
							onRemove={ removeMessage }
						/>
						{ panel && (
							<PanelModal
								panel={ panel }
								onClose={ () => setPanel( null ) }
								onSubmit={ ( form ) => {
									const body = new FormData( form );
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
					</div>
				</div>
			</ThemeProvider>
		</SlotFillProvider>
	);
}
