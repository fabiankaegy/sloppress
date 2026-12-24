'use client';

import { Button as WCButton } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { Badge, EmptyState } from '@wordpress/ui';
import { HiddenFields } from '../meta-boxes/hidden-fields';
import { SaveButton } from '../meta-boxes/save-button';
import { ServerHtml } from '../server-html';
import { getHue, getInitials } from '../tools/tile';
import type { ToolProps } from '../tools/types';
import { useForms } from '../use-forms';
import type { MySites } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import '../forms.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/**
 * All sites of the user in a network. The user picks the primary one here, and plugins can
 * have settings for each site.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The sites.
 */
export function MySitesScreen( { screen, tool }: ToolProps< MySites > ) {
	const { sites, fields, canSave } = tool;
	const admin = useAdminScreen( screen );
	const ref = useRef< HTMLDivElement >( null );
	useForms( ref, screen, admin );
	// The one that the user has just picked, until the server has answered.
	const [ picked, setPicked ] = useState< number >();
	const primary = picked ?? tool.primary;

	const pick = async ( id: number ) => {
		const data = new FormData( ref.current!.querySelector( 'form' )! );
		data.set( 'primary_blog', String( id ) );
		setPicked( id );
		await admin.submit( ( send ) =>
			send( window.location.href, { method: 'POST', body: data } )
		);
		setPicked( undefined );
	};

	const renderPart = ( name: string ) =>
		screen.parts?.[ name ] && (
			<ServerHtml name={ name } html={ screen.parts[ name ] } />
		);

	return (
		<AdminScreen
			admin={ admin }
			count={
				sites.length > 1
					? sprintf(
							/* translators: %d: Number of sites. */
							__( '%d sites' ),
							sites.length
						)
					: undefined
			}
		>
			<div ref={ ref } className="admin-app__my-sites">
				{ ! sites.length && (
					<EmptyState.Root>
						<EmptyState.Title>
							{ __( 'You have no sites yet' ) }
						</EmptyState.Title>
						<EmptyState.Description>
							{ __(
								'A site shows up here when someone adds you to it.'
							) }
						</EmptyState.Description>
					</EmptyState.Root>
				) }
				{ sites.length > 0 && (
					// eslint-disable-next-line no-restricted-syntax -- Plugins look for it.
					<form id="myblogs" method="post">
						<HiddenFields fields={ fields } />
						{ primary !== null && (
							<input
								type="hidden"
								name="primary_blog"
								value={ primary }
							/>
						) }
						<div className="admin-app__my-sites-content">
							{ renderPart( 'settings' ) }
							<ul className="admin-app__sites">
								{ sites.map(
									( { id, name, address, links } ) => (
										<li key={ id }>
											<div className="admin-app__site-header">
												<span
													className="admin-app__tile"
													style={
														{
															'--hue': getHue(
																name || address
															),
														} as React.CSSProperties
													}
													aria-hidden="true"
												>
													{ getInitials(
														name || address
													) }
												</span>
												<div>
													<h2>{ name || address }</h2>
													{ name && (
														<p>{ address }</p>
													) }
												</div>
												{ id === primary && (
													<Badge intent="informational">
														{ __( 'Primary' ) }
													</Badge>
												) }
											</div>
											{ renderPart( `site-${ id }` ) }
											<div className="admin-app__site-links">
												{ links
													? links.map(
															( {
																label,
																url,
															} ) => (
																<WCButton
																	key={ url }
																	variant="secondary"
																	size="compact"
																	href={ url }
																	aria-label={ sprintf(
																		/* translators: 1: What a link opens, such as "Dashboard". 2: The name of a site. */
																		__(
																			'%1$s: %2$s'
																		),
																		label,
																		name
																	) }
																>
																	{ label }
																</WCButton>
															)
														)
													: renderPart(
															`links-${ id }`
														) }
												{ primary !== null &&
													id !== primary && (
														<WCButton
															variant="tertiary"
															size="compact"
															disabled={
																picked !==
																undefined
															}
															accessibleWhenDisabled
															aria-label={ sprintf(
																/* translators: %s: The name of a site. */
																__(
																	'Make “%s” your primary site'
																),
																name
															) }
															onClick={ () =>
																void pick( id )
															}
														>
															{ __(
																'Make primary'
															) }
														</WCButton>
													) }
											</div>
										</li>
									)
								) }
							</ul>
						</div>
						{ canSave && (
							<div className="admin-app__form-footer">
								<SaveButton name="submit" />
							</div>
						) }
					</form>
				) }
			</div>
		</AdminScreen>
	);
}
