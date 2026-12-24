import { add_query_arg, esc_url_raw, get_permalink, get_posts, get_query_var, get_the_date, get_the_excerpt, get_the_title, html_entity_decode, remove_query_arg } from 'wordpress';
import { Browser } from './browser';
import { Summary } from './summary';
import './style.css';

/** Posts with a search and pages. It only runs in PHP, also when the browser goes to another page. */
export default function Posts( { attributes: { perPage }, blockProps } ) {
	const search = String( get_query_var( 'posts-search', '' ) );
	const page = Math.max( 1, Number( get_query_var( 'posts-page', 1 ) ) );
	// One more tells whether there is another page.
	const posts = get_posts( { s: search, numberposts: perPage + 1, offset: ( page - 1 ) * perPage } );
	const link = ( number ) => esc_url_raw( number > 1 ? add_query_arg( 'posts-page', number ) : remove_query_arg( 'posts-page' ) );
	return (
		<Browser { ...blockProps } search={ search } previous={ page > 1 ? link( page - 1 ) : null } next={ posts.length > perPage ? link( page + 1 ) : null }>
			{ posts.slice( 0, perPage ).map( ( post ) => (
				<li key={ post.ID }>
					<time dateTime={ post.post_date_gmt }>{ get_the_date( '', post ) }</time>
					<a href={ get_permalink( post ) }>{ html_entity_decode( get_the_title( post ) ) }</a>
					<Summary>{ html_entity_decode( get_the_excerpt( post ) ) }</Summary>
				</li>
			) ) }
		</Browser>
	);
}
