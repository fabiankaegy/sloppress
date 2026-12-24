'use client';

import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	canShowAgain,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { RadioGroupControl, SelectControl } from '@wordpress/ui';
import { PluginSections, Section } from '../tools/section';
import type { ToolProps } from '../tools/types';
import type { UserContent, UserDeletion } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import '../tools/style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/** What happens to the content of a user on a site. */
interface Choice {
	action: string;
	/** Who takes over. */
	user: string;
}

const isComplete = ( choice?: Choice ) =>
	choice?.action === 'delete' ||
	( choice?.action === 'reassign' && choice.user !== '' );

/**
 * What happens to the content that a user has on a site.
 *
 * @param props
 * @param props.content  The content.
 * @param props.choice   What the user has chosen.
 * @param props.onChange Gets a new choice.
 */
function ContentChoice( {
	content: { site, name, userName, users },
	choice = { action: '', user: '' },
	onChange,
}: {
	content: UserContent;
	choice?: Choice;
	onChange: ( choice: Choice ) => void;
} ) {
	const items = [
		{ value: 'delete', label: __( 'Delete it' ) },
		{ value: 'reassign', label: __( 'Give it to someone else' ) },
	];
	return (
		<div className="admin-app__content-choice">
			<RadioGroupControl
				label={
					site
						? sprintf(
								/* translators: %s: The name of a site. */
								__( 'Their content on %s' ),
								site
							)
						: __( 'Their content' )
				}
				value={ choice.action }
				items={ users.length ? items : items.slice( 0, 1 ) }
				onValueChange={ ( action ) =>
					onChange( { ...choice, action } )
				}
			/>
			{ choice.action === 'reassign' && (
				<SelectControl
					label={ __( 'New author' ) }
					placeholder={ __( 'Select a user' ) }
					items={ users }
					value={ users.find(
						( { value } ) => value === choice.user
					) }
					onValueChange={ ( item ) =>
						onChange( { ...choice, user: item?.value ?? '' } )
					}
				/>
			) }
			<input type="hidden" name={ name } value={ choice.action } />
			{ choice.action === 'reassign' && (
				<input type="hidden" name={ userName } value={ choice.user } />
			) }
		</div>
	);
}

/**
 * Asks what happens to the content of users before they are deleted, or whether to remove
 * them from a site.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The users.
 */
export function UserDeletionScreen( {
	screen,
	tool,
}: ToolProps< UserDeletion > ) {
	const { url, label, fields, users, sections } = tool;
	const admin = useAdminScreen( screen );
	const [ choices, setChoices ] = useState< Record< string, Choice > >( {} );
	const [ isSending, setIsSending ] = useState( false );
	const canSend = users.every( ( { contents } ) =>
		contents.every( ( { name } ) => isComplete( choices[ name ] ) )
	);
	return (
		<AdminScreen admin={ admin }>
			<form
				method="post"
				action={ url }
				className="admin-app__form admin-app__tool"
				onSubmit={ async ( event ) => {
					if ( ! canSend || isSending ) {
						event.preventDefault();
					} else if ( canShowAgain() ) {
						event.preventDefault();
						const body = new FormData( event.currentTarget );
						setIsSending( true );
						await admin.submit( ( send ) =>
							send( url, { method: 'POST', body } )
						);
						setIsSending( false );
					}
				} }
			>
				{ fields.map( ( [ name, value ], index ) => (
					// Several users have the same name.
					<input
						key={ index }
						type="hidden"
						name={ name }
						value={ value }
					/>
				) ) }
				<div className="admin-app__sections">
					{ users.map(
						( { name, detail, image, note, contents }, index ) => (
							<Section
								key={ index }
								title={
									<span className="admin-app__leaving-user">
										{ image && (
											<img src={ image } alt="" />
										) }
										<span>
											{ name }
											{ detail && (
												<span className="admin-app__title-detail">
													{ detail }
												</span>
											) }
										</span>
									</span>
								}
							>
								{ note && <p>{ note }</p> }
								{ contents.map( ( content ) => (
									<ContentChoice
										key={ content.name }
										content={ content }
										choice={ choices[ content.name ] }
										onChange={ ( choice ) =>
											setChoices( ( all ) => ( {
												...all,
												[ content.name ]: choice,
											} ) )
										}
									/>
								) ) }
							</Section>
						)
					) }
					<PluginSections screen={ screen } sections={ sections } />
				</div>
				<div className="admin-app__form-footer">
					<WCButton
						variant="secondary"
						className="admin-app__cancel"
						size="compact"
						href="users.php"
					>
						{ __( 'Cancel' ) }
					</WCButton>
					{ label && (
						<WCButton
							variant="primary"
							size="compact"
							type="submit"
							isDestructive
							isBusy={ isSending }
							disabled={ ! canSend || isSending }
							accessibleWhenDisabled
						>
							{ label }
						</WCButton>
					) }
				</div>
			</form>
		</AdminScreen>
	);
}
