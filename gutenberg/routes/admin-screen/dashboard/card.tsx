import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	arrowDown,
	arrowLeft,
	arrowRight,
	arrowUp,
	chevronDown,
	chevronUp,
	cog,
	dragHandle,
	Icon,
	moreVertical,
	unseen,
} from '@wordpress/icons';
import type { ReactNode } from 'react';
import type { Direction } from './layout';
import type { Widget } from './types';

/**
 * A widget. It has the classes and the ID of the classic meta box, because the styles and
 * scripts of plugins look for them.
 *
 * @param props
 * @param props.widget      The widget.
 * @param props.isClosed    Whether only its title shows.
 * @param props.getMoves    Returns the directions that it can move to.
 * @param props.onMove      Moves it.
 * @param props.onToggle    Shows or hides its content.
 * @param props.hideLabel   What that is called.
 * @param props.onHide      Takes it off the screen.
 * @param props.onConfigure Opens its settings.
 * @param props.onDragStart Gets the event of the pointer on its header.
 * @param props.children    The content.
 */
export function Card( {
	widget: { id, title, classes, hasControl, canMove },
	isClosed,
	getMoves,
	onMove,
	onToggle,
	hideLabel,
	onHide,
	onConfigure,
	onDragStart,
	children,
}: {
	widget: Widget;
	isClosed: boolean;
	getMoves: () => Direction[];
	onMove: ( direction: Direction ) => void;
	onToggle: () => void;
	hideLabel: string;
	onHide: () => void;
	onConfigure: () => void;
	onDragStart: ( event: React.PointerEvent ) => void;
	children: ReactNode;
} ) {
	const ref = useRef< HTMLElement >( null );
	// Scripts can add classes, too, so React does not change them later.
	const [ className ] = useState(
		`postbox admin-app__card ${ classes } ${ isClosed ? 'closed' : '' }`
			.replace( /\s+/g, ' ' )
			.trim()
	);
	useLayoutEffect(
		() => void ref.current!.classList.toggle( 'closed', isClosed ),
		[ isClosed ]
	);

	const renderMoves = ( onClose: () => void ) => {
		const moves = getMoves();
		const items: [ Direction, string, typeof arrowUp ][] = [
			[ 'up', __( 'Move up' ), arrowUp ],
			[ 'down', __( 'Move down' ), arrowDown ],
			[ 'previous', __( 'Move to the previous column' ), arrowLeft ],
			[ 'next', __( 'Move to the next column' ), arrowRight ],
		];
		return items.map( ( [ direction, label, icon ] ) => (
			<MenuItem
				key={ direction }
				icon={ icon }
				iconPosition="left"
				disabled={ ! moves.includes( direction ) }
				className={ `is-${ direction }` }
				onClick={ () => {
					onMove( direction );
					onClose();
				} }
			>
				{ label }
			</MenuItem>
		) );
	};

	return (
		<section
			ref={ ref }

			id={ id }
			className={ className }
			aria-labelledby={ `${ id }-title` }
			suppressHydrationWarning
		>
			{ /* The menu has the same for the keyboard. */ }
			<header
				className="postbox-header"
				onPointerDown={ canMove ? onDragStart : undefined }
			>
				{ canMove && (
					<span className="admin-app__card-handle" aria-hidden="true">
						<Icon icon={ dragHandle } size={ 20 } />
					</span>
				) }
				<h2 className="hndle" id={ `${ id }-title` }>
					{ title }
				</h2>
				<div className="admin-app__card-actions">
					<WCButton
						size="small"
						icon={ isClosed ? chevronDown : chevronUp }
						label={
							isClosed
								? sprintf(
										/* translators: %s: The name of a widget. */
										__( 'Expand %s' ),
										title
									)
								: sprintf(
										/* translators: %s: The name of a widget. */
										__( 'Collapse %s' ),
										title
									)
						}
						aria-expanded={ ! isClosed }
						onClick={ onToggle }
					/>
					<DropdownMenu
						icon={ moreVertical }
						label={ sprintf(
							/* translators: %s: The name of a widget. */
							__( 'Options for %s' ),
							title
						) }
						toggleProps={ { size: 'small' } }
						popoverProps={ { placement: 'bottom-end' } }
					>
						{ ( { onClose } ) => (
							<>
								{ hasControl && (
									<MenuGroup>
										<MenuItem
											icon={ cog }
											iconPosition="left"
											onClick={ () => {
												onConfigure();
												onClose();
											} }
										>
											{ __( 'Configure' ) }
										</MenuItem>
									</MenuGroup>
								) }
								{ canMove && (
									<MenuGroup>
										{ renderMoves( onClose ) }
									</MenuGroup>
								) }
								<MenuGroup>
									<MenuItem
										icon={ unseen }
										iconPosition="left"
										onClick={ () => {
											onHide();
											onClose();
										} }
									>
										{ hideLabel }
									</MenuItem>
								</MenuGroup>
							</>
						) }
					</DropdownMenu>
				</div>
			</header>
			{ children }
		</section>
	);
}
