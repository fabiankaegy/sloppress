import { Button as WCButton } from '@wordpress/components';
import { useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { Conflict } from './types';

/**
 * One version of what both changed.
 *
 * @param props
 * @param props.title    Which version it is.
 * @param props.value    A text, or the address of a page with the block.
 * @param props.isPage   Whether it is an address.
 * @param props.label    The text of the button.
 * @param props.onChoose Chooses it.
 */
function Version( {
	title,
	value,
	isPage,
	label,
	onChoose,
}: {
	title: string;
	value: string;
	isPage: boolean;
	label: string;
	onChoose: () => void;
} ) {
	const [ height, setHeight ] = useState( 160 );
	return (
		<section className="admin-app__site-draft-version">
			<h3>{ title }</h3>
			{ isPage ? (
				<iframe
					src={ value }
					className="admin-app__site-draft-version-page"
					title={ title }
					sandbox="allow-same-origin allow-scripts"
					style={ { height } }
					onLoad={ ( { currentTarget } ) =>
						setHeight(
							Math.min(
								currentTarget.contentDocument?.body
									.scrollHeight ?? 160,
								480
							)
						)
					}
				/>
			) : (
				<p>{ value || __( '(empty)' ) }</p>
			) }
			<WCButton
				variant="secondary"
				__next40pxDefaultSize
				onClick={ onChoose }
			>
				{ label }
			</WCButton>
		</section>
	);
}

/**
 * Both versions of what changed in the site draft and on the live site, to choose
 * one, or to write another one with both in view.
 *
 * @param props
 * @param props.conflict What both changed.
 * @param props.editUrl  The address of the editor.
 * @param props.onChoose Chooses a version. The second argument is another text.
 */
export function ConflictChoice( {
	conflict: { isPage, ours, live, text },
	editUrl,
	onChoose,
}: {
	conflict: Conflict;
	editUrl: string | null;
	onChoose: ( version: 'ours' | 'live', text?: string ) => void;
} ) {
	const [ isEditing, setIsEditing ] = useState( false );
	const labelId = useId();
	const textRef = useRef< HTMLDivElement >( null );
	return (
		<>
			<div className="admin-app__site-draft-conflict">
				<Version
					title={ __( 'In this site draft' ) }
					label={ __( 'Use the site draft' ) }
					value={ ours }
					isPage={ isPage }
					onChoose={ () => onChoose( 'ours' ) }
				/>
				<Version
					title={ __( 'Live now' ) }
					label={ __( 'Keep the live version' ) }
					value={ live }
					isPage={ isPage }
					onChoose={ () => onChoose( 'live' ) }
				/>
			</div>
			{ text !== null && ! isEditing && (
				<div>
					<WCButton
						variant="tertiary"
						__next40pxDefaultSize
						onClick={ () => setIsEditing( true ) }
					>
						{ __( 'Write another version' ) }
					</WCButton>
				</div>
			) }
			{ text !== null && isEditing && (
				<section className="admin-app__site-draft-version">
					<h3 id={ labelId }>{ __( 'Another version' ) }</h3>
					<div
						ref={ ( element ) => {
							if ( element && ! textRef.current ) {
								element.focus();
							}
							textRef.current = element;
						} }
						className="admin-app__site-draft-text"
						role="textbox"
						aria-multiline="true"
						aria-labelledby={ labelId }
						tabIndex={ 0 }
						contentEditable
						suppressContentEditableWarning
						dangerouslySetInnerHTML={ { __html: text } }
						onKeyDown={ ( event ) => {
							// It is one block, so it has no paragraphs.
							if ( event.key === 'Enter' ) {
								event.preventDefault();
							}
						} }
					/>
					<WCButton
						variant="primary"
						__next40pxDefaultSize
						onClick={ () =>
							onChoose( 'ours', textRef.current!.innerHTML )
						}
					>
						{ __( 'Use this version' ) }
					</WCButton>
				</section>
			) }
			{ text === null && editUrl && (
				<div>
					<WCButton
						variant="tertiary"
						__next40pxDefaultSize
						href={ editUrl }
					>
						{ __( 'Write another version in the editor' ) }
					</WCButton>
				</div>
			) }
		</>
	);
}
