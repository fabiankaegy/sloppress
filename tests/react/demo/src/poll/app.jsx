import { get_post_meta, metadata_exists, update_post_meta } from 'wordpress';
import { refresh } from '@wordpress/react-server';
import { Answers } from './answers';
import './style.css';

const KEY = 'react_demo_votes';

/** A question with answers to vote on, in the content of a post. */
export default function Poll( { post, question, answers } ) {
	const votes = metadata_exists( 'post', post, KEY ) ? get_post_meta( post, KEY, true ) : {};

	async function vote( answer ) {
		'use server';
		if ( ! answers.includes( answer ) ) {
			throw new Error( 'There is no such answer.' );
		}
		const current = metadata_exists( 'post', post, KEY ) ? get_post_meta( post, KEY, true ) : {};
		update_post_meta( post, KEY, { ...current, [ answer ]: ( current[ answer ] ?? 0 ) + 1 } );
		refresh();
	}

	return (
		<section className="poll">
			<h2>{ question }</h2>
			<Answers vote={ vote } answers={ answers.map( ( answer ) => ( { answer, votes: votes[ answer ] ?? 0 } ) ) } />
		</section>
	);
}
