import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { Link, Repeat, RichText } from '@wordpress/block-primitives';
import { Overlay } from './overlay';
import './style.css';

const Item = ( props ) => (
	<Link attribute="link" className="wp-block-navigation-item__content">
		<RichText attribute="text" tagName="span" className="wp-block-navigation-item__label" placeholder={ __( 'Add link…' ) } disableLineBreaks { ...props } />
	</Link>
);

export default function Navigation( { attributes, blockProps } ) {
	const menu = (
		<Repeat attribute="items" label={ __( 'Link' ) } orientation="horizontal" tagName="ul" className="react-core-navigation__list">
			{ () => (
				<li>
					<Item />
					<Repeat attribute="items" label={ __( 'Submenu link' ) } optional tagName="ul" className="react-core-navigation__submenu">
						{ () => (
							<li>
								<Item />
							</li>
						) }
					</Repeat>
				</li>
			) }
		</Repeat>
	);
	return (
		<nav { ...blockProps } aria-label={ attributes.label } className={ clsx( 'wp-block-navigation', blockProps.className ) }>
			{ attributes.overlay ? <Overlay>{ menu }</Overlay> : menu }
		</nav>
	);
}
