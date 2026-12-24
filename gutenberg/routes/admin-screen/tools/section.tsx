import type { ReactNode } from 'react';
import { ServerHtml } from '../server-html';
import type { Screen } from '../types';
import type { PluginSection } from './types';

/**
 * A part of a screen: what it is about, and next to it what to do.
 *
 * @param props
 * @param props.title       The title.
 * @param props.description What it is about.
 * @param props.children    The content.
 */
export function Section( {
	title,
	description,
	children,
}: {
	title: ReactNode;
	description?: ReactNode;
	children: ReactNode;
} ) {
	return (
		<section className="admin-app__section">
			<div className="admin-app__section-about">
				<h2>{ title }</h2>
				{ description && <p>{ description }</p> }
			</div>
			<div className="admin-app__section-fields">{ children }</div>
		</section>
	);
}

/**
 * What plugins print, in sections.
 *
 * @param props
 * @param props.screen   The data of the screen.
 * @param props.sections The sections.
 */
export function PluginSections( {
	screen,
	sections,
}: {
	screen: Screen;
	sections: PluginSection[];
} ) {
	return sections.map( ( { id, title } ) => {
		const content = (
			<ServerHtml name={ id } html={ screen.parts?.[ id ] ?? '' } />
		);
		return title ? (
			<Section key={ id } title={ title }>
				{ content }
			</Section>
		) : (
			<div key={ id } className="admin-app__tool-hidden">
				{ content }
			</div>
		);
	} );
}
