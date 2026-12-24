import { NextPage, PageNumbers, Pagination, PreviousPage, Query as Posts } from '@wordpress/block-primitives';
import './style.css';

export default function Query( { attributes, blockProps } ) {
	return (
		<div { ...blockProps }>
			<ul className="wp-block-post-template" style={ { '--columns': attributes.columns } }>
				<Posts attribute="query">{ ( post, children ) => <li className="wp-block-post">{ children }</li> }</Posts>
			</ul>
			{ attributes.hasPagination && (
				<Pagination attribute="query" clientNavigation={ attributes.clientNavigation } className="wp-block-query-pagination">
					<PreviousPage attribute="previous" className="wp-block-query-pagination-previous" />
					<PageNumbers midSize={ attributes.midSize } className="wp-block-query-pagination-numbers" />
					<NextPage attribute="next" className="wp-block-query-pagination-next" />
				</Pagination>
			) }
		</div>
	);
}
