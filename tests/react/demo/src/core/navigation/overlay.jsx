'use client';

import { useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { close, Icon, menu } from '@wordpress/icons';

/** Only this part of the block needs JavaScript on the site. */
export function Overlay( { children } ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const button = useRef( null );
	const toggle = ( value ) => {
		setIsOpen( value );
		// Safari does not focus a button that someone clicks, so it would not get the Escape key.
		button.current.focus();
	};
	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions
		<div className={ `react-core-navigation__overlay${ isOpen ? ' is-open' : '' }` } onKeyDown={ ( event ) => event.key === 'Escape' && isOpen && toggle( false ) }>
			<button ref={ button } type="button" aria-expanded={ isOpen } aria-label={ isOpen ? __( 'Close menu' ) : __( 'Open menu' ) } onClick={ () => toggle( ! isOpen ) }>
				<Icon icon={ isOpen ? close : menu } />
			</button>
			<div className="react-core-navigation__content">{ children }</div>
		</div>
	);
}
