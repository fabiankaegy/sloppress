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

/**
 * Returns what the list says behind the title of a post. Without a column for the status, that
 * is also a status such as "Draft".
 *
 * @param post             The post.
 * @param post.status
 * @param post.statusLabel The name of the status, when the list has no column for it.
 * @param post.states      What WordPress says behind the title.
 */
export const getTitleStates = ( {
	status,
	statusLabel,
	states,
}: Pick< Post, 'status' | 'states' > & { statusLabel?: string } ) =>
	statusLabel && status !== 'publish' ? [ statusLabel, ...states ] : states;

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
