import type { ReactNode } from 'react';
import { formatNumber } from '../format';

/**
 * Numbers about the site, with links to what they count.
 *
 * @param props
 * @param props.items    The numbers.
 * @param props.children More items.
 */
export function Figures( {
	items,
	children,
}: {
	items: { label: string; count: number; href?: string | null }[];
	children?: ReactNode;
} ) {
	return (
		<ul className="admin-app__figures">
			{ items.map( ( { label, count, href } ) => {
				const content = (
					<>
						<strong>{ formatNumber( count ) }</strong> { label }
					</>
				);
				return (
					<li key={ label }>
						{ href ? (
							<a href={ href }>{ content }</a>
						) : (
							<span>{ content }</span>
						) }
					</li>
				);
			} ) }
			{ children }
		</ul>
	);
}
