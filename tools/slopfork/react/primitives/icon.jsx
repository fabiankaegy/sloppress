/** `Icon` in the editor: the icon library of WordPress opens from the toolbar, or with a click on the placeholder. */

import { useState } from 'react';
import { ToolbarButton } from '@wordpress/components';
import { __experimentalIconLibrary as IconLibrary } from '@wordpress/block-library';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { useValue } from './block';
import { ItemControls, useItem } from './item';
import { iconProps } from './icon-props';

export function Icon( { attribute, value, onChange, label, size = 24, ...props } ) {
	const [ name, setName ] = useValue( { attribute, value, onChange } );
	const [ isOpen, setIsOpen ] = useState( false );
	const item = useItem();
	const svg = useSelect( ( select ) => ( name ? select( coreStore ).getEntityRecord( 'root', 'icon', name )?.content : undefined ), [ name ] );
	const text = label ?? ( name ? __( 'Replace icon' ) : __( 'Choose icon' ) );
	return (
		<>
			<ItemControls group="other">
				<ToolbarButton onClick={ () => setIsOpen( true ) }>{ text }</ToolbarButton>
				{ name && <ToolbarButton onClick={ () => setName( undefined ) }>{ __( 'Remove icon' ) }</ToolbarButton> }
			</ItemControls>
			{ svg ? (
				// eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
				<span { ...iconProps( svg, size, props ) } onClick={ item?.select } />
			) : (
				<button
					type="button"
					data-editor-hint=""
					className={ props.className }
					aria-label={ text }
					onClick={ () => {
						item?.select();
						setIsOpen( true );
					} }
					style={ { ...props.style, display: 'inline-block', width: size, height: size, padding: 0, border: '1px dashed currentColor', background: 'none', color: 'inherit', opacity: 0.5, cursor: 'pointer' } }
				/>
			) }
			{ isOpen && (
				<IconLibrary
					value={ name }
					onClose={ () => setIsOpen( false ) }
					onChange={ ( next ) => {
						setName( next );
						setIsOpen( false );
					} }
				/>
			) }
		</>
	);
}
