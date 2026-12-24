import type { ReactNode } from 'react';

/**
 * The title of a section, with the number of its updates.
 *
 * @param props
 * @param props.count    The number of updates.
 * @param props.children The title.
 */
export function SectionTitle( {
	count,
	children,
}: {
	count: number;
	children: ReactNode;
} ) {
	return (
		<>
			{ children }
			{ count > 0 && (
				<span className="admin-app__update-count">
					{ count.toLocaleString() }
				</span>
			) }
		</>
	);
}
