import { __ } from '@wordpress/i18n';
import { DateTime, Icon, Repeat, RichText } from '@wordpress/block-primitives';
import './style.css';

/** People edit a list of items in place. In `Repeat`, primitives edit the item. */
export default function Agenda( { attributes, blockProps } ) {
	return (
		<ol { ...blockProps } style={ { ...blockProps.style, gap: attributes.gap } }>
			<Repeat attribute="items" label={ __( 'Event' ) }>
				{ ( { size = 32 } ) => (
					<li>
						<span className="react-demo-agenda__icon" style={ { color: attributes.accent } }>
							<Icon attribute="icon" size={ size } />
						</span>
						<div>
							<RichText attribute="title" tagName="strong" placeholder={ __( 'Title' ) } disableLineBreaks />
							<RichText attribute="text" tagName="p" placeholder={ __( 'What happens?' ) } />
							<DateTime attribute="date" />
						</div>
					</li>
				) }
			</Repeat>
		</ol>
	);
}
