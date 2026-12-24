/** `Link` in the editor: its content is editable, and the toolbar has the link control of WordPress. */

import { createContext, use, useMemo, useState } from 'react';
import { LinkControl } from '@wordpress/block-editor';
import { Popover, ToolbarButton } from '@wordpress/components';
import { escapeHTML } from '@wordpress/escape-html';
import { __ } from '@wordpress/i18n';
import { link as icon } from '@wordpress/icons';
import { displayShortcut, isKeyboardEvent } from '@wordpress/keycodes';
import { prependHTTPS } from '@wordpress/url';
import { Block, useValue } from './block';
import { ItemControls, useItem } from './item';

/** The texts in a link: whether each is empty, and a function to change it. They cannot have links. */
export const TextsInLink = createContext( null );

export function Link( { attribute, value, onChange, label, optional, children, ...props } ) {
	const [ link, setLink ] = useValue( { attribute, value, onChange } );
	const { isSelected } = use( Block );
	const item = useItem();
	const [ isOpen, setIsOpen ] = useState( false );
	const [ anchor, setAnchor ] = useState( null );
	const { url, opensInNewTab = false } = link ?? {};
	// The control forgets what people type when this changes.
	const current = useMemo( () => ( { url, opensInNewTab } ), [ url, opensInNewTab ] );
	if ( isOpen && ! isSelected ) {
		setIsOpen( false );
	}
	const [ texts ] = useState( () => new Set() );
	const handleChange = ( { url: next, title, opensInNewTab: isNewTab } ) => {
		setLink( { url: prependHTTPS( next ), ...( isNewTab && { opensInNewTab: true } ) } );
		// Without a text, use the title of what people choose.
		const [ text, ...others ] = texts;
		if ( title && text?.isEmpty && ! others.length ) {
			text.setText( escapeHTML( title ) );
		}
	};
	const handleKeyDown = ( event ) => {
		if ( isKeyboardEvent.primary( event, 'k' ) ) {
			event.preventDefault();
			setIsOpen( true );
		}
	};
	return (
		<>
			{ /* A link can cover a whole card, with a pseudo-element. Here, people have to reach the text and the image below it. */ }
			<style href="wp-block-primitives-link" precedence="default">
				{ '[data-wp-block-link]::before, [data-wp-block-link]::after { pointer-events: none; }' }
			</style>
			<ItemControls group="block">
				<ToolbarButton icon={ icon } label={ label ?? __( 'Link' ) } shortcut={ displayShortcut.primary( 'k' ) } isActive={ !! url } onClick={ () => setIsOpen( ! isOpen ) } />
			</ItemControls>
			{ /* The text inside gets the events of the keyboard first. */ }
			{ /* eslint-disable-next-line jsx-a11y/no-static-element-interactions, jsx-a11y/click-events-have-key-events */ }
			<a
				{ ...props }
				ref={ setAnchor }
				data-wp-block-link=""
				href={ url }
				draggable={ false }
				onClick={ ( event ) => {
					event.preventDefault();
					item?.select();
				} }
				onKeyDown={ handleKeyDown }
			>
				<TextsInLink value={ texts }>{ children }</TextsInLink>
			</a>
			{ isOpen && isSelected && (
				<Popover anchor={ anchor } placement="bottom" focusOnMount="firstElement" onClose={ () => setIsOpen( false ) } __unstableSlotName="__unstable-block-tools-after" shift>
					<LinkControl
						value={ current }
						onChange={ handleChange }
						onRemove={ () => {
							setLink( undefined );
							setIsOpen( false );
						} }
						forceIsEditingLink={ ! url }
					/>
				</Popover>
			) }
		</>
	);
}
