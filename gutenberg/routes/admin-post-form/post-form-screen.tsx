import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	AdminScreen,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import {
	// `Breadcrumbs` from `@wordpress/admin-ui` only links to routes of its own page.
	// eslint-disable-next-line @wordpress/use-recommended-components
	Breadcrumb,
	Text,
} from '@wordpress/ui';
import type { PostFormScreenData } from './types';
import { usePostForm } from './use-post-form';

/**
 * The screen of `post.php` and `post-new.php` for a post without content to write.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function PostFormScreen( { screen }: { screen: PostFormScreenData } ) {
	const admin = useAdminScreen( screen );
	const { form: data, listUrl } = screen;
	// Their markup is in the page already.
	const boxes = useMemo(
		() =>
			screen.boxes && {
				hidden: '',
				top: '',
				content: '',
				main: '',
				side: '',
				...screen.parts,
				...screen.boxes,
			},
		[ screen ]
	);
	const { heading, badge, footer, form, saved, preview } = usePostForm(
		data,
		{
			...admin,
			boxes,
			onSaved( _, isFirstSave ) {
				// A reload would create another post. The script of the classic screen also changes the address of a new
				// post with each click on "Publish".
				replaceAddress( data.editUrl );
				if ( isFirstSave ) {
					// Styles of plugins hide what a new post does not have yet.
					document.body.classList.remove( 'post-new-php' );
					document.title = document.title.replace(
						data.labels.add,
						data.labels.edit
					);
				}
			},
			// WordPress opens the list, with a notice to undo it.
			onTrash: () =>
				void admin.submit( ( send ) => send( data.trashUrl ) ),
		}
	);
	const { link } = saved;

	return (
		<AdminScreen
			admin={ admin }
			header={ {
				breadcrumbs: (
					<Breadcrumb.Root
						className="admin-post-form__breadcrumbs"
						aria-label={ __( 'Breadcrumbs' ) }
					>
						<Breadcrumb.LinkItem href={ listUrl }>
							{ data.labels.name }
						</Breadcrumb.LinkItem>
						<Breadcrumb.CurrentItem
							render={
								<Text variant="heading-lg" render={ <h1 /> } />
							}
						>
							{ heading }
						</Breadcrumb.CurrentItem>
					</Breadcrumb.Root>
				),
				badges: badge,
			} }
			footer={ footer }
			actions={ [
				...( preview
					? [
							{
								id: 'preview',
								label: __( 'Preview' ),
								isInFooter: true,
								onClick: preview,
							},
						]
					: [] ),
				...( link && ! saved.isNew
					? [
							{
								id: 'view',
								label: data.labels.view,
								onClick: () =>
									void window.open( link, '_blank' ),
							},
						]
					: [] ),
			] }
		>
			<div
				className="admin-post-form__content"
				// Styles and scripts of plugins look for it.
				id={ boxes ? 'poststuff' : undefined }
			>
				{ form }
			</div>
		</AdminScreen>
	);
}
