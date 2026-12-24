import clsx from 'clsx';
import { Query as Posts } from '@wordpress/block-primitives';
import './style.css';

export default function Query( { attributes, blockProps } ) {
	return (
		<ul { ...blockProps } className={ clsx( 'wp-block-post-template', blockProps.className ) } style={ { ...blockProps.style, '--columns': attributes.columns } }>
			<Posts attribute="query">{ ( post, children ) => <li className="wp-block-post">{ children }</li> }</Posts>
		</ul>
	);
}
