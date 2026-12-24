import { Button as WCButton, Dropdown } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { funnel } from '@wordpress/icons';
import { CheckboxControl, Stack } from '@wordpress/ui';
import type { ThemeDirectory } from './types';

/**
 * Filters themes by what they say about themselves: the subject, the features and the layout.
 *
 * @param props
 * @param props.groups   The features.
 * @param props.value    The ones that the user has picked.
 * @param props.onChange Picks others.
 */
export function FeatureFilter( {
	groups,
	value,
	onChange,
}: {
	groups: ThemeDirectory[ 'groups' ];
	value: string[];
	onChange: ( value: string[] ) => void;
} ) {
	return (
		<Dropdown
			popoverProps={ { placement: 'bottom-start' } }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<WCButton
					size="compact"
					variant="tertiary"
					icon={ funnel }
					isPressed={ value.length > 0 }
					aria-expanded={ isOpen }
					onClick={ onToggle }
				>
					{ value.length
						? sprintf(
								/* translators: %d: Number of features. */
								_n( '%d feature', '%d features', value.length ),
								value.length
							)
						: __( 'Features' ) }
				</WCButton>
			) }
			renderContent={ () => (
				<div className="admin-app__theme-features">
					<div className="admin-app__theme-feature-groups">
						{ groups.map( ( { label, features } ) => (
							<fieldset key={ label }>
								<legend>{ label }</legend>
								{ features.map( ( feature ) => (
									<CheckboxControl
										key={ feature.id }
										label={ feature.label }
										checked={ value.includes( feature.id ) }
										onCheckedChange={ ( isChecked ) =>
											onChange(
												isChecked
													? [ ...value, feature.id ]
													: value.filter(
															( id ) =>
																id !==
																feature.id
														)
											)
										}
									/>
								) ) }
							</fieldset>
						) ) }
					</div>
					<Stack
						direction="row"
						justify="flex-end"
						className="admin-app__theme-features-footer"
					>
						<WCButton
							variant="tertiary"
							size="compact"
							disabled={ ! value.length }
							accessibleWhenDisabled
							onClick={ () => onChange( [] ) }
						>
							{ __( 'Reset' ) }
						</WCButton>
					</Stack>
				</div>
			) }
		/>
	);
}
