import type { ReactNode } from 'react';
import './notice.css';

interface NoticeProps {
	/** What it is about. The color follows it. */
	tone?: 'info' | 'success' | 'warning';
	title: string;
	children: ReactNode;
	/** Shows a button that calls this. */
	onClose?: () => void;
}

/** Something that people should know before they go on. */
export function Notice( { tone = 'info', title, children, onClose }: NoticeProps ) {
	return (
		<div className={ `demo-notice is-${ tone }` }>
			<strong>{ title }</strong>
			<div>{ children }</div>
			{ onClose && (
				<button type="button" onClick={ onClose }>
					Close
				</button>
			) }
		</div>
	);
}
