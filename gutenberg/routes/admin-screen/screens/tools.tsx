import { Button as WCButton } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { Section } from '../section';
import styles from '../style.module.css';
import type { AdminScreen, ToolData } from '../types';

/**
 * Shows what each screen of the Tools menu is for.
 *
 * @param props
 * @param props.screen The screen.
 */
export function Tools( { screen }: { screen: AdminScreen } ) {
	const tools = Object.values( screen.data.items ?? {} ) as ToolData[];
	return (
		<div className={ `${ styles.sections } ${ styles.tools }` }>
			{ tools.map( ( { title, description, url } ) => (
				<Section
					key={ url }
					title={ title }
					description={ description }
				>
					<WCButton
						__next40pxDefaultSize
						variant="secondary"
						href={ url }
					>
						{ sprintf(
							/* translators: %s: The name of a tool. */
							__( 'Open %s' ),
							title
						) }
					</WCButton>
				</Section>
			) ) }
		</div>
	);
}
