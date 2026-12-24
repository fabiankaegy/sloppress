import type { ReactNode } from 'react';
import { getTitleStates, Status, Title } from './post-cells';
import type { Post, Screen, View } from './types';

function Author( { name, avatar }: { name: string; avatar: string | null } ) {
	return (
		<span className="admin-post-list__icon-cell">
			{ avatar && (
				<img
					className="admin-post-list__avatar"
					src={ avatar }
					alt=""
					width={ 16 }
					height={ 16 }
					loading="lazy"
				/>
			) }
			<span className="admin-post-list__author">{ name }</span>
		</span>
	);
}

/**
 * The date of a post. What happened then is in the tooltip, because the column with
 * the status next to it already says that.
 *
 * @param props
 * @param props.time The date.
 * @param props.text What happened, with `%s` for the date.
 */
function PostDate( { time, text }: { time: string; text: string } ) {
	return <time title={ text.replace( '%s', time ) }>{ time }</time>;
}

/**
 * Returns the name of the status when it belongs behind the title, because the list next to a
 * form has no column for it.
 *
 * @param post   The post.
 * @param view   The view.
 * @param screen The data of the screen.
 */
export const getTitleStatus = ( post: Post, view: View, screen: Screen ) =>
	view.type === 'list' && screen.hasForm ? post.statusLabel : undefined;

/**
 * Returns the cells of a post that the view shows.
 *
 * @param post   The post.
 * @param view   The view.
 * @param screen The data of the screen.
 * @return The cells, by the ID of their field.
 */
export function getCells(
	post: Post,
	view: View,
	screen: Screen
): Record< string, ReactNode > {
	const cells: Record< string, ReactNode > = {
		title: (
			<Title
				title={ post.title }
				states={ getTitleStates( {
					...post,
					statusLabel: getTitleStatus( post, view, screen ),
				} ) }
			/>
		),
	};
	if ( post.image ) {
		cells.featured_media = (
			<img
				className="admin-post-list__image"
				src={ post.image }
				alt=""
				loading="lazy"
			/>
		);
	} else if ( post.hasImage ) {
		cells.featured_media = <span className="admin-post-list__image" />;
	}

	for ( const field of view.fields ?? [] ) {
		const value = post.values?.[ field ];
		if ( screen.pluginColumns.includes( field ) ) {
			// The markup that the classic list prints in the same cell.
			cells[ field ] = (
				<div
					className={ `admin-app__plugin-html column-${ field }` }
					// A script can change it before React starts.
					suppressHydrationWarning
					dangerouslySetInnerHTML={ {
						__html: post.cells[ field ] ?? '',
					} }
				/>
			);
		} else if ( field === 'status' ) {
			cells.status = <Status { ...post } />;
		} else if ( field === 'author' ) {
			cells.author = !! value && (
				<Author { ...( value as Parameters< typeof Author >[ 0 ] ) } />
			);
		} else if ( field === 'date' ) {
			cells.date = !! value && (
				<PostDate
					{ ...( value as Parameters< typeof PostDate >[ 0 ] ) }
				/>
			);
		} else if ( typeof value === 'string' ) {
			cells[ field ] = value;
		}
	}
	return cells;
}
