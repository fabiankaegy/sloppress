'use client';

import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { close, Icon, menu } from '@wordpress/icons';

/** Only this part of the block needs JavaScript on the site. */
export function Overlay( { children } ) {
	const [ isOpen, setIsOpen ] = useState( false );
	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions
		<div className={ `react-core-navigation__overlay${ isOpen ? ' is-open' : '' }` } onKeyDown={ ( event ) => event.key === 'Escape' && setIsOpen( false ) }>
			<button type="button" aria-expanded={ isOpen } aria-label={ isOpen ? __( 'Close menu' ) : __( 'Open menu' ) } onClick={ () => setIsOpen( ! isOpen ) }>
				<Icon icon={ isOpen ? close : menu } />
			</button>
			<div className="react-core-navigation__content">{ children }</div>
		</div>
	);
}
