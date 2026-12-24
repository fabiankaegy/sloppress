import { BlockEditorProvider, LinkControl } from '@wordpress/block-editor';
import { Button as WCButton, Dropdown } from '@wordpress/components';
import { __experimentalFetchLinkSuggestions as fetchLinkSuggestions } from '@wordpress/core-data';
import { __ } from '@wordpress/i18n';
import { closeSmall, link as linkIcon } from '@wordpress/icons';
import { Field } from '@wordpress/ui';
import { filterURLForDisplay } from '@wordpress/url';
import type { ConfigOf, Control } from './types';
import { Validated } from './validated';
import styles from './style.module.css';

type Link = { url?: string; title?: string; opensInNewTab?: boolean };

const EDITOR_SETTINGS = {
	__experimentalFetchLinkSuggestions: fetchLinkSuggestions,
};
const POPOVER_PROPS = { placement: 'bottom-start' as const };
const NO_SETTINGS: [] = [];

const toLink = ( value: string | Link | null | undefined ): Link =>
	typeof value === 'string' ? { url: value } : ( value ?? {} );

/**
 * A link to a page of the site or to any other address.
 */
export const link: Control< ConfigOf< 'link' > > = {
	Edit( {
		data,
		field,
		onChange,
		hideLabelFromVision,
		markWhenOptional,
		validity,
	} ) {
		const isUrl = field.type === 'url';
		const { url, title, opensInNewTab } = toLink(
			field.getValue( { item: data } )
		);
		const setLink = ( newLink?: Link ) =>
			onChange(
				field.setValue( {
					item: data,
					value: isUrl ? newLink?.url : newLink,
				} )
			);

		return (
			<Validated
				field={ field }
				validity={ validity }
				markWhenOptional={ markWhenOptional }
				hasValue={ !! url }
			>
				{ ( label ) => (
					<div
						role="group"
						aria-label={ label }
						className={ styles[ 'link-control' ] }
					>
						{ ! hideLabelFromVision && (
							<Field.VisualLabel>{ label }</Field.VisualLabel>
						) }
						<div className={ styles.link }>
							<Dropdown
								className={ styles[ 'link-dropdown' ] }
								popoverProps={ POPOVER_PROPS }
								renderToggle={ ( { isOpen, onToggle } ) => (
									<WCButton
										__next40pxDefaultSize
										className={ styles[ 'link-toggle' ] }
										icon={ linkIcon }
										aria-expanded={ isOpen }
										aria-haspopup="dialog"
										onClick={ onToggle }
									>
										{ url ? (
											<span
												className={
													styles[ 'link-text' ]
												}
											>
												{ title && (
													<span>{ title }</span>
												) }
												<span
													className={
														title
															? styles[
																	'link-url'
																]
															: undefined
													}
												>
													{ filterURLForDisplay(
														url
													) }
												</span>
											</span>
										) : (
											__( 'Choose a link' )
										) }
									</WCButton>
								) }
								renderContent={ ( { onClose } ) => (
									<BlockEditorProvider
										settings={ EDITOR_SETTINGS }
									>
										<div
											className={
												styles[ 'link-popover' ]
											}
										>
											<LinkControl
												value={
													url
														? {
																url,
																title,
																opensInNewTab,
															}
														: undefined
												}
												hasTextControl={ ! isUrl }
												settings={
													isUrl
														? NO_SETTINGS
														: undefined
												}
												showInitialSuggestions
												onChange={ ( newLink ) => {
													setLink( {
														url:
															newLink.url ??
															undefined,
														title: newLink.title,
														opensInNewTab:
															!! newLink.opensInNewTab,
													} );
													if ( newLink.url !== url ) {
														onClose();
													}
												} }
											/>
										</div>
									</BlockEditorProvider>
								) }
							/>
							{ url && (
								<WCButton
									icon={ closeSmall }
									size="small"
									label={ __( 'Remove link' ) }
									onClick={ () => setLink() }
								/>
							) }
						</div>
						{ field.description && (
							<div className={ styles.description }>
								{ field.description }
							</div>
						) }
					</div>
				) }
			</Validated>
		);
	},
	render( { item, field } ) {
		const { url, title } = toLink( field.getValue( { item } ) );
		return title || filterURLForDisplay( url ?? '' );
	},
};
