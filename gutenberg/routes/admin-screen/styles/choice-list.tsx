import { __ } from '@wordpress/i18n';
import type { ChoiceKind, ShownChoice } from './types';

export interface ChoicesList {
	/** The index of the choice that the site has, or -1 for something else. */
	current: number;
	choices: ShownChoice[];
}

/**
 * The colors or the fonts that the theme offers. The current one is marked.
 *
 * @param props
 * @param props.kind     What the list is for.
 * @param props.label    The name of the list.
 * @param props.choices  The choices.
 * @param props.current  The index of the current one, or -1.
 * @param props.onChoose Called with the index of another one.
 */
export function ChoiceList( {
	kind,
	label,
	choices,
	current,
	onChoose,
}: ChoicesList & {
	kind: ChoiceKind;
	label: string;
	onChoose: ( index: number ) => void;
} ) {
	if ( ! choices.length ) {
		return null;
	}
	const getName = ( index: number ) =>
		choices[ index ]
			? ( choices[ index ].title ?? __( 'Default' ) )
			: __( 'Custom' );
	return (
		<fieldset className="admin-app__choices">
			<legend>
				{ label } <span aria-hidden="true">{ getName( current ) }</span>
			</legend>
			<div>
				{ choices.map( ( { swatches, fonts }, index ) => (
					<label
						key={ index }
						title={ getName( index ) }
						htmlFor={ `admin-app-${ kind }-${ index }` }
					>
						<input
							id={ `admin-app-${ kind }-${ index }` }
							type="radio"
							name={ `admin-app-${ kind }` }
							checked={ index === current }
							onChange={ () => onChoose( index ) }
						/>
						<span
							className={ `admin-app__choice is-${ kind }` }
							aria-hidden="true"
						>
							{ kind === 'colors' ? (
								swatches.map( ( color ) => (
									<span
										key={ color }
										style={ { background: color } }
									/>
								) )
							) : (
								<>
									<span style={ { fontFamily: fonts[ 0 ] } }>
										A
									</span>
									<span
										style={ {
											fontFamily:
												fonts[ 1 ] ?? fonts[ 0 ],
										} }
									>
										a
									</span>
								</>
							) }
						</span>
						<span className="admin-app__choice-name">
							{ getName( index ) }
						</span>
					</label>
				) ) }
			</div>
		</fieldset>
	);
}
