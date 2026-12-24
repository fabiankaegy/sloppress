import { getSettings } from '@wordpress/date';
import { createInterpolateElement, useState } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { InputControl, Link, RadioGroupControl, Stack } from '@wordpress/ui';
import { formatBitDate } from './date';

const CUSTOM = 'custom';

/**
 * Lists the ways to write a date, each with the date itself.
 *
 * @param props
 * @param props.date     The date.
 * @param props.format   The format, or nothing for the one of the site.
 * @param props.onChange Called with the new format.
 */
export function BitDateFormat( {
	date,
	format,
	onChange,
}: {
	date: string;
	format: string | null;
	onChange: ( format: string | null ) => void;
} ) {
	const siteFormat = getSettings().formats.date;
	const siteLabel = formatBitDate( date, siteFormat ) ?? '';
	const labels = [ siteLabel ];
	const items = [
		{
			value: '',
			/* translators: %s: A date in the format of the site. */
			label: __( '%s (default)' ).replace( '%s', siteLabel ),
		},
	];
	for ( const value of [
		/* translators: See https://www.php.net/manual/datetime.format.php */
		_x( 'F j, Y', 'long date format' ),
		/* translators: See https://www.php.net/manual/datetime.format.php */
		_x( 'M j, Y', 'medium date format' ),
		/* translators: See https://www.php.net/manual/datetime.format.php */
		_x( 'M j', 'short date format without the year' ),
		/* translators: See https://www.php.net/manual/datetime.format.php */
		_x( 'n/j/Y', 'short date format' ),
		'Y-m-d',
		// A date without a time has nothing to add.
		...( date.length > 10
			? [
					/* translators: See https://www.php.net/manual/datetime.format.php */
					_x( 'M j, Y g:i A', 'medium date format with time' ),
				]
			: [] ),
		'human-diff',
	] ) {
		const label = formatBitDate( date, value ) ?? value;
		// In May, a short month looks like a long one.
		if ( value === format || ! labels.includes( label ) ) {
			labels.push( label );
			items.push( { value, label } );
		}
	}
	const [ isCustom, setIsCustom ] = useState(
		() => !! format && ! items.some( ( { value } ) => value === format )
	);

	return (
		<Stack direction="column" gap="md">
			<RadioGroupControl
				label={ __( 'Date format' ) }
				hideLabelFromVision
				items={ [
					...items,
					{ value: CUSTOM, label: __( 'Custom format' ) },
				] }
				value={ isCustom ? CUSTOM : ( format ?? '' ) }
				onValueChange={ ( value ) => {
					setIsCustom( value === CUSTOM );
					onChange(
						value === CUSTOM ? format || siteFormat : value || null
					);
				} }
			/>
			{ isCustom && (
				<InputControl
					label={ __( 'Custom format' ) }
					hideLabelFromVision
					details={ createInterpolateElement(
						__(
							'Enter a date or time <Link>format string</Link>.'
						),
						{
							Link: (
								<Link
									openInNewTab
									href={ __(
										'https://wordpress.org/documentation/article/customize-date-and-time-format/'
									) }
								/>
							),
						}
					) }
					value={ format ?? '' }
					onValueChange={ onChange }
				/>
			) }
		</Stack>
	);
}
