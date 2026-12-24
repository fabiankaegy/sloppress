import { __ } from '@wordpress/i18n';
import { CheckboxControl, InputControl, Link } from '@wordpress/ui';
import { changeRel, getGroups, getWords, ME } from './xfn';

/**
 * How the author of the site knows the person that a link is to.
 *
 * @param props
 * @param props.rel      The words for it.
 * @param props.saved    The ones that the server has.
 * @param props.onChange Changes them.
 */
export function LinkRelationship( {
	rel,
	saved,
	onChange,
}: {
	rel: string;
	saved: string;
	onChange: ( rel: string ) => void;
} ) {
	const words = getWords( rel );
	const isMe = words.includes( ME );
	const renderChoice = (
		{ word, label }: { word: string; label: string },
		isDisabled = false
	) => (
		<CheckboxControl
			key={ word }
			label={ label }
			checked={ words.includes( word ) }
			disabled={ isDisabled }
			onCheckedChange={ ( isOn ) =>
				onChange( changeRel( rel, word, isOn ) )
			}
		/>
	);
	return (
		<>
			<p className="admin-app__meta-box-about">
				{ __(
					'If the link is to a person, you can say how you know them.'
				) }{ ' ' }
				<Link href="https://gmpg.org/xfn/" openInNewTab>
					{ __( 'Learn more about XFN' ) }
				</Link>
			</p>
			{ renderChoice( {
				word: ME,
				label: __( 'It is another web address of mine' ),
			} ) }
			<div className="admin-app__xfn">
				{ getGroups().map( ( { id, label, choices } ) => (
					<fieldset key={ id }>
						<legend>{ label }</legend>
						{ choices.map( ( choice ) =>
							renderChoice( choice, isMe )
						) }
					</fieldset>
				) ) }
			</div>
			<InputControl
				// eslint-disable-next-line no-restricted-syntax -- Scripts of plugins look for it.
				id="link_rel"
				name="link_rel"
				label={ __( 'Value of the rel attribute' ) }
				value={ rel }
				data-admin-app-value={ saved }
				onChange={ ( { target } ) => onChange( target.value ) }
			/>
		</>
	);
}
