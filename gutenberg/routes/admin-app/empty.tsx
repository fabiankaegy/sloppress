import { EmptyState } from '@wordpress/ui';
import type { ReactNode } from 'react';

/**
 * Says that there is nothing, and what to do next. It looks the same on every screen.
 *
 * @param props
 * @param props.title    What is missing.
 * @param props.text     Why, or what will be here.
 * @param props.children The next step: a button or a link.
 */
export function Empty( {
	title,
	text,
	children,
}: {
	title: string;
	text?: ReactNode;
	children?: ReactNode;
} ) {
	return (
		<EmptyState.Root className="admin-app__empty">
			<EmptyState.Title>
				{ /* The messages of WordPress are sentences. */ }
				{ title.replace( /\.$/, '' ) }
			</EmptyState.Title>
			{ text && (
				<EmptyState.Description>{ text }</EmptyState.Description>
			) }
			{ children && (
				<EmptyState.Actions>{ children }</EmptyState.Actions>
			) }
		</EmptyState.Root>
	);
}
