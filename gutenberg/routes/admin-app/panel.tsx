import { useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { chevronLeft, closeSmall } from '@wordpress/icons';
import { Text } from '@wordpress/ui';
import type { ReactNode } from 'react';
import { AdminPage } from './admin-page';
import { FrameIconButton } from './icon-button';

/**
 * How wide a panel is next to another one: the rest of the room, a list with a preview, a
 * tree of links, or a few fields.
 */
export type PanelWidth = 'fill' | 'list' | 'navigation' | 'details';

const isHidden = ( element: Element | null ) =>
	! element ||
	element === document.body ||
	! element.isConnected ||
	! element.getClientRects().length;

/**
 * A panel next to the content of a screen, for the `panels` of `AdminScreen`.
 *
 * Without room for all panels, the last one that is open shows, with a button to go back.
 * The styles decide that, because the server does not know how wide the window is.
 *
 * @param props
 * @param props.title      The title, which is also the name of the panel.
 * @param props.heading    What shows in place of the title, such as a menu with the title on its button.
 * @param props.hasHeader  Whether there is a header. One with a way back always shows without room for other panels.
 * @param props.badges     What is next to the title.
 * @param props.actions    Buttons at the end of the header.
 * @param props.footer     What stays at the bottom, such as a button to save.
 * @param props.width      How wide it is.
 * @param props.hasPadding Whether there is room around the content.
 * @param props.isOpen     Whether to show it when there is no room for all panels.
 * @param props.canClose   Whether it only shows while it is open, also when there is room.
 * @param props.onClose    Called when the user goes back, or closes it.
 * @param props.children   The content.
 */
export function AdminPanel( {
	title,
	heading,
	hasHeader = true,
	badges,
	actions,
	footer,
	width = 'fill',
	hasPadding = false,
	isOpen,
	canClose = false,
	onClose,
	children,
}: {
	title: string;
	heading?: ReactNode;
	hasHeader?: boolean;
	badges?: ReactNode;
	actions?: ReactNode;
	footer?: ReactNode;
	width?: PanelWidth;
	hasPadding?: boolean;
	isOpen: boolean;
	canClose?: boolean;
	onClose: () => void;
	children: ReactNode;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	const openerRef = useRef< Element >( null );

	// The focus only moves when what had it is not there anymore.
	const wasOpenRef = useRef( isOpen );
	useLayoutEffect( () => {
		if ( wasOpenRef.current === isOpen ) {
			return;
		}
		wasOpenRef.current = isOpen;
		const { activeElement } = document;
		if ( isOpen ) {
			openerRef.current = activeElement;
		}
		// One that closes with an animation is still there for a moment.
		const isLeaving =
			! isOpen && canClose && ref.current?.contains( activeElement );
		if ( isLeaving || isHidden( activeElement ) ) {
			const next = isOpen ? ref.current : openerRef.current;
			( next as HTMLElement | null )?.focus();
		}
	}, [ isOpen, canClose ] );

	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions -- For the Escape key of what is in it.
		<div
			ref={ ref }
			tabIndex={ -1 }
			onKeyDown={ ( event ) => {
				if (
					canClose &&
					event.key === 'Escape' &&
					// Then it is for the word that someone writes, for example in Japanese.
					! event.nativeEvent.isComposing &&
					! event.defaultPrevented
				) {
					onClose();
				}
			} }
			className={ [
				`admin-app__panel is-${ width }`,
				isOpen && 'is-open',
				canClose && 'can-close',
				! hasHeader && 'has-no-header',
			]
				.filter( Boolean )
				.join( ' ' ) }
		>
			<AdminPage
				className="admin-app__page"
				ariaLabel={ title }
				breadcrumbs={
					<>
						<FrameIconButton
							className="admin-app__panel-back"
							icon={ chevronLeft }
							label={ __( 'Back' ) }
							onClick={ onClose }
						/>
						<Text
							className="admin-app__panel-title"
							render={ <h2 /> }
							variant="heading-lg"
						>
							{ heading || title }
						</Text>
					</>
				}
				badges={ badges }
				actions={
					<>
						{ actions }
						{ canClose && (
							<FrameIconButton
								className="admin-app__panel-close"
								icon={ closeSmall }
								label={ __( 'Close' ) }
								onClick={ onClose }
							/>
						) }
					</>
				}
			>
				<div
					className={ `admin-app__panel-content${
						hasPadding ? ' has-padding' : ''
					}` }
				>
					{ children }
				</div>
				{ footer && (
					<div className="admin-app__panel-footer">{ footer }</div>
				) }
			</AdminPage>
		</div>
	);
}
