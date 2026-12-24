import { Page } from '@wordpress/admin-ui';
import { useRun } from './actions';
import { DomContent, takeChildren } from './dom';
import { getRequest } from './form';
import {
	AdminNotices,
	getTitle,
	getTitleActions,
	HeaderActions,
	type TitleAction,
} from './header';
import styles from './style.module.css';
import type { AdminScreen } from './types';

interface Content {
	title: string;
	element: HTMLElement;
	titleActions: TitleAction[];
}

const contents = new WeakMap< AdminScreen, Content >();

function getContent( screen: AdminScreen ): Content {
	let content = contents.get( screen );
	if ( ! content ) {
		content = {
			// The heading is in what moves.
			title: getTitle( screen ),
			titleActions: getTitleActions( screen.content ),
			element: takeChildren( screen.content ),
		};
		contents.set( screen, content );
	}
	return content;
}

/**
 * Shows a screen as the server rendered it, with the styles of the app.
 *
 * @param props
 * @param props.screen The screen.
 */
export function ContentScreen( { screen }: { screen: AdminScreen } ) {
	const { run } = useRun();
	const { title, element, titleActions } = getContent( screen );

	return (
		<Page
			title={ title }
			actions={
				<HeaderActions screen={ screen } actions={ titleActions } />
			}
		>
			<AdminNotices notices={ screen.notices } />
			{ /* The forms are in the markup, so their events come from there. */ }
			<div
				className={ `admin-screen-content ${ styles.content }` }
				onSubmit={ ( event ) => {
					const { submitter } = event.nativeEvent as SubmitEvent;
					if ( ! event.defaultPrevented ) {
						event.preventDefault();
						void run( () =>
							screen.submit(
								...getRequest(
									event.target as HTMLFormElement,
									submitter ?? undefined
								)
							)
						);
					}
				} }
			>
				<DomContent element={ element } className={ styles.markup } />
			</div>
		</Page>
	);
}
