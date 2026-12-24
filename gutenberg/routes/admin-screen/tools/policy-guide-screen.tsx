'use client';

import { speak } from '@wordpress/a11y';
import { Button as WCButton } from '@wordpress/components';
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { Badge } from '@wordpress/ui';
import { getNavigation } from '../tabs';
import { copy } from './copy';
import { Section } from './section';
import type { Policy, PolicyGuide, ToolProps } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/**
 * Copies a text without the notes that say what to write.
 *
 * @param element The element with the text.
 */
function copyPolicy( element: HTMLElement ) {
	const content = element.cloneNode( true ) as HTMLElement;
	content
		.querySelectorAll( '.privacy-policy-tutorial' )
		.forEach( ( note ) => note.remove() );
	const text = Array.from(
		content.querySelectorAll( 'h1, h2, h3, h4, h5, h6, p, li' ),
		( { textContent } ) => textContent?.trim()
	);
	return copy(
		text.filter( Boolean ).join( '\n\n' ) || content.textContent!.trim(),
		content.innerHTML.trim()
	);
}

/**
 * A long text. It shows its start until someone opens it.
 *
 * @param props
 * @param props.html The text.
 * @param props.name The name of the plugin or theme that it is from, when it can be copied.
 */
function PolicyText( { html, name }: { html: string; name?: string } ) {
	const id = useId();
	const ref = useRef< HTMLDivElement >( null );
	const [ isOpen, setIsOpen ] = useState( false );
	const [ isShort, setIsShort ] = useState( false );
	const [ isCopied, setIsCopied ] = useState( false );
	useEffect( () => {
		const { scrollHeight, clientHeight } = ref.current!;
		setIsShort( scrollHeight <= clientHeight + 1 );
	}, [ html ] );
	useEffect( () => {
		if ( isCopied ) {
			const timeout = setTimeout( () => setIsCopied( false ), 3000 );
			return () => clearTimeout( timeout );
		}
		return undefined;
	}, [ isCopied ] );

	return (
		<div className="admin-app__policy">
			<div
				id={ id }
				ref={ ref }
				className={ `admin-app__policy-text admin-app__plugin-html ${
					isOpen || isShort ? 'is-open' : ''
				}`.trim() }
				// A link in it that does not show can have the focus.
				onFocus={ ( { target } ) =>
					target !== ref.current && setIsOpen( true )
				}
				dangerouslySetInnerHTML={ { __html: html } }
			/>
			{ ( ! isShort || name ) && (
				<div className="admin-app__policy-actions">
					{ ! isShort && (
						<WCButton
							variant="tertiary"
							size="compact"
							aria-expanded={ isOpen }
							aria-controls={ id }
							onClick={ () => setIsOpen( ! isOpen ) }
						>
							{ isOpen ? __( 'Show less' ) : __( 'Show all' ) }
						</WCButton>
					) }
					{ name && (
						<WCButton
							variant="secondary"
							size="compact"
							aria-label={
								isCopied
									? undefined
									: sprintf(
											/* translators: %s: The name of a plugin or theme. */
											__(
												'Copy suggested policy text from %s.'
											),
											name
										)
							}
							onClick={ () =>
								void copyPolicy( ref.current! ).then(
									() => {
										setIsCopied( true );
										speak(
											__(
												'The suggested policy text has been copied to your clipboard.'
											)
										);
									},
									() =>
										speak(
											__(
												'The text could not be copied.'
											),
											'assertive'
										)
								)
							}
						>
							{ isCopied
								? __( 'Copied!' )
								: __(
										'Copy suggested policy text to clipboard'
									) }
						</WCButton>
					) }
				</div>
			) }
		</div>
	);
}

function PolicySection( {
	policy: { name, badge, removed, html },
}: {
	policy: Policy;
} ) {
	return (
		<Section
			title={
				<>
					{ name }{ ' ' }
					{ badge && (
						<Badge intent={ removed ? 'high' : 'informational' }>
							{ badge }
						</Badge>
					) }
				</>
			}
			description={
				removed ||
				sprintf(
					/* translators: %s: The name of a plugin or theme. */
					__(
						'Suggested text from %s. Copy it into your policy page and edit it to fit your site.'
					),
					name
				)
			}
		>
			<PolicyText html={ html } name={ removed ? undefined : name } />
		</Section>
	);
}

/**
 * The guide for the privacy policy, with the texts that WordPress, the theme and plugins suggest.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The texts.
 */
export function PolicyGuideScreen( {
	screen,
	tool,
}: ToolProps< PolicyGuide > ) {
	const admin = useAdminScreen( screen );
	const [ firstParagraph, ...introduction ] = tool.introduction;
	return (
		<AdminScreen
			admin={ admin }
			navigation={ getNavigation( screen ) }
			menu={
				tool.editUrl && (
					<WCButton
						variant="secondary"
						size="compact"
						href={ tool.editUrl }
					>
						{ __( 'Edit your policy page' ) }
					</WCButton>
				)
			}
		>
			<div className="admin-app__tool">
				<div className="admin-app__sections">
					<Section
						title={ __( 'Introduction' ) }
						description={ firstParagraph }
					>
						{ introduction.map( ( paragraph ) => (
							<p key={ paragraph }>{ paragraph }</p>
						) ) }
					</Section>
					<Section
						title={ __( 'Privacy Policy Guide' ) }
						description={ __(
							'The sections a policy usually has, with a note under each heading on what it should say.'
						) }
					>
						<PolicyText html={ tool.guide } />
					</Section>
					<h2 className="admin-app__policies-title">
						{ __( 'Policies' ) }
					</h2>
					{ tool.policies.map( ( policy ) => (
						<PolicySection
							key={ `${ policy.name } ${ policy.badge }` }
							policy={ policy }
						/>
					) ) }
				</div>
			</div>
		</AdminScreen>
	);
}
