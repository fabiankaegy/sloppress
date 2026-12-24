import { Button as WCButton } from '@wordpress/components';
import { RawHTML } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Stack } from '@wordpress/ui';
import type { WidgetProps } from '../types';

/**
 * A warning about an old version of PHP or of the browser.
 *
 * @param props
 * @param props.data The texts, and what to do.
 */
export function Nag( {
	data,
}: WidgetProps< {
	texts: string[];
	links: { label: string; url: string }[];
} > ) {
	const { texts, links } = data;
	return (
		<Stack direction="column" gap="md">
			{ texts.map( ( text ) => (
				<RawHTML key={ text }>{ `<p>${ text }</p>` }</RawHTML>
			) ) }
			{ links.map( ( { label, url } ) => (
				<div key={ url }>
					<WCButton
						__next40pxDefaultSize
						variant="secondary"
						href={ url }
						target="_blank"
						rel="noreferrer"
					>
						{ label }{ ' ' }
						<span className="screen-reader-text">
							{ __( '(opens in a new tab)' ) }
						</span>
					</WCButton>
				</div>
			) ) }
		</Stack>
	);
}
