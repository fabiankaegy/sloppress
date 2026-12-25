import { speak } from '@wordpress/a11y';
import { Button as WCButton } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { check, copy } from '@wordpress/icons';
import { showMessage } from '@wordpress/routes-admin-app';
import type { ComponentProps } from 'react';

/**
 * A button that copies something, and says so itself.
 *
 * @param props
 * @param props.label   What it copies, such as "Copy URL".
 * @param props.hasText Whether the label shows. Otherwise, it is a tooltip.
 * @param props.onCopy  Copies it. Fails when the browser does not.
 * @param props.size    The size.
 */
export function CopyButton( {
	label,
	hasText,
	onCopy,
	size = 'compact',
	...props
}: {
	label: string;
	hasText?: boolean;
	onCopy: () => Promise< void >;
} & Pick< ComponentProps< typeof WCButton >, 'className' | 'size' > ) {
	const [ isCopied, setIsCopied ] = useState( false );
	useEffect( () => {
		if ( isCopied ) {
			const timeout = setTimeout( () => setIsCopied( false ), 2000 );
			return () => clearTimeout( timeout );
		}
		return undefined;
	}, [ isCopied ] );

	const text = isCopied ? __( 'Copied' ) : label;
	return (
		<WCButton
			{ ...props }
			size={ size }
			variant={ hasText ? 'tertiary' : undefined }
			icon={ isCopied ? check : copy }
			label={ text }
			showTooltip={ ! hasText }
			onClick={ async () => {
				try {
					await onCopy();
					setIsCopied( true );
					speak( __( 'Copied.' ) );
				} catch {
					showMessage(
						__(
							'The browser did not copy it. Select the text and copy it.'
						)
					);
				}
			} }
		>
			{ hasText && text }
		</WCButton>
	);
}
