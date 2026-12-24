import type { ReactNode, Ref } from 'react';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './panels.css';

/**
 * The panel next to the main one, which is the header and the content of the screen. See
 * `panels.css` for the layout.
 *
 * @param props
 * @param props.panelRef  The element.
 * @param props.title     The title.
 * @param props.back      A button in front of it, which only narrow screens show.
 * @param props.actions   Buttons after it.
 * @param props.footer    What stays at the bottom.
 * @param props.isOpen    Whether it shows.
 * @param props.isEmpty   Whether there is nothing in it, so narrow screens do not show it.
 * @param props.isFile    Whether it is for the screen of one file, where it can not be closed.
 * @param props.isReady   Whether opening and closing it is animated.
 * @param props.onEscape  Called for the Escape key.
 * @param props.scrollKey Another one starts at the top.
 * @param props.children  The content.
 */
export function Panel( {
	panelRef,
	title,
	back,
	actions,
	footer,
	isOpen = true,
	isEmpty = false,
	isFile = false,
	isReady = false,
	onEscape,
	scrollKey,
	children,
}: {
	panelRef?: Ref< HTMLElement >;
	title: string;
	back?: ReactNode;
	actions?: ReactNode;
	footer?: ReactNode;
	isOpen?: boolean;
	isEmpty?: boolean;
	isFile?: boolean;
	isReady?: boolean;
	onEscape?: () => void;
	scrollKey?: string;
	children: ReactNode;
} ) {
	return (
		// eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions -- Escape goes back.
		<aside
			ref={ panelRef }
			className={
				isFile
					? 'admin-app__panel-side is-file'
					: 'admin-app__panel-side'
			}
			aria-label={ title }
			tabIndex={ -1 }
			data-closed={ isOpen ? undefined : '' }
			data-empty={ isEmpty ? '' : undefined }
			data-ready={ isReady ? '' : undefined }
			onKeyDown={ ( event ) => {
				if (
					onEscape &&
					event.key === 'Escape' &&
					! event.defaultPrevented
				) {
					onEscape();
				}
			} }
		>
			<header className="admin-app__panel-header">
				{ back }
				<h2 dir="auto">{ title }</h2>
				{ actions }
			</header>
			<div key={ scrollKey } className="admin-app__panel-content">
				{ children }
			</div>
			{ footer && (
				<footer className="admin-app__panel-footer">{ footer }</footer>
			) }
		</aside>
	);
}
