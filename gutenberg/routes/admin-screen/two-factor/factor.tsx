import { Icon } from '@wordpress/icons';
import type { ReactNode } from 'react';

/**
 * One thing that someone can log in with.
 *
 * @param props
 * @param props.icon     The icon.
 * @param props.title    What it is.
 * @param props.badge    Its state, when it is special.
 * @param props.text     What is known about it.
 * @param props.list     What belongs to it, below the text.
 * @param props.children The buttons.
 */
export function Factor( {
	icon,
	title,
	badge,
	text,
	list,
	children,
}: {
	icon: React.JSX.Element;
	title: string;
	badge?: ReactNode;
	text: string;
	list?: ReactNode;
	children?: ReactNode;
} ) {
	return (
		<li className="two-factor__factor">
			<span className="two-factor__icon">
				<Icon icon={ icon } />
			</span>
			<div className="two-factor__factor-text">
				<h3>
					{ title } { badge }
				</h3>
				<p>{ text }</p>
				{ list }
			</div>
			<div className="two-factor__factor-actions">{ children }</div>
		</li>
	);
}
