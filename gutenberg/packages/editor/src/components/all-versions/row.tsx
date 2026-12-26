import { Button as WCButton } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { caution } from '@wordpress/icons';
import { Stack, Text } from '@wordpress/ui';
import type { ReactNode } from 'react';
import type { Version, VersionGroup } from './get-versions';

/**
 * A row of versions with its name. It also names what looks like the default, because that is
 * often a mistake.
 *
 * @param props
 * @param props.group    The row.
 * @param props.hidden   The versions that do not show, because they look like another one.
 * @param props.onShow   Called with one of these to show it.
 * @param props.children The versions.
 */
export default function Row( {
	group: { name, label, versions },
	hidden,
	onShow,
	children,
}: {
	group: VersionGroup;
	hidden: Version[];
	onShow: ( version: Version ) => void;
	children: ReactNode;
} ) {
	const defaultChoice = name.startsWith( 'option ' )
		? versions.find( ( { choices } ) => choices?.[ 0 ].isDefault )
		: undefined;
	// The size that shows says it for the others.
	const same =
		name === 'sizes'
			? []
			: hidden.filter( ( version ) => version !== defaultChoice );
	return (
		<section className="editor-all-versions__group">
			<Stack align="center" gap="sm" wrap="wrap">
				<Text variant="heading-md" render={ <h2 /> }>
					{ label }
				</Text>
				{ defaultChoice && hidden.includes( defaultChoice ) && (
					<Text className="editor-all-versions__detail">
						{ sprintf(
							/* translators: %s: Name of a choice, such as "Left". */
							__( '“%s” is the default' ),
							defaultChoice.label
						) }
					</Text>
				) }
				{ same.map( ( version ) => (
					<WCButton
						key={ version.key }
						className="editor-all-versions__same"
						size="small"
						variant="tertiary"
						// Most states have no look of their own, and that is fine.
						icon={
							version.isDesigned === false ? undefined : caution
						}
						title={ version.label }
						onClick={ () => onShow( version ) }
					>
						<span>
							{ sprintf(
								/* translators: %s: Name of a version of a component, such as "Open". */
								__( '“%s” looks like the default' ),
								version.label
							) }
						</span>
					</WCButton>
				) ) }
			</Stack>
			<ul className="editor-all-versions__versions">{ children }</ul>
		</section>
	);
}
