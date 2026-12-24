import { Button as WCButton } from '@wordpress/components';
import { memo, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { check, closeSmall } from '@wordpress/icons';
import { TextareaControl } from '@wordpress/ui';
import type { KeyboardEvent } from 'react';
import type { Decision, Part } from './types';

/** From the old to the new value. The styles turn it around in languages from right to left. */
const Arrow = () => (
	<span className="admin-app__site-draft-arrow">{ ' → ' }</span>
);

/**
 * What a part changes: its words, its settings, and its images.
 *
 * @param props
 * @param props.part The part.
 */
function Difference( {
	part: { kind, words, settings, images },
}: {
	part: Part;
} ) {
	return (
		<>
			{ words.length > 0 && (
				<span className="admin-app__site-draft-words">
					{ words.map( ( { kind: piece, text }, index ) => {
						// All of it is new or gone, and the label says so.
						const Tag =
							kind !== 'changed' || piece === 'same'
								? 'span'
								: ( { new: 'ins', gone: 'del' } as const )[
										piece
									];
						return (
							<span key={ index }>
								<Tag>{ text }</Tag>{ ' ' }
							</span>
						);
					} ) }
				</span>
			) }
			{ settings.map( ( { name, from, to }, index ) => (
				<span key={ index } className="admin-app__site-draft-setting">
					{ name && `${ name }: ` }
					<del>{ from || __( 'none' ) }</del>
					<Arrow />
					<ins>{ to || __( 'none' ) }</ins>
				</span>
			) ) }
			{ images && (
				<span className="admin-app__site-draft-images">
					{ images.from && (
						<img src={ images.from } alt={ __( 'Before' ) } />
					) }
					{ images.from && images.to && <Arrow /> }
					{ images.to && (
						<img src={ images.to } alt={ __( 'After' ) } />
					) }
				</span>
			) }
		</>
	);
}

/**
 * Says what happened to a part, or what someone decided.
 *
 * @param part       The part.
 * @param part.kind  What the site draft does.
 * @param part.state The decision.
 */
function getStateLabel( { kind, state }: Part ) {
	if ( state ) {
		return state === 'accepted' ? __( 'Accepted' ) : __( 'Rejected' );
	}
	return {
		added: __( 'New' ),
		changed: __( 'Changed' ),
		removed: __( 'Removed' ),
	}[ kind ];
}

/** What the rows of a list can do. These never change, so that a row only renders when it is different itself. */
export interface PartHandlers {
	/** Shows a part on the page. On a phone, that opens the page. */
	onShow: ( postId: number, part: Part, isOnPhone?: boolean ) => void;
	/** Moves to another one, or decides. */
	onKeyDown: ( event: KeyboardEvent, postId: number, part: Part ) => void;
	/** Accepts or rejects one, or all of the page without an ID. */
	onDecide: ( postId: number, decision: Decision ) => void;
	/** Opens and closes the field for a reason. */
	setIsRejecting: ( isRejecting: boolean ) => void;
}

/**
 * One part of a change, such as a paragraph, to accept or to reject.
 *
 * @param props
 * @param props.postId      The post that it changes.
 * @param props.part        The part.
 * @param props.isActive    Whether the page shows it.
 * @param props.canDecide   Whether someone can accept and reject it.
 * @param props.isRejecting Whether someone writes a reason.
 * @param props.handlers    What it can do.
 */
const PartRow = memo( function UnmemoizedPartRow( {
	postId,
	part,
	isActive,
	canDecide,
	isRejecting,
	handlers: { onShow, onKeyDown, onDecide, setIsRejecting },
}: {
	postId: number;
	part: Part;
	isActive: boolean;
	canDecide: boolean;
	isRejecting: boolean;
	handlers: PartHandlers;
} ) {
	const [ reason, setReason ] = useState( '' );
	const { id, kind, label, words, state } = part;
	const text = words
		.filter( ( piece ) => piece.kind !== 'gone' )
		.map( ( piece ) => piece.text )
		.join( ' ' );
	const name = text ? `${ label }: ${ text }` : label;
	const isReasonOpen = isRejecting && state !== 'rejected';
	const ref = useRef< HTMLLIElement >( null );
	useEffect( () => {
		if ( isActive ) {
			// All of it, also with the field for a reason.
			ref.current?.scrollIntoView( {
				block: 'nearest',
				behavior: 'instant',
			} );
		}
	}, [ isActive, isReasonOpen ] );
	return (
		<li
			ref={ ref }
			className={ [
				'admin-app__site-draft-part',
				`is-${ kind }`,
				state && `is-${ state }`,
				isActive && 'is-active',
			]
				.filter( Boolean )
				.join( ' ' ) }
		>
			<div>
				<button
					type="button"
					data-part={ `${ postId }-${ id }` }
					aria-current={ isActive || undefined }
					aria-keyshortcuts="A R ArrowUp ArrowDown"
					onClick={ () => onShow( postId, part, true ) }
					onKeyDown={ ( event ) => onKeyDown( event, postId, part ) }
				>
					<span>{ `${ label } · ${ getStateLabel( part ) }` }</span>{ ' ' }
					<Difference part={ part } />
				</button>
				{ canDecide && (
					<>
						<WCButton
							size="compact"
							icon={ check }
							isPressed={ state === 'accepted' && ! isReasonOpen }
							label={ sprintf(
								/* translators: %s: What changed, such as "Title: Opening hours". */
								__( 'Accept %s' ),
								name
							) }
							showTooltip={ false }
							onClick={ () =>
								onDecide( postId, {
									partId: id,
									state:
										state === 'accepted' ? '' : 'accepted',
								} )
							}
						/>
						<WCButton
							size="compact"
							icon={ closeSmall }
							isPressed={ state === 'rejected' || isReasonOpen }
							label={ sprintf(
								/* translators: %s: What changed, such as "Title: Opening hours". */
								__( 'Reject %s' ),
								name
							) }
							showTooltip={ false }
							onClick={ () => {
								if ( state === 'rejected' ) {
									onDecide( postId, {
										partId: id,
										state: '',
									} );
								} else {
									onShow( postId, part );
									setIsRejecting( ! isRejecting );
								}
							} }
						/>
					</>
				) }
			</div>
			{ state === 'rejected' && part.reason && <p>{ part.reason }</p> }
			{ isReasonOpen && (
				<form
					onSubmit={ ( event ) => {
						event.preventDefault();
						setReason( '' );
						onDecide( postId, {
							partId: id,
							state: 'rejected',
							reason: reason.trim(),
						} );
					} }
				>
					<TextareaControl
						label={ __( 'Reason' ) }
						description={ __(
							'It becomes a note at this place in the editor.'
						) }
						value={ reason }
						onValueChange={ setReason }
						rows={ 2 }
						onKeyDown={ ( event ) => {
							if ( event.key === 'Escape' ) {
								event.preventDefault();
								setIsRejecting( false );
							}
							if (
								event.key === 'Enter' &&
								! event.shiftKey &&
								! event.nativeEvent.isComposing
							) {
								event.preventDefault();
								event.currentTarget.form?.requestSubmit();
							}
						} }
						// eslint-disable-next-line jsx-a11y/no-autofocus -- Someone just asked for this field.
						autoFocus
					/>
					<WCButton type="submit" variant="secondary" size="compact">
						{ __( 'Reject' ) }
					</WCButton>
				</form>
			) }
		</li>
	);
} );

/**
 * Everything that a suggestion changes on one page.
 *
 * @param props
 * @param props.postId      The post that it changes.
 * @param props.parts       The parts.
 * @param props.canDecide   Whether someone can accept and reject them.
 * @param props.activeId    The one that the page shows.
 * @param props.isRejecting Whether that one gets a reason.
 * @param props.handlers    What the rows can do.
 */
export function Parts( {
	postId,
	parts,
	canDecide,
	activeId,
	isRejecting,
	handlers,
}: {
	postId: number;
	parts: Part[];
	canDecide: boolean;
	activeId?: string;
	isRejecting: boolean;
	handlers: PartHandlers;
} ) {
	const isAllAccepted = parts.every( ( { state } ) => state === 'accepted' );
	return (
		<div className="admin-app__site-draft-parts">
			<ul>
				{ parts.map( ( part ) => (
					<PartRow
						key={ part.id }
						postId={ postId }
						part={ part }
						isActive={ part.id === activeId }
						canDecide={ canDecide }
						isRejecting={ part.id === activeId && isRejecting }
						handlers={ handlers }
					/>
				) ) }
			</ul>
			{ canDecide && parts.length > 1 && ! isAllAccepted && (
				<WCButton
					variant="tertiary"
					size="compact"
					onClick={ () =>
						handlers.onDecide( postId, { state: 'accepted' } )
					}
				>
					{ __( 'Accept all on this page' ) }
				</WCButton>
			) }
		</div>
	);
}
