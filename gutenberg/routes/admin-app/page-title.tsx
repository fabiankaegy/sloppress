import { __ } from '@wordpress/i18n';
import { chevronLeft } from '@wordpress/icons';
import { Icon, Text } from '@wordpress/ui';
import type { ReactNode } from 'react';

/** The list that an item belongs to. */
export interface ParentLink {
	label: string;
	url: string;
}

/**
 * The title of a screen for one item, such as "Categories / Design". The first part leads
 * back to the list. On a phone, it is an arrow, like the one of a panel.
 *
 * @param props
 * @param props.parent   The list.
 * @param props.children The name of the item.
 */
export const ItemTitle = ( {
	parent,
	children,
}: {
	parent: ParentLink;
	children: ReactNode;
} ) => (
	<nav className="admin-app__item-title" aria-label={ __( 'Breadcrumbs' ) }>
		<ol>
			<li>
				<a href={ parent.url }>
					<Icon icon={ chevronLeft } />
					<span>{ parent.label }</span>
				</a>
			</li>
			<li aria-current="page">
				<Text
					className="admin-app__page-header-title"
					dir="auto"
					variant="heading-lg"
					render={ <h1 /> }
				>
					{ children }
				</Text>
			</li>
		</ol>
	</nav>
);
