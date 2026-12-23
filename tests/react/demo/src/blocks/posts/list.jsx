import { get_permalink, get_posts, get_the_title, html_entity_decode } from 'wordpress';

/** This component always runs in PHP, also for the editor. */
export function List( { count, children } ) {
	return (
		<div className="react-demo-posts__list">
			<ul>
				{ get_posts( { numberposts: count } ).map( ( post ) => (
					<li key={ post.ID }>
						<a href={ get_permalink( post ) }>{ html_entity_decode( get_the_title( post ) ) }</a>
					</li>
				) ) }
			</ul>
			{ children }
		</div>
	);
}
