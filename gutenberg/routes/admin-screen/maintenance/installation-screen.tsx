'use client';

import { Button as WCButton, Icon as WCIcon } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { caution, error, published } from '@wordpress/icons';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { Stack } from '@wordpress/ui';
import { ServerHtml } from '../server-html';
import { Disclosure } from '../tools/disclosure';
import type { ToolProps } from '../tools/types';
import type { Installation } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import '../tools/style.css';
import './installation.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const ICONS = { done: published, failed: error, question: caution };

/** WordPress deletes an uploaded file after two hours, which is a minute later. */
const EXPIRES_AFTER = 119 * 60 * 1000;

/**
 * Says how it went to install or update a plugin or a theme, and asks before an uploaded file
 * replaces one.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The result.
 */
export function InstallationScreen( {
	screen,
	tool,
}: ToolProps< Installation > ) {
	const { status, title, steps, actions, expired } = tool;
	const admin = useAdminScreen( screen );
	const { submit, isNavigating } = admin;
	const [ clicked, setClicked ] = useState< string >();

	const [ isExpired, setIsExpired ] = useState( false );
	useEffect( () => {
		setIsExpired( false );
		if ( ! expired ) {
			return;
		}
		const timer = setTimeout( () => setIsExpired( true ), EXPIRES_AFTER );
		return () => clearTimeout( timer );
	}, [ tool, expired ] );

	const list = (
		<ul className="admin-app__installation-steps">
			{ steps.map( ( step, index ) => (
				<li
					key={ index }
					dangerouslySetInnerHTML={ { __html: step } }
				/>
			) ) }
		</ul>
	);
	return (
		<AdminScreen admin={ admin }>
			<div className="admin-app__sections">
				<section
					className="admin-app__installation"
					data-status={ status }
				>
					<h2>
						<WCIcon icon={ ICONS[ status ] } />
						{ title }
					</h2>
					{ status === 'failed' && list }
					{ screen.parts?.content && (
						<ServerHtml
							name="content"
							html={ screen.parts.content }
						/>
					) }
					{ isExpired && <p role="alert">{ expired }</p> }
					<Stack direction="row" gap="sm" wrap="wrap">
						{ actions
							.filter(
								( { isReplacing } ) =>
									! ( isReplacing && isExpired )
							)
							.map(
								( {
									label,
									name,
									url,
									isPrimary,
									isChange,
								} ) => (
									<WCButton
										key={ url }
										__next40pxDefaultSize
										variant={
											isPrimary ? 'primary' : 'secondary'
										}
										aria-label={
											name === label ? undefined : name
										}
										href={ url }
										isBusy={
											isNavigating && clicked === url
										}
										onClick={ (
											event: React.MouseEvent
										) => {
											if ( ! isChange ) {
												return;
											}
											event.preventDefault();
											// A second click would do it twice.
											if ( ! isNavigating ) {
												setClicked( url );
												void submit( ( send ) =>
													send( url )
												);
											}
										} }
									>
										{ label }
									</WCButton>
								)
							) }
					</Stack>
					{ status !== 'failed' && steps.length > 0 && (
						<div className="admin-app__disclosures">
							<Disclosure
								title={
									<span className="admin-app__disclosure-title">
										{ __( 'What WordPress did' ) }
									</span>
								}
							>
								{ list }
							</Disclosure>
						</div>
					) }
				</section>
			</div>
			{ screen.parts?.rest && (
				<div hidden>
					<ServerHtml name="rest" html={ screen.parts.rest } />
				</div>
			) }
		</AdminScreen>
	);
}
