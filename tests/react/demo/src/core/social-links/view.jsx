import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { Icon, Link, Repeat } from '@wordpress/block-primitives';

export default function SocialLinks( { attributes, blockProps } ) {
	const { iconColor, size } = attributes;
	const iconBackground = blockProps.className?.includes( 'is-style-logos-only' ) ? undefined : attributes.iconBackground;
	return (
		<ul
			{ ...blockProps }
			className={ clsx( 'wp-block-social-links', iconColor && 'has-icon-color', iconBackground && 'has-icon-background-color', blockProps.className ) }
			style={ { ...blockProps.style, fontSize: size } }
		>
			<Repeat attribute="links" label={ __( 'Icon' ) } orientation="horizontal">
				{ ( { name } ) => (
					<li className="wp-social-link wp-block-social-link" style={ { color: iconColor, background: iconBackground } }>
						{ /* Without the class of the original, because its padding in the editor is for a button. */ }
						<Link attribute="link" aria-label={ name } style={ { color: 'inherit' } }>
							{ /* WordPress has styles for each `span` here, which are for the label. */ }
							<Icon attribute="icon" size={ size } style={ { margin: 0, fontSize: 'inherit', fill: 'currentColor' } } />
						</Link>
					</li>
				) }
			</Repeat>
		</ul>
	);
}
