import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { heart, heartFilled } from '@wordpress/icons';
import { SelectControl } from '@wordpress/ui';
import type { Pattern, PatternOption } from './types';

/**
 * The heart that marks a pattern as a favorite.
 *
 * @param props
 * @param props.isFavorite Whether it is one.
 * @param props.onToggle   Changes that.
 */
export const FavoriteButton = ( {
	isFavorite,
	onToggle,
}: {
	isFavorite: boolean;
	onToggle: () => void;
} ) => (
	<WCButton
		className="admin-app__pattern-favorite"
		size="small"
		icon={ isFavorite ? heartFilled : heart }
		label={ __( 'Favorite' ) }
		isPressed={ isFavorite }
		onClick={ onToggle }
	/>
);

const hasColors = ( { choices }: PatternOption ) =>
	choices.every( ( { color } ) => color );

/**
 * The options of a component. They only change its preview.
 *
 * @param props
 * @param props.pattern   The pattern.
 * @param props.values    The choices, by the name of the option.
 * @param props.onChange  Called with all choices.
 * @param props.isCompact Whether to show only colors, for a card.
 */
export function PatternOptions( {
	pattern: { id, options },
	values = {},
	onChange,
	isCompact = false,
}: {
	pattern: Pattern;
	values?: Record< string, string >;
	onChange: ( values: Record< string, string > ) => void;
	isCompact?: boolean;
} ) {
	return options
		.filter( ( option ) => ! isCompact || hasColors( option ) )
		.map( ( option ) => {
			const value = values[ option.name ] ?? option.default;
			const choose = ( next: string ) =>
				onChange( { ...values, [ option.name ]: next } );
			if ( ! hasColors( option ) ) {
				return (
					<SelectControl
						key={ option.name }
						label={ option.label }
						value={ option.choices.find(
							( choice ) => choice.value === value
						) }
						items={ option.choices }
						onValueChange={ ( item ) =>
							item?.value && choose( item.value )
						}
					/>
				);
			}
			return (
				<fieldset
					key={ option.name }
					className="admin-app__pattern-colors"
				>
					<legend
						className={
							isCompact ? 'screen-reader-text' : undefined
						}
					>
						{ option.label }
					</legend>
					{ option.choices.map( ( choice ) => (
						<input
							key={ choice.value }
							type="radio"
							name={ `${ id }-${ option.name }${
								isCompact ? '-card' : ''
							}` }
							aria-label={ choice.label }
							title={ choice.label }
							checked={ choice.value === value }
							onChange={ () => choose( choice.value ) }
							style={ { background: choice.color! } }
						/>
					) ) }
				</fieldset>
			);
		} );
}

/**
 * Returns the URL of the preview with the chosen options.
 *
 * @param pattern The pattern.
 * @param values  The choices.
 */
export function getPreviewUrl(
	pattern: Pattern,
	values: Record< string, string > = {}
) {
	const query = new URLSearchParams();
	for ( const [ name, value ] of Object.entries( values ) ) {
		query.set( `options[${ name }]`, value );
	}
	return query.size ? `${ pattern.preview }&${ query }` : pattern.preview;
}
