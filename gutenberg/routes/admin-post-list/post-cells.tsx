import {
	drafts,
	notAllowed,
	pending,
	published,
	scheduled,
	trash,
} from '@wordpress/icons';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import type { Post } from './types';

/*
 * The cells of what quick edit and the actions change. The browser needs them too, to show a
 * change before the server has made it.
 */

const STATUS_ICONS: Record< string, ReactNode > = {
	draft: drafts,
	future: scheduled,
	pending,
	private: notAllowed,
	publish: published,
	trash,
};

export function Title( { title, states }: Pick< Post, 'title' | 'states' > ) {
	return (
		<span className="admin-post-list__title">
			<span
				className="admin-post-list__title-text admin-app__phone-title"
				dir="auto"
			>
				{ title || __( '(no title)' ) }
			</span>
			{ states.map( ( state ) => (
				<span key={ state } className="admin-app__badge">
					{ state }
				</span>
			) ) }
		</span>
	);
}

export function Status( {
	status,
	statusLabel,
}: Pick< Post, 'status' | 'statusLabel' > ) {
	return (
		<span className="admin-post-list__icon-cell">
			{ STATUS_ICONS[ status ] && (
				<span className="admin-post-list__icon">
					{ STATUS_ICONS[ status ] }
				</span>
			) }
			<span>{ statusLabel }</span>
		</span>
	);
}
