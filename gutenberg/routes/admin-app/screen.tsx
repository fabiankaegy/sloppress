import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	SlotFillProvider,
	SnackbarList,
} from '@wordpress/components';
import { Page } from '@wordpress/admin-ui';
import { useCallback, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { moreVertical } from '@wordpress/icons';
import { ThemeProvider } from '@wordpress/theme';
import { Link } from '@wordpress/ui';
import type { ComponentProps, ReactNode } from 'react';
import { ADMIN_THEME_COLORS } from '../../packages/admin-ui/src/admin-theme-colors';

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
	/** The classic version of the screen. */
	classicUrl: string;
	classicLabel: string;
	/** What is only on the classic version. */
	classicInfo?: string | null;
	/** The main button, such as the one for a new post. */
	primaryAction: { label: string; url: string } | null;
	/** The other links next to the title of the classic screen. */
	links?: { label: string; url: string }[];
}

/** A button of the header. Those that are not primary are in the menu. */
export interface HeaderAction {
	id: string;
	label: string;
	isPrimary?: boolean;
	disabled?: boolean;
	onClick: () => void;
}

interface Snackbar {
	id: string;
	content: string;
}

/** The buttons of the classic screen for its help and its options. */
const SCREEN_META = [ 'contextual-help-link', 'show-settings-link' ];

/**
 * Keeps the messages that a screen shows for a moment.
 *
 * @return The messages, and functions that add and remove one.
 */
export function useSnackbars() {
	const [ snackbars, setSnackbars ] = useState< Snackbar[] >( [] );
	const addSnackbar = useCallback(
		( content: string ) =>
			setSnackbars( ( old ) => [
				...old,
				{ id: String( Date.now() ), content },
			] ),
		[]
	);
	const removeSnackbar = useCallback(
		( id: string ) =>
			setSnackbars( ( old ) =>
				old.filter( ( snackbar ) => snackbar.id !== id )
			),
		[]
	);
	return { snackbars, addSnackbar, removeSnackbar };
}

/**
 * The menu with what is less important for a screen.
 *
 * @param props
 * @param props.data    The data of the screen.
 * @param props.actions The actions of plugins.
 */
function ScreenMenu( {
	data,
	actions,
}: {
	data: ScreenData;
	actions: HeaderAction[];
} ) {
	const renderButton = ( id: string, onClose: () => void ) => {
		const button = document.getElementById( id );
		if (
			! button ||
			( id === 'show-settings-link' && ! data.hasScreenSettings )
		) {
			return null;
		}
		return (
			<MenuItem
				key={ id }
				onClick={ () => {
					button.click();
					onClose();
				} }
			>
				{ button.textContent }
			</MenuItem>
		);
	};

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
					{ SCREEN_META.map( ( id ) => renderButton( id, onClose ) ) }
					<MenuItem
						href={ data.classicUrl }
						info={ data.classicInfo ?? undefined }
					>
						{ data.classicLabel }
					</MenuItem>
				</MenuGroup>
			) }
		</DropdownMenu>
	);
}

/**
 * A screen of the admin app: its frame, its header, and the admin notices.
 *
 * @param props
 * @param props.data         The data of the screen.
 * @param props.navigation   The tabs below the title.
 * @param props.actions      More actions for the header.
 * @param props.isNavigating Whether another screen is loading.
 * @param props.messages     What `useSnackbars()` returned.
 * @param props.children     The content.
 */
export function AdminScreen( {
	data,
	navigation,
	actions = [],
	isNavigating,
	messages,
	children,
}: {
	data: ScreenData;
	navigation?: ComponentProps< typeof Page >[ 'navigation' ];
	actions?: HeaderAction[];
	isNavigating: boolean;
	messages: ReturnType< typeof useSnackbars >;
	children: ReactNode;
} ) {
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
						{ isNavigating && (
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
										.map( ( action ) => (
											<WCButton
												key={ action.id }
												variant="secondary"
												size="compact"
												disabled={ action.disabled }
												accessibleWhenDisabled
												onClick={ action.onClick }
											>
												{ action.label }
											</WCButton>
										) ) }
									{ data.links?.map( ( { label, url } ) => (
										<WCButton
											key={ url }
											variant="secondary"
											size="compact"
											href={ url }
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
							notices={ messages.snackbars }
							onRemove={ messages.removeSnackbar }
						/>
					</div>
				</div>
			</ThemeProvider>
		</SlotFillProvider>
	);
}
