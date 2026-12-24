import { chevronDown } from '@wordpress/icons';
import { Icon } from '@wordpress/ui';
import type { ReactNode } from 'react';

/**
 * Something with details that open and close. The browser does that, so it also works before
 * React is ready.
 *
 * @param props
 * @param props.id       The ID of the button, for the URL.
 * @param props.title    The title.
 * @param props.detail   What is next to the title.
 * @param props.isOpen   Whether it opens. Without it, only the user does that.
 * @param props.onClick  Runs when the user opens or closes it.
 * @param props.children The details.
 */
export function Disclosure( {
	id,
	title,
	detail,
	isOpen,
	onClick,
	children,
}: {
	id?: string;
	title: ReactNode;
	detail?: ReactNode;
	isOpen?: boolean;
	onClick?: () => void;
	children: ReactNode;
} ) {
	return (
		<details className="admin-app__disclosure" open={ isOpen }>
			<summary id={ id } onClick={ onClick }>
				{ title }
				{ detail }
				<Icon icon={ chevronDown } />
			</summary>
			<div className="admin-app__disclosure-content">{ children }</div>
		</details>
	);
}
