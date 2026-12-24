import { Page } from '@wordpress/admin-ui';
import { useRun } from './actions';
import { DomContent, getText, takeChildren } from './dom';
import { getRequest } from './form';
import {
	AdminNotices,
	getNavigation,
	getTitle,
	getTitleActions,
	HeaderActions,
	type TitleAction,
} from './header';
import styles from './style.module.css';
import type { AdminScreen } from './types';

interface Content {
	title: string;
	subTitle?: string;
	element: HTMLElement;
	titleActions: TitleAction[];
	navigation: ReturnType< typeof getNavigation >;
}

const contents = new WeakMap< AdminScreen, Content >();

function getContent( screen: AdminScreen ): Content {
	let content = contents.get( screen );
	if ( ! content ) {
		content = {
			// The heading is in what moves.
			title: getTitle( screen ),
			subTitle:
				getText(
					screen.content.querySelector( '.about__header-text' )
				) || undefined,
			titleActions: getTitleActions( screen.content ),
			navigation: getNavigation( screen ),
			element: takeChildren( screen.content ),
		};
		contents.set( screen, content );
	}
	return content;
}

/**
 * Checks whether the browser has to send a form, because of a file, or because the
 * answer is a download, or a page that shows the progress of an update.
 *
 * @param form The form.
 */
function needsPageLoad( form: HTMLFormElement ): boolean {
	const { searchParams } = new URL(
		form.getAttribute( 'action' ) || window.location.href,
		window.location.href
	);
	const current = new URLSearchParams( window.location.search );
	return (
		form.querySelector( 'input[type="file"]' ) !== null ||
		searchParams.get( 'action' ) !== current.get( 'action' ) ||
		new FormData( form ).has( 'download' )
	);
}

/**
 * Shows a screen as the server rendered it, with the styles of the app.
 *
 * @param props
 * @param props.screen   The screen.
 * @param props.children What the app adds before the markup.
 */
export function ContentScreen( {
	screen,
	children,
}: {
	screen: AdminScreen;
	children?: React.ReactNode;
} ) {
	const { run } = useRun();
	const { title, subTitle, element, titleActions, navigation } =
		getContent( screen );

	return (
		<Page
			className={ styles[ 'long-page' ] }
			title={ title }
			subTitle={ subTitle }
			navigation={ navigation }
			actions={
				<HeaderActions screen={ screen } actions={ titleActions } />
			}
		>
			<AdminNotices notices={ screen.notices } />
			{ children }
			{ /* The forms are in the markup, so their events come from there. */ }
			<div
				className={ `admin-screen-content ${ styles.content }` }
				onSubmit={ ( event ) => {
					const { submitter } = event.nativeEvent as SubmitEvent;
					const form = event.target as HTMLFormElement;
					if ( ! event.defaultPrevented && ! needsPageLoad( form ) ) {
						event.preventDefault();
						void run( () =>
							screen.submit(
								...getRequest( form, submitter ?? undefined )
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
