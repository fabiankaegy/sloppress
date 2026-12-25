import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { link as linkIcon } from '@wordpress/icons';
import { filterURLForDisplay } from '@wordpress/url';
import styles from './style.module.css';

export type Link = { url?: string; title?: string; opensInNewTab?: boolean };

export const toLink = ( value: string | Link | null | undefined ): Link =>
	typeof value === 'string' ? { url: value } : ( value ?? {} );

/**
 * The button that shows a link and opens the popover to change it.
 *
 * @param props         The props of the button.
 * @param props.link    The link.
 * @param props.onClick Called when someone clicks the button.
 */
export function LinkButton( {
	link,
	...props
}: {
	link: Link;
	onClick?: () => void;
	'aria-expanded'?: boolean;
} ) {
	const { url, title } = link;
	return (
		<WCButton
			{ ...props }
			__next40pxDefaultSize
			className={ styles[ 'link-toggle' ] }
			icon={ linkIcon }
			aria-haspopup="dialog"
		>
			{ url ? (
				<span className={ styles[ 'link-text' ] }>
					{ title && <span>{ title }</span> }
					<span
						className={ title ? styles[ 'link-url' ] : undefined }
					>
						{ filterURLForDisplay( url ) }
					</span>
				</span>
			) : (
				__( 'Choose a link' )
			) }
		</WCButton>
	);
}
