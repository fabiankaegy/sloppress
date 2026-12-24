import type { Page } from '@wordpress/admin-ui';
import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { moreVertical } from '@wordpress/icons';
import type { ComponentProps } from 'react';
import { getText } from './dom';
import { PanelModal, type Panel } from './panel-modal';
import styles from './style.module.css';
import type { AdminScreen } from './types';

/**
 * Shows the admin notices of the screen. They keep their elements, so the scripts
 * that listen to them still work.
 *
 * @param props
 * @param props.notices The element that holds the notices.
 */
export function AdminNotices( { notices }: { notices: HTMLElement } ) {
	const ref = useRef< HTMLDivElement >( null );
	useEffect( () => {
		ref.current?.append( notices );
		// `common.js` adds the dismiss buttons.
		( window as any )
			.jQuery?.( document )
			.trigger( 'wp-updates-notice-added' );
		return () => notices.remove();
	}, [ notices ] );
	return <div ref={ ref } className={ styles.notices } />;
}

/**
 * Returns the panels of the screen that WordPress has in its top right corner. It
 * prints a link for each one that has something in it.
 */
export function getPanels(): Panel[] {
	return [
		{
			id: 'screen-options-wrap',
			link: 'show-settings-link',
			label: __( 'Screen options' ),
		},
		{
			id: 'contextual-help-wrap',
			link: 'contextual-help-link',
			label: __( 'Help' ),
		},
	].filter( ( { link } ) => document.getElementById( link ) );
}

function OptionsMenu( { screen }: { screen: AdminScreen } ) {
	const [ openPanel, setOpenPanel ] = useState< Panel >();
	const panels = getPanels();
	// The network admin has these below the name of a site.
	const links = Array.from(
		screen.content.querySelectorAll< HTMLAnchorElement >(
			'.edit-site-actions a'
		)
	);
	return (
		<>
			<DropdownMenu
				icon={ moreVertical }
				label={ __( 'Options' ) }
				toggleProps={ { size: 'compact' } }
			>
				{ ( { onClose } ) => (
					<>
						{ links.length > 0 && (
							<MenuGroup>
								{ links.map( ( link ) => (
									<MenuItem
										key={ link.href }
										href={ link.href }
									>
										{ getText( link ) }
									</MenuItem>
								) ) }
							</MenuGroup>
						) }
						{ panels.length > 0 && (
							<MenuGroup>
								{ panels.map( ( panel ) => (
									<MenuItem
										key={ panel.id }
										onClick={ () => {
											onClose();
											setOpenPanel( panel );
										} }
									>
										{ panel.label }
									</MenuItem>
								) ) }
							</MenuGroup>
						) }
						<MenuGroup>
							<MenuItem href={ screen.data.classicUrl }>
								{ __( 'Switch to the classic screen' ) }
							</MenuItem>
						</MenuGroup>
					</>
				) }
			</DropdownMenu>
			{ openPanel && (
				<PanelModal
					panel={ openPanel }
					onClose={ () => setOpenPanel( undefined ) }
				/>
			) }
		</>
	);
}

const titles = new WeakMap< AdminScreen, string >();

/**
 * Returns the title of a screen. That is its heading, because some screens have the
 * same title for all that they do.
 *
 * @param screen The screen.
 * @return The title.
 */
export function getTitle( screen: AdminScreen ): string {
	let title = titles.get( screen );
	if ( title === undefined ) {
		const heading = screen.content.querySelector(
			'.wrap h1, [class*="-title-section"] h1'
		);
		const copy = heading?.cloneNode( true ) as Element | undefined;
		copy?.querySelectorAll(
			'.page-title-action, .subtitle, .count, .title-count, .hidden'
		).forEach( ( element ) => element.remove() );
		title = getText( copy ) || screen.data.title;
		titles.set( screen, title );
	}
	return title;
}

type NavigationConfig = NonNullable<
	ComponentProps< typeof Page >[ 'navigation' ]
>;

const navigations = new WeakMap< AdminScreen, NavigationConfig >();

/**
 * Returns the tabs of a screen that has more than one part, for the header.
 *
 * @param screen The screen.
 * @return The tabs, or undefined when there are none.
 */
export function getNavigation(
	screen: AdminScreen
): NavigationConfig | undefined {
	let navigation = navigations.get( screen );
	if ( ! navigation ) {
		// The scripts of the plugin directory look for its tabs, so CSS hides them.
		const directory = screen.content.querySelector(
			'.wp-filter .filter-links:has( a[href*="tab="] )'
		);
		const tabs =
			directory ??
			screen.content.querySelector(
				'nav:is(.nav-tab-wrapper, [class*="-tabs-wrapper"])'
			);
		const links = Array.from(
			tabs?.querySelectorAll< HTMLAnchorElement >( 'a[href]' ) ?? []
		);
		if ( ! links.length ) {
			return undefined;
		}
		navigation = {
			items: links.map( ( link ) => ( {
				label: getText( link ),
				href: link.href,
			} ) ),
			currentHref: links.find( ( link ) =>
				link.matches(
					'.active, .current, .nav-tab-active, [aria-current]'
				)
			)?.href,
		};
		if ( ! directory ) {
			tabs?.remove();
		}
		navigations.set( screen, navigation );
	}
	return navigation;
}

/**
 * Returns the part of a link that says what it does now. "Upload Plugin" also has
 * the text for the way back.
 *
 * @param link The link.
 */
function getVisibleLabel( link: HTMLElement ): HTMLElement {
	const isUpload =
		new URLSearchParams( window.location.search ).get( 'tab' ) === 'upload';
	return (
		link.querySelector< HTMLElement >( isUpload ? '.browse' : '.upload' ) ??
		link
	);
}

export interface TitleAction {
	label: string;
	href?: string;
	onClick?: () => void;
}

/**
 * Returns the links next to the title of the classic screen, such as "Add User".
 *
 * @param content The markup of the screen.
 * @return The links.
 */
export function getTitleActions( content: HTMLElement ): TitleAction[] {
	return Array.from(
		content.querySelectorAll< HTMLElement >( '.page-title-action' )
	).map( ( element ) => ( {
		label: getText( getVisibleLabel( element ) ),
		href: element.getAttribute( 'href' ) ?? undefined,
		// Some plugins add a button with a script.
		onClick: element.hasAttribute( 'href' )
			? undefined
			: () => element.click(),
	} ) );
}

/**
 * The buttons in the header of a screen.
 *
 * @param props
 * @param props.screen     The screen.
 * @param props.actions    The links next to the title.
 * @param props.hasPrimary Whether the first link is the main thing to do here.
 * @param props.children   Buttons that come first.
 */
export function HeaderActions( {
	screen,
	actions,
	hasPrimary = false,
	children,
}: {
	screen: AdminScreen;
	actions: TitleAction[];
	hasPrimary?: boolean;
	children?: React.ReactNode;
} ) {
	return (
		<>
			{ children }
			{ actions.map( ( { label, href, onClick }, index ) => (
				<WCButton
					key={ label }
					variant={
						hasPrimary && index === 0 ? 'primary' : 'secondary'
					}
					size="compact"
					href={ href }
					onClick={ onClick }
				>
					{ label }
				</WCButton>
			) ) }
			<OptionsMenu screen={ screen } />
		</>
	);
}
