'use client';

import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { check, settings } from '@wordpress/icons';
import {
	AdminScreen,
	postAjax,
	useAdminScreen,
	useOptimisticState,
} from '@wordpress/routes-admin-app';
import { EmptyState } from '@wordpress/ui';
import type { ComponentType } from 'react';
import { ServerHtml } from '../server-html';
import { Board, type Layout } from './board';
import { announceResize } from './board-element';
import { showPendingCount, useComments, type CommentState } from './comments';
import { CONTEXTS } from './layout';
import type { Dashboard, DashboardData, WidgetProps } from './types';
import { Welcome } from './welcome';
import { Activity } from './widgets/activity';
import { EventsNews } from './widgets/events-news';
import { Glance } from './widgets/glance';
import { Nag } from './widgets/nag';
import { Network } from './widgets/network';
import { QuickDraft } from './widgets/quick-draft';
import { SiteHealth } from './widgets/site-health';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const COMPONENTS: Record< string, ComponentType< WidgetProps< any > > > = {
	dashboard_browser_nag: Nag,
	dashboard_php_nag: Nag,
	dashboard_primary: EventsNews,
	dashboard_site_health: SiteHealth,
	network_dashboard_right_now: Network,
};

const NO_COMMENTS: CommentState = { comments: [], counts: null };

type DashboardLayout = Layout & { isWelcomeShown: boolean };

const layouts = new WeakMap< Dashboard, DashboardLayout >();

/**
 * Returns the layout that the server sent. It is always the same object for a version of
 * the dashboard.
 *
 * @param dashboard The dashboard.
 */
function getLayout( dashboard: Dashboard ): DashboardLayout {
	const { columns, closed, hidden, welcome } = dashboard;
	const layout = layouts.get( dashboard ) ?? {
		columns,
		closed,
		hidden,
		isWelcomeShown: !! welcome?.isShown,
	};
	layouts.set( dashboard, layout );
	return layout;
}

const changeState = (
	layout: DashboardLayout,
	change: Partial< DashboardLayout >
) => ( { ...layout, ...change } );

/**
 * The menu with all widgets.
 *
 * @param props
 * @param props.items    The names of the widgets, and whether they show.
 * @param props.onToggle Shows or hides one.
 */
function ShowMenu( {
	items,
	onToggle,
}: {
	items: { id: string; title: string; isShown: boolean }[];
	onToggle: ( id: string ) => void;
} ) {
	return (
		<DropdownMenu
			icon={ settings }
			label={ __( 'Show on the dashboard' ) }
			toggleProps={ { size: 'compact' } }
			popoverProps={ { placement: 'bottom-end' } }
		>
			{ () => (
				<MenuGroup label={ __( 'Show on the dashboard' ) }>
					{ items.map( ( { id, title, isShown } ) => (
						<MenuItem
							key={ id }
							role="menuitemcheckbox"
							isSelected={ isShown }
							icon={ isShown ? check : null }
							onClick={ () => onToggle( id ) }
						>
							{ title }
						</MenuItem>
					) ) }
				</MenuGroup>
			) }
		</DropdownMenu>
	);
}

/**
 * The dashboard of a site, of the network or of a user.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function DashboardScreen( { screen }: { screen: DashboardData } ) {
	const admin = useAdminScreen( screen );
	const { dashboard } = screen;
	const { widgets, welcome, nonces, page } = dashboard;
	const parts = screen.parts ?? {};

	const [ layout, applyLayout ] = useOptimisticState(
		admin,
		getLayout( dashboard ),
		changeState
	);
	const changeLayout = ( change: Partial< DashboardLayout > ) =>
		applyLayout(
			change,
			async () => {
				if ( change.columns ) {
					await postAjax( {
						action: 'meta-box-order',
						_ajax_nonce: nonces.order,
						page,
						// It keeps the setting of the classic screen.
						page_columns: 0,
						...Object.fromEntries(
							CONTEXTS.map( ( name, index ) => [
								`order[${ name }]`,
								change.columns![ index ].join( ',' ),
							] )
						),
					} );
				} else if ( change.isWelcomeShown !== undefined ) {
					await postAjax( {
						action: 'update-welcome-panel',
						welcomepanelnonce: nonces.welcome,
						visible: change.isWelcomeShown ? 1 : 0,
					} );
				} else {
					const { closed, hidden } = { ...layout, ...change };
					await postAjax( {
						action: 'closed-postboxes',
						closedpostboxesnonce: nonces.boxes,
						page,
						closed: closed.join( ',' ),
						hidden: hidden.join( ',' ),
					} );
				}
			},
			__( 'The dashboard is as it was before.' )
		);

	const toggleWidget = ( id: string ) => {
		if ( id === 'welcome' ) {
			changeLayout( { isWelcomeShown: ! layout.isWelcomeShown } );
			return;
		}
		const { hidden } = layout;
		const isHidden = hidden.includes( id );
		changeLayout( {
			hidden: isHidden
				? hidden.filter( ( other ) => other !== id )
				: [ ...hidden, id ],
		} );
		if ( isHidden ) {
			announceResize();
		}
	};

	const activity = widgets.dashboard_activity;
	const comments = useComments(
		admin,
		( activity?.hasComponent && activity.data ) || NO_COMMENTS
	);
	const pendingCount = comments.counts?.moderated;
	useEffect( () => {
		if ( pendingCount !== undefined ) {
			showPendingCount( pendingCount );
		}
	}, [ pendingCount ] );

	const [ text, setText ] = useState( { title: '', content: '' } );
	const [ configured, setConfigured ] = useState( dashboard.configured );
	// It closes when the server sent the widget with the new settings.
	const [ lastDashboard, setLastDashboard ] = useState( dashboard );
	if ( lastDashboard !== dashboard ) {
		setLastDashboard( dashboard );
		setConfigured( dashboard.configured );
	}

	const renderWidget = ( id: string ) => {
		const { hasComponent, data } = widgets[ id ];
		const props = { data, admin, dashboard };
		if ( ! hasComponent ) {
			return null;
		}
		switch ( id ) {
			case 'dashboard_right_now':
				return (
					<Glance
						{ ...props }
						counts={ comments.counts ?? undefined }
					/>
				);
			case 'dashboard_activity':
				return <Activity { ...props } comments={ comments } />;
			case 'dashboard_quick_press':
				return (
					<QuickDraft
						{ ...props }
						text={ text }
						onChange={ setText }
					/>
				);
		}
		const Component = COMPONENTS[ id ];
		return <Component { ...props } />;
	};

	const submitControl = ( event: React.FormEvent< HTMLFormElement > ) => {
		event.preventDefault();
		const form = event.target as HTMLFormElement;
		const body = new FormData(
			form,
			( event.nativeEvent as SubmitEvent ).submitter
		);
		void admin.submit( ( send ) =>
			send( window.location.href, { method: 'POST', body } )
		);
	};

	const renderBody = ( id: string ) => {
		const { hasComponent, hasControl } = widgets[ id ];
		const isConfigured = hasControl && configured === id;
		return (
			<>
				{ hasControl && (
					<div
						className="admin-app__card-control"
						hidden={ ! isConfigured }
						onSubmit={ submitControl as any }
					>
						<ServerHtml
							name={ `${ id }-control` }
							html={ parts[ `${ id }-control` ] ?? '' }
						/>
						<WCButton
							variant="tertiary"
							size="compact"
							onClick={ () => setConfigured( '' ) }
						>
							{ __( 'Cancel' ) }
						</WCButton>
					</div>
				) }
				{ hasComponent ? (
					<div
						className="inside admin-app__widget"
						hidden={ isConfigured }
					>
						{ renderWidget( id ) }
						{ parts[ id ] && (
							<ServerHtml name={ id } html={ parts[ id ] } />
						) }
					</div>
				) : (
					<div hidden={ isConfigured }>
						<ServerHtml
							name={ id }
							className="inside"
							html={ parts[ id ] ?? '' }
						/>
					</div>
				) }
			</>
		);
	};

	const ids = layout.columns.flat();
	const isEmpty = ids.every( ( id ) => layout.hidden.includes( id ) );

	return (
		<AdminScreen
			admin={ admin }
			menu={
				<ShowMenu
					onToggle={ toggleWidget }
					items={ [
						...( welcome
							? [
									{
										id: 'welcome',
										title: __( 'Welcome' ),
										isShown: layout.isWelcomeShown,
									},
								]
							: [] ),
						...ids.map( ( id ) => ( {
							id,
							title: widgets[ id ].title,
							isShown: ! layout.hidden.includes( id ),
						} ) ),
					] }
				/>
			}
		>
			<div className="admin-app__dashboard">
				{ welcome && ( layout.isWelcomeShown || ! welcome.panel ) && (
					<div hidden={ ! layout.isWelcomeShown }>
						<Welcome
							panel={ welcome.panel }
							html={ parts[ 'welcome-panel' ] }
							adminUrl={ dashboard.adminUrl }
							onDismiss={ () => toggleWidget( 'welcome' ) }
						/>
					</div>
				) }
				{ isEmpty && (
					<EmptyState.Root>
						<EmptyState.Title>
							{ __( 'Nothing is on your dashboard' ) }
						</EmptyState.Title>
						<EmptyState.Description>
							{ __(
								'Pick what to show in the menu at the top.'
							) }
						</EmptyState.Description>
					</EmptyState.Root>
				) }
				<Board
					// React can not add or remove one, because it does not know where they are.
					key={ ids.toSorted().join() }
					widgets={ widgets }
					layout={ layout }
					onChange={ changeLayout }
					onConfigure={ setConfigured }
					renderBody={ renderBody }
				/>
			</div>
		</AdminScreen>
	);
}
