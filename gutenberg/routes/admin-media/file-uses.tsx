import { UsesOfItems, useUsesOfItems } from '@wordpress/admin-ui';

/**
 * Where a file is used, in its details.
 *
 * @param props
 * @param props.id    The ID of the file. Use it as the `key` too.
 * @param props.title The title of the file.
 */
export function FileUses( { id, title }: { id: string; title: string } ) {
	const items = [ { type: 'attachment', id, title } ];
	return (
		<div className="admin-app__file-uses">
			<UsesOfItems items={ items } uses={ useUsesOfItems( items ) } />
		</div>
	);
}
