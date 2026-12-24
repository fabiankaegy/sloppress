import { Suspense } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { get_bloginfo, get_comments, get_permalink, get_post, get_post_meta, get_posts, get_the_date, get_the_title, home_url, html_entity_decode, wp_trim_words } from 'wordpress';
import { Blocks } from '@wordpress/react-server';
import { Filter } from './filter';
import { LikeButton } from './like-button';
import { ReplyForm } from './reply-form';
import { Summary } from './summary';
import { like } from './actions';
import './style.css';

const likes = ( id ) => Number( get_post_meta( id, 'react_demo_likes', true ) || 0 );
/** WordPress returns titles as HTML, but React escapes text itself. */
const title = ( post ) => html_entity_decode( get_the_title( post ) );
const link = ( id ) => home_url( id ? `/?journal=${ id }` : '/?journal' );

function EntryCard( { post } ) {
	return (
		<article className="entry">
			<time dateTime={ post.post_date_gmt }>{ get_the_date( '', post ) }</time>
			<h2>
				<a href={ link( post.ID ) }>{ title( post ) }</a>
			</h2>
			<p>{ wp_trim_words( post.post_content, 26, '…' ) }</p>
			<LikeButton count={ likes( post.ID ) } action={ like.bind( null, post.ID ) } />
		</article>
	);
}

function Entries() {
	const posts = get_posts( { numberposts: 12 } );
	return (
		<Filter titles={ posts.map( ( post ) => title( post ) ) }>
			{ posts.map( ( post ) => (
				<EntryCard key={ post.ID } post={ post } />
			) ) }
		</Filter>
	);
}

/** Stands for something slow, such as a request to another server. */
async function Replies( { post } ) {
	await new Promise( ( resolve ) => setTimeout( resolve, 600 ) );
	const comments = get_comments( { post_id: post, status: 'approve', order: 'ASC' } );
	return (
		<ol className="replies">
			{ comments.map( ( comment ) => (
				<li key={ comment.comment_ID }>
					<strong>{ comment.comment_author }</strong>
					<p>{ comment.comment_content }</p>
				</li>
			) ) }
			{ comments.length === 0 && <li>{ __( 'Nobody replied yet.' ) }</li> }
		</ol>
	);
}

function Entry( { id } ) {
	const post = get_post( id );
	if ( ! post || post.post_status !== 'publish' ) {
		return <p>{ __( 'This entry does not exist.' ) }</p>;
	}
	return (
		<article className="entry entry--full">
			<a className="back" href={ link() }>
				{ __( 'All entries' ) }
			</a>
			<time dateTime={ post.post_date_gmt }>{ get_the_date( '', post ) }</time>
			<h1>{ title( post ) }</h1>
			<Summary post={ id } />
			<div className="content">
				<Blocks post={ id } />
			</div>
			<LikeButton count={ likes( id ) } action={ like.bind( null, id ) } />
			<section>
				<h2>{ __( 'Replies' ) }</h2>
				<Suspense fallback={ <p className="loading">{ __( 'Loading replies…' ) }</p> }>
					<Replies post={ id } />
				</Suspense>
				<ReplyForm post={ id } />
			</section>
		</article>
	);
}

export default function Journal( { entry } ) {
	const name = get_bloginfo( 'name' );
	return (
		<html lang={ get_bloginfo( 'language' ) }>
			<head>
				<meta charSet="utf-8" />
				<meta name="viewport" content="width=device-width, initial-scale=1" />
			</head>
			{ /* Scripts of WordPress add classes here, such as `customize-support`. */ }
			<body className="journal" suppressHydrationWarning>
				<title>{ entry ? sprintf( __( '%1$s – %2$s' ), title( entry ), name ) : name }</title>
				<header>
					<a href={ link() }>{ name }</a>
					<span>{ get_bloginfo( 'description' ) }</span>
				</header>
				<main>{ entry ? <Entry id={ entry } /> : <Entries /> }</main>
			</body>
		</html>
	);
}
