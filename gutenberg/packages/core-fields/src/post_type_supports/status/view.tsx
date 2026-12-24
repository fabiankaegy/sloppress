import type { Option } from '@wordpress/dataviews';
import { __, sprintf } from '@wordpress/i18n';
import {
	trash,
	drafts,
	published,
	scheduled,
	pending,
	notAllowed,
} from '@wordpress/icons';
import { Icon, Stack } from '@wordpress/ui';
import type { PostWithStatus } from './types';
import useStatusElements from './use-status-elements';
import styles from './style.module.css';

const ICONS: Record< string, typeof drafts > = {
	draft: drafts,
	future: scheduled,
	pending,
	private: notAllowed,
	publish: published,
	trash,
};

/*
 * The status of a post, laid out with `Stack` and `Icon` from `@wordpress/ui`. The labels come from the elements of the
 * field, declared on the server; the icons, which cannot be serialized, from
 * this module.
 */
export default function StatusView( {
	item,
	field,
}: {
	item: PostWithStatus;
	field: {
		getValue: ( args: { item: PostWithStatus } ) => string;
		elements?: Option[];
	};
} ) {
	const currentStatus = field.getValue( { item } );
	const status = useStatusElements( field.elements, currentStatus ).find(
		( { value } ) => value === currentStatus
	);
	// The editor puts this there. Everyone else sees the live version.
	const { _wpSiteDraft: siteDraft } = window as unknown as {
		_wpSiteDraft?: { open: string; posts: number[] };
	};
	const isInSiteDraft =
		!! status &&
		!! siteDraft?.open &&
		siteDraft.posts.includes( Number( ( item as { id?: number } ).id ) );
	// A registered status is a step before publishing, like a pending review.
	const icon = ICONS[ currentStatus ] ?? ( status && pending );
	return (
		<Stack direction="row" gap="xs" align="flex-start" justify="flex-start">
			{ icon && (
				<div className={ styles.icon }>
					<Icon icon={ icon } />
				</div>
			) }
			<span>
				{ isInSiteDraft
					? sprintf(
							/* translators: %s: Status, such as "Published". */
							__( '%s, changed in this site draft' ),
							status?.label
						)
					: status?.label }
			</span>
		</Stack>
	);
}
