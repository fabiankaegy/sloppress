import { Page } from '@wordpress/admin-ui';
import { PostLockedModal } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import {
	// `Breadcrumbs` from `@wordpress/admin-ui` only links to routes of this page.
	// eslint-disable-next-line @wordpress/use-recommended-components
	Breadcrumb,
	Text,
} from '@wordpress/ui';
import { getScreenData } from './screen-data';
import { useEditedPost, usePostForm } from './use-post-form';
import styles from './style.module.scss';

function PostForm() {
	const screen = getScreenData();
	const { editUrl, listUrl } = screen;
	const { type, heading, badge, actions, form } = usePostForm( screen, {
		onSave( isFirstSave ) {
			if ( isFirstSave ) {
				// A reload would create another post.
				window.history.replaceState(
					window.history.state,
					'',
					editUrl
				);
			}
		},
		onTrash() {
			window.location.href = listUrl;
		},
	} );

	return (
		<Page
			ariaLabel={ type?.labels?.edit_item }
			breadcrumbs={
				<Breadcrumb.Root aria-label={ __( 'Breadcrumbs' ) }>
					<Breadcrumb.LinkItem href={ listUrl }>
						{ type?.labels?.name ?? '' }
					</Breadcrumb.LinkItem>
					<Breadcrumb.CurrentItem
						render={
							<Text variant="heading-lg" render={ <h1 /> } />
						}
					>
						{ heading ?? '' }
					</Breadcrumb.CurrentItem>
				</Breadcrumb.Root>
			}
			badges={ badge }
			actions={ actions }
		>
			<div className={ styles.scroller }>{ form }</div>
		</Page>
	);
}

function Stage() {
	const isReady = useEditedPost( getScreenData() );

	return (
		isReady && (
			<>
				<PostForm />
				<PostLockedModal />
			</>
		)
	);
}

export const stage = Stage;
