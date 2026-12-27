import { useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, Stack, Text } from '@wordpress/ui';
import type { ComponentType, ReactNode } from 'react';

export interface AdminNavigationItem {
	label: ReactNode;
	href: string;
}

export interface AdminNavigationConfig {
	items: AdminNavigationItem[];
	currentHref?: string;
	ariaLabel?: string;
	/** What is behind the last link, such as a menu with more of them. */
	end?: ReactNode;
}

export interface AdminPageProps {
	headingLevel?: 1 | 2 | 3 | 4 | 5 | 6;
	breadcrumbs?: ReactNode;
	badges?: ReactNode;
	visual?: ReactNode;
	title?: ReactNode;
	subTitle?: ReactNode;
	children: ReactNode;
	className?: string;
	actions?: ReactNode;
	navigation?: AdminNavigationConfig;
	components?: {
		link?: ComponentType< { href: string; children?: ReactNode } >;
	};
	ariaLabel?: string;
	hasPadding?: boolean;
}

/** Whether the tab with the focus just went away, because the next screen has tabs of its own. */
let hadFocus = false;

function AdminNavigation( {
	items,
	currentHref,
	ariaLabel = __( 'Sections' ),
	end,
	linkComponent,
}: AdminNavigationConfig & {
	linkComponent?: ComponentType< { href: string; children?: ReactNode } >;
} ) {
	const ref = useRef< HTMLElement >( null );
	useLayoutEffect( () => {
		const nav = ref.current;
		if (
			hadFocus &&
			nav?.ownerDocument.activeElement === nav?.ownerDocument.body
		) {
			nav?.querySelector< HTMLElement >( '[aria-current]' )?.focus( {
				preventScroll: true,
			} );
		}
		return () => {
			hadFocus = !! nav?.contains( nav.ownerDocument.activeElement );
			// The next screen comes right now, or it is not the one of this tab.
			queueMicrotask( () => ( hadFocus = false ) );
		};
	}, [] );
	useEffect( () => {
		// On a phone, the current one can be out of view. Where the stylesheet can do this, nothing has to move.
		if ( ! window.CSS?.supports?.( 'scroll-initial-target', 'nearest' ) ) {
			ref.current
				?.querySelector( '[aria-current="page"]' )
				?.scrollIntoView?.( { block: 'nearest', inline: 'nearest' } );
		}
	}, [ currentHref ] );
	if ( ! items.length ) {
		return null;
	}
	const LinkComponent = linkComponent ?? 'a';
	return (
		<nav
			ref={ ref }
			aria-label={ ariaLabel }
			className="admin-app__page-navigation"
		>
			{ /* eslint-disable jsx-a11y/no-redundant-roles -- Safari+VoiceOver requires role="list" when list-style is none. */ }
			<Stack
				render={ <ul role="list" /> }
				direction="row"
				align="center"
				gap="md"
				className="admin-app__page-nav-list"
			>
				{ items.map( ( item ) => (
					<li key={ item.href } className="admin-app__page-nav-li">
						<Text
							variant="body-md"
							className="admin-app__page-nav-item"
							render={
								<Link
									variant="unstyled"
									aria-current={
										item.href === currentHref
											? 'page'
											: undefined
									}
									render={
										<LinkComponent href={ item.href } />
									}
								/>
							}
						>
							{ item.label }
						</Text>
					</li>
				) ) }
				{ end && <li className="admin-app__page-nav-li">{ end }</li> }
			</Stack>
			{ /* eslint-enable jsx-a11y/no-redundant-roles */ }
		</nav>
	);
}

/**
 * Lightweight page layout matching `@wordpress/admin-ui`'s `Page` without
 * importing `@wordpress/components` (`SidebarToggleSlot`).
 */
export function AdminPage( {
	headingLevel = 1,
	breadcrumbs,
	badges,
	visual,
	title,
	subTitle,
	children,
	className,
	actions,
	navigation,
	components,
	ariaLabel,
	hasPadding = false,
}: AdminPageProps ) {
	const HeadingTag = `h${ headingLevel }` as const;
	const hasNavigation = !! navigation?.items?.length;
	const effectiveAriaLabel =
		ariaLabel ?? ( typeof title === 'string' ? title : '' );

	return (
		<div
			className={ [
				'admin-ui-navigable-region',
				'admin-app__page-shell',
				className,
			]
				.filter( Boolean )
				.join( ' ' ) }
			aria-label={ effectiveAriaLabel }
			role="region"
			tabIndex={ -1 }
		>
			{ ( title ||
				breadcrumbs ||
				badges ||
				actions ||
				visual ||
				hasNavigation ) && (
				<Stack
					direction="column"
					className={ [
						'admin-app__page-header',
						hasNavigation && 'has-navigation',
					]
						.filter( Boolean )
						.join( ' ' ) }
				>
					<Stack
						className="admin-app__page-header-content"
						direction="row"
						gap="sm"
						justify="space-between"
					>
						<Stack
							direction="row"
							gap="sm"
							align="center"
							justify="start"
							className="admin-app__page-header-lockup"
						>
							{ visual && (
								<div
									className="admin-app__page-header-visual"
									aria-hidden="true"
								>
									{ visual }
								</div>
							) }
							{ title && (
								<Text
									className="admin-app__page-header-title"
									dir="auto"
									render={ <HeadingTag /> }
									variant="heading-lg"
								>
									{ title }
								</Text>
							) }
							{ breadcrumbs }
							{ badges }
						</Stack>
						{ actions && (
							<Stack
								align="center"
								className="admin-app__page-header-actions"
								direction="row"
								gap="sm"
							>
								{ actions }
							</Stack>
						) }
					</Stack>
					{ subTitle && (
						<Text
							render={ <p /> }
							variant="body-md"
							className="admin-app__page-header-subtitle"
						>
							{ subTitle }
						</Text>
					) }
					{ hasNavigation && (
						<AdminNavigation
							{ ...navigation }
							linkComponent={ components?.link }
						/>
					) }
				</Stack>
			) }
			{ hasPadding ? (
				<div className="admin-app__page-content has-padding">
					{ children }
				</div>
			) : (
				children
			) }
		</div>
	);
}
