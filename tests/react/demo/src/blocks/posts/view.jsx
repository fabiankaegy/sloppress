import { __ } from '@wordpress/i18n';
import { RichText } from '@wordpress/block-primitives';
import { List } from './list';

/** People edit the texts in place, although PHP renders the list around one of them. */
export default function Posts( { attributes, blockProps } ) {
	return (
		<section { ...blockProps }>
			<RichText attribute="title" tagName="h3" placeholder={ __( 'Title' ) } />
			<List query={ attributes.query } page={ attributes.page } topics={ attributes.topics }>
				<RichText attribute="note" tagName="p" placeholder={ __( 'Add a note…' ) } />
			</List>
		</section>
	);
}
