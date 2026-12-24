import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { Icon, Link, Repeat } from '@wordpress/block-primitives';

export default function SocialLinks( { attributes, blockProps } ) {
	const { iconBackground, iconColor, size } = attributes;
	return (
		<ul { ...blockProps } className={ clsx( 'wp-block-social-links', iconColor && 'has-icon-color', iconBackground && 'has-icon-background-color', blockProps.className ) }>
			<Repeat attribute="links" label={ __( 'Icon' ) } orientation="horizontal">
				{ ( { name } ) => (
					<li className="wp-social-link wp-block-social-link" style={ { color: iconColor, background: iconBackground } }>
						<Link attribute="link" className="wp-block-social-link-anchor" aria-label={ name }>
							<Icon attribute="icon" size={ size } />
						</Link>
					</li>
				) }
			</Repeat>
		</ul>
	);
}
