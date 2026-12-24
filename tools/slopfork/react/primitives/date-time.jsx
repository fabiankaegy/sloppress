/** `DateTime` in the editor, with the date picker of WordPress in the toolbar. */

import { Dropdown, ToolbarButton } from '@wordpress/components';
import { __experimentalPublishDateTimePicker as DateTimePicker } from '@wordpress/block-editor';
import { dateI18n, getDate, getSettings } from '@wordpress/date';
import { __, _x } from '@wordpress/i18n';
import { calendar } from '@wordpress/icons';
import { useValue } from './block';
import { ItemControls, useItem } from './item';

export function DateTime( { attribute, value, onChange, label, placeholder, format, ...props } ) {
	const [ date, setDate ] = useValue( { attribute, value, onChange } );
	const item = useItem();
	const { formats } = getSettings();
	return (
		<>
			<ItemControls group="block">
				<Dropdown
					popoverProps={ { placement: 'bottom-start' } }
					renderToggle={ ( { isOpen, onToggle } ) => <ToolbarButton icon={ calendar } label={ label ?? __( 'Change date' ) } aria-expanded={ isOpen } onClick={ onToggle } /> }
					renderContent={ ( { onClose } ) => (
						<DateTimePicker
							title={ label ?? __( 'Date' ) }
							currentDate={ date }
							onChange={ ( next ) => setDate( next ?? undefined ) }
							is12Hour={ /(?:^|[^\\])[aAgh]/.test( formats.time ) }
							dateOrder={ /* translators: Order of day, month, and year. Available formats are 'dmy', 'mdy', and 'ymd'. */ _x( 'dmy', 'date order' ) }
							onClose={ onClose }
						/>
					) }
				/>
			</ItemControls>
			{ /* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-noninteractive-element-interactions */ }
			<time { ...props } data-editor-hint={ date ? undefined : '' } dateTime={ date && dateI18n( 'c', getDate( date ) ) } onClick={ item?.select } style={ date ? props.style : { ...props.style, opacity: 0.6 } }>
				{ date ? dateI18n( format ?? formats.date, getDate( date ) ) : ( placeholder ?? __( 'Choose a date' ) ) }
			</time>
		</>
	);
}
