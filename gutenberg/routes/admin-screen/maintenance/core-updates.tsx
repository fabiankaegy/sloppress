import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { AdminScreenState } from '@wordpress/routes-admin-app';
import { Badge, Notice } from '@wordpress/ui';
import type { MouseEvent, SubmitEvent } from 'react';
import { ServerHtml } from '../server-html';
import { Section } from '../tools/section';
import type { Screen } from '../types';
import { HtmlText } from './html';
import { SectionTitle } from './section-title';
import type { CoreUpdate, CoreUpdates } from './types';

/**
 * A version of WordPress. Its form loads the page, because the update replaces the files of
 * the app.
 *
 * @param props
 * @param props.update     The version.
 * @param props.isDisabled Whether other updates run.
 * @param props.onToggle   Hides the version, or brings it back.
 */
function CoreUpdateForm( {
	update: { texts, url, fields, submit, isMain, toggle, hint },
	isDisabled,
	onToggle,
}: {
	update: CoreUpdate;
	isDisabled: boolean;
	onToggle: ( form: HTMLFormElement, button: HTMLElement ) => void;
} ) {
	const onSubmit = ( event: SubmitEvent< HTMLFormElement > ) => {
		const { submitter } = event.nativeEvent as globalThis.SubmitEvent;
		if ( submitter?.getAttribute( 'name' ) !== 'upgrade' ) {
			event.preventDefault();
			onToggle( event.currentTarget, submitter! );
		}
	};
	return (
		<li>
			{ texts.map( ( text ) => (
				<HtmlText key={ text } html={ text } />
			) ) }
			<form method="post" action={ url } onSubmit={ onSubmit }>
				{ fields.map( ( [ name, value ] ) => (
					<input
						key={ name }
						type="hidden"
						name={ name }
						value={ value }
					/>
				) ) }
				<div className="admin-app__core-buttons">
					{ submit && (
						<WCButton
							__next40pxDefaultSize
							variant={ isMain ? 'primary' : 'secondary' }
							type="submit"
							name="upgrade"
							value={ submit }
							disabled={ isDisabled }
							accessibleWhenDisabled
						>
							{ submit }
						</WCButton>
					) }
					{ toggle && (
						<WCButton
							__next40pxDefaultSize
							variant="tertiary"
							type="submit"
							name={ toggle.name }
							value={ toggle.label }
						>
							{ toggle.label }
						</WCButton>
					) }
				</div>
			</form>
			{ hint && (
				<HtmlText className="admin-app__update-note" html={ hint } />
			) }
		</li>
	);
}

/**
 * WordPress itself: whether there is a new version, and whether it updates itself.
 *
 * @param props
 * @param props.admin      What `useAdminScreen()` returned.
 * @param props.screen     The data of the screen.
 * @param props.version    The current version, as a sentence.
 * @param props.core       The updates.
 * @param props.isDisabled Whether other updates run.
 */
export function CoreUpdatesSection( {
	admin: { submit },
	screen,
	version,
	core,
	isDisabled,
}: {
	admin: AdminScreenState;
	screen: Screen;
	version: string;
	core: CoreUpdates;
	isDisabled: boolean;
} ) {
	const { status, title, warning, offers, note, hidden, autoUpdates } = core;
	const { next, change, isMore } = autoUpdates;
	const [ isHiddenOpen, setIsHiddenOpen ] = useState( false );
	const [ isChanging, setIsChanging ] = useState( false );

	const renderUpdate = ( update: CoreUpdate ) => (
		<CoreUpdateForm
			key={ update.id }
			update={ update }
			isDisabled={ isDisabled }
			onToggle={ ( form, button ) =>
				void submit( ( send ) =>
					send( update.url, {
						method: 'POST',
						body: new FormData( form, button ),
					} )
				)
			}
		/>
	);

	return (
		<Section
			title={
				<SectionTitle count={ status === 'available' ? 1 : 0 }>
					{ __( 'WordPress' ) }
				</SectionTitle>
			}
			description={ version }
		>
			<div className="admin-app__core">
				<div className="admin-app__core-status">
					{ status !== 'development' && (
						<Badge
							intent={ status === 'latest' ? 'stable' : 'medium' }
						>
							{ status === 'latest'
								? __( 'Up to date' )
								: __( 'Update available' ) }
						</Badge>
					) }
					<h3>{ title }</h3>
				</div>
				{ warning && (
					<Notice.Root intent="warning">
						<Notice.Description
							dangerouslySetInnerHTML={ { __html: warning } }
						/>
					</Notice.Root>
				) }
				{ offers.length > 0 && <ul>{ offers.map( renderUpdate ) }</ul> }
				{ note && (
					<HtmlText
						className="admin-app__update-note"
						html={ note }
					/>
				) }
				{ hidden.length > 0 && (
					<>
						<WCButton
							variant="link"
							aria-expanded={ isHiddenOpen }
							onClick={ () => setIsHiddenOpen( ! isHiddenOpen ) }
						>
							{ isHiddenOpen
								? __( 'Hide hidden updates' )
								: __( 'Show hidden updates' ) }
						</WCButton>
						{ isHiddenOpen && (
							<ul>{ hidden.map( renderUpdate ) }</ul>
						) }
					</>
				) }
			</div>
			<div className="admin-app__core">
				<h3>{ __( 'Automatic updates' ) }</h3>
				{ next && <p className="admin-app__update-note">{ next }</p> }
				<p>{ autoUpdates.status }</p>
				{ change && (
					<WCButton
						__next40pxDefaultSize
						variant="secondary"
						href={ change.url }
						isBusy={ isChanging }
						onClick={ async ( event: MouseEvent ) => {
							event.preventDefault();
							if ( isChanging ) {
								return;
							}
							setIsChanging( true );
							await submit( ( send ) => send( change.url ) );
							setIsChanging( false );
						} }
					>
						{ change.label.replace( /[.。]$/, '' ) }
					</WCButton>
				) }
				{ isMore && (
					<ServerHtml
						name="auto-updates"
						html={ screen.parts?.[ 'auto-updates' ] ?? '' }
					/>
				) }
			</div>
		</Section>
	);
}
