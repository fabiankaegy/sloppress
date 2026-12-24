import { __, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { CheckboxControl, Text } from '@wordpress/ui';
import type { ReactNode } from 'react';
import { getStyleName } from './styles';
import type { Font, FontStyle } from './types';

/**
 * A text in a font. Fonts of a collection are not on the site yet, so they have a picture of it.
 *
 * @param props
 * @param props.font    The font.
 * @param props.face    The style. Without one, it is the regular one.
 * @param props.preview The URL of a picture of the text.
 * @param props.text    The text.
 */
function Sample( {
	font,
	face,
	preview,
	text,
}: {
	font: Font;
	face?: FontStyle;
	preview?: string;
	text: string;
} ) {
	if ( preview ) {
		return (
			<img
				className="admin-app__font-image"
				src={ preview }
				alt={ text }
				loading="lazy"
			/>
		);
	}
	return (
		<span
			className="admin-app__font-sample"
			style={ {
				fontFamily: font.fontFamily,
				fontStyle: face?.style,
				// One that is variable has a range, which only works in `@font-face`.
				fontWeight: face?.weight.includes( ' ' )
					? undefined
					: face?.weight,
			} }
		>
			{ text }
		</span>
	);
}

/** The name of a font, for a list. */
export const NameCell = ( { item }: { item: Font } ) => (
	<Sample font={ item } preview={ item.preview } text={ item.name } />
);

/**
 * The styles of a font, to pick some.
 *
 * @param props
 * @param props.font     The font.
 * @param props.hint     What picking them does.
 * @param props.sample   The text to show each style with, for fonts that are on the page. Without it, they have pictures.
 * @param props.selected The keys of the ones that are picked.
 * @param props.fixed    The keys of those that nobody can change.
 * @param props.onChange Called with other keys.
 * @param props.footer   The footer of the panel.
 * @param props.isOpen   Whether to show it when there is no room for two panels.
 * @param props.onClose  Goes back to the list then.
 */
export function StylesPanel( {
	font,
	hint,
	sample,
	selected,
	fixed = [],
	onChange,
	footer,
	isOpen,
	onClose,
}: {
	font: Font;
	hint: string;
	sample?: string;
	selected: string[];
	fixed?: string[];
	onChange: ( keys: string[] ) => void;
	footer: ReactNode;
	isOpen: boolean;
	onClose: () => void;
} ) {
	const free = font.faces.filter( ( { key } ) => ! fixed.includes( key ) );
	const isAll = free.every( ( { key } ) => selected.includes( key ) );
	return (
		<AdminPanel
			title={ font.name }
			hasPadding
			isOpen={ isOpen }
			onClose={ onClose }
			footer={ footer }
		>
			<Text className="admin-app__font-hint" render={ <p /> }>
				{ hint }
			</Text>
			<fieldset className="admin-app__font-styles">
				<legend className="screen-reader-text">
					{
						/* translators: %s: Name of a font. */
						sprintf( __( 'Styles of %s' ), font.name )
					}
				</legend>
				{ font.faces.length > 1 && (
					<div className="admin-app__font-style is-all">
						<CheckboxControl
							label={ __( 'All styles' ) }
							checked={ isAll }
							indeterminate={
								! isAll &&
								font.faces.some(
									( { key } ) =>
										selected.includes( key ) ||
										fixed.includes( key )
								)
							}
							disabled={ ! free.length }
							onCheckedChange={ ( isChecked ) =>
								onChange(
									isChecked
										? free.map( ( { key } ) => key )
										: []
								)
							}
						/>
					</div>
				) }
				{ font.faces.map( ( face ) => {
					const name = getStyleName( face );
					const isFixed = fixed.includes( face.key );
					return (
						<div key={ face.key } className="admin-app__font-style">
							<CheckboxControl
								label={ name }
								description={
									isFixed ? __( 'Installed' ) : undefined
								}
								checked={
									isFixed || selected.includes( face.key )
								}
								disabled={ isFixed }
								onCheckedChange={ ( isChecked ) =>
									onChange(
										isChecked
											? [ ...selected, face.key ]
											: selected.filter(
													( key ) => key !== face.key
												)
									)
								}
							/>
							<div aria-hidden="true">
								<Sample
									font={ font }
									face={ face }
									preview={
										sample ? undefined : face.preview
									}
									text={ sample ?? font.name }
								/>
							</div>
						</div>
					);
				} ) }
			</fieldset>
		</AdminPanel>
	);
}
