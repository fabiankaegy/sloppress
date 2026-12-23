import { store as coreStore } from '@wordpress/core-data';
import { resolveSelect } from '@wordpress/data';
import { getScreenData } from './screen-data';

export const route = {
	title: async () => {
		const postType = await resolveSelect( coreStore ).getPostType(
			getScreenData().postType
		);
		return postType?.labels?.edit_item ?? '';
	},
	loader: async () => {
		const { postType, postId } = getScreenData();
		await Promise.all( [
			resolveSelect( coreStore ).getEntityRecord(
				'postType',
				postType,
				postId
			),
			resolveSelect( coreStore ).getViewConfig( 'postType', postType, {
				fields: 'form',
			} ),
		] );
	},
};
