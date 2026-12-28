import { ComboboxControl } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { callFunction } from '@wordpress/routes-admin-app';
import { getAnswerLabels } from './choices';
import type { Ability, Explanation, Person } from './limit-types';

/**
 * Answers why apps of somebody can or can not do something, and who decided it.
 *
 * @param props
 * @param props.person    Whose apps it is about.
 * @param props.abilities All abilities.
 */
export function Why( {
	person: { scope, id, settings },
	abilities,
}: {
	person: Person;
	abilities: Ability[];
} ) {
	const answers = getAnswerLabels();
	const options = abilities.map( ( { name, label } ) => ( {
		value: name,
		label,
	} ) );
	const [ name, setName ] = useState< string | null >( null );
	const [ explanations, setExplanations ] = useState< Explanation[] | null >(
		null
	);
	const answer = useRef< HTMLDivElement >( null );
	const [ hasFailed, setHasFailed ] = useState( false );

	// Also after saving, because the answer can be another one then. Each answer brings the data of the screen again, so the
	// settings are a new object every time, with the same choices.
	const stored = JSON.stringify( settings );
	useEffect( () => {
		if ( ! name ) {
			setExplanations( null );
			return;
		}
		let isCurrent = true;
		setHasFailed( false );
		callFunction< Explanation[] >(
			'app-permissions/explain',
			scope,
			id,
			name
		).then(
			( result ) => isCurrent && setExplanations( result ),
			() => isCurrent && setHasFailed( true )
		);
		return () => {
			isCurrent = false;
		};
	}, [ name, scope, id, stored ] );

	// It opens below the last field, where the footer would hide it.
	useEffect( () => {
		if ( explanations ) {
			answer.current?.scrollIntoView( { block: 'nearest' } );
		}
	}, [ explanations ] );

	return (
		<section className="admin-app__connections-why">
			<ComboboxControl
				label={ __( 'Why can an app do this, or not?' ) }
				placeholder={ __( 'Choose an ability' ) }
				options={ options }
				value={ name }
				onChange={ ( value ) => setName( value ?? null ) }
			/>
			<div
				ref={ answer }
				aria-live="polite"
				className="admin-app__connections-answer"
			>
				{ hasFailed && (
					<p>{ __( 'The answer did not load. Choose it again.' ) }</p>
				) }
				{ ! hasFailed && explanations && (
					<dl>
						{ explanations.map( ( { label, access, reason } ) => (
							<div key={ label }>
								{ label && <dt>{ label }</dt> }
								<dd>
									<strong>{ answers[ access ] }</strong>{ ' ' }
									{ reason ||
										( access === 'allow' &&
											__( 'No limit is in the way.' ) ) }
								</dd>
							</div>
						) ) }
					</dl>
				) }
			</div>
		</section>
	);
}
