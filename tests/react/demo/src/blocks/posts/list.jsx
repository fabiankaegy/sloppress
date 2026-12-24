import { get_permalink, get_term, get_term_link, get_the_title, html_entity_decode } from 'wordpress';
import { getPosts } from '@wordpress/react-server';

const PostLink = ( { post } ) => <a href={ get_permalink( post ) }>{ html_entity_decode( get_the_title( post ) ) }</a>;

/** This component always runs in PHP, also for the editor. */
export function List( { query, page, topics = [], children } ) {
	return (
		<div className="react-demo-posts__list">
			<ul>
				{ getPosts( query ).map( ( post ) => (
					<li key={ post.ID }>
						<PostLink post={ post } />
					</li>
				) ) }
			</ul>
			{ children }
			{ page && <PostLink post={ page } /> }
			{ topics.length > 0 && (
				<ul>
					{ topics
						.map( ( id ) => get_term( id ) )
						.filter( ( term ) => term?.term_id )
						.map( ( term ) => (
							<li key={ term.term_id }>
								<a href={ get_term_link( term ) }>{ html_entity_decode( term.name ) }</a>
							</li>
						) ) }
				</ul>
			) }
		</div>
	);
}
