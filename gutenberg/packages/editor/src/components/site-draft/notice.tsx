import { __, sprintf } from '@wordpress/i18n';
import { Link, Notice } from '@wordpress/ui';

/**
 * Says above the content that the editor works with a site draft.
 */
export function SiteDraftNotice() {
	const { open, title, url } = window._wpSiteDraft ?? {};
	if ( ! open || ! title ) {
		return null;
	}
	const message = sprintf(
		/* translators: %s: Name of a site draft. */
		__(
			'You are editing the site draft “%s”. Nothing is live until it is published.'
		),
		title
	);
	return (
		<Notice.Root intent="info" spokenMessage={ message }>
			<Notice.Description className="editor-site-draft__notice">
				<span>{ message }</span>
				<Link href={ url }>{ __( 'Review' ) }</Link>
			</Notice.Description>
		</Notice.Root>
	);
}
