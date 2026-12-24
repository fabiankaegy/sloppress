'use client';

import { useState, useTransition } from 'react';

export function Answers( { answers, vote } ) {
	const [ chosen, setChosen ] = useState( null );
	const [ isPending, startTransition ] = useTransition();
	const total = answers.reduce( ( sum, { votes } ) => sum + votes, 0 );
	return (
		<ul aria-busy={ isPending }>
			{ answers.map( ( { answer, votes } ) => {
				const share = total ? Math.round( ( votes / total ) * 100 ) : 0;
				return (
					<li key={ answer } style={ { '--share': `${ share }%` } }>
						<button
							type="button"
							aria-pressed={ chosen === answer }
							disabled={ chosen !== null }
							onClick={ () => {
								setChosen( answer );
								startTransition( () => vote( answer ) );
							} }
						>
							{ answer }
						</button>
						<span>{ `${ share }% (${ votes })` }</span>
					</li>
				);
			} ) }
		</ul>
	);
}
