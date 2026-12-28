import { __ } from '@wordpress/i18n';
import { chevronRight, error as errorIcon, plus } from '@wordpress/icons';
import { Icon, Text } from '@wordpress/ui';
import type {
	ComponentProps,
	ComponentType,
	CSSProperties,
	ReactNode,
} from 'react';
import {
	AkismetLogo,
	ClaudeLogo,
	GeminiLogo,
	OpenAILogo,
} from '../../connectors-home/logos';
import { getHue, getInitials } from '../tools/tile';
import type { ConnectedBy } from './types';

/** The logos that WordPress has for its own connectors. */
const LOGOS: Record< string, ComponentType > = {
	akismet: AkismetLogo,
	anthropic: ClaudeLogo,
	google: GeminiLogo,
	openai: OpenAILogo,
};

/**
 * The logo of an app or a service, or two letters of its name.
 *
 * @param props
 * @param props.name     The name.
 * @param props.logo     One of the logos of WordPress.
 * @param props.url      The address of another one.
 * @param props.children One that a plugin draws.
 */
export function Logo( {
	name,
	logo = '',
	url,
	children,
}: {
	name: string;
	logo?: string;
	url?: string | null;
	children?: ReactNode;
} ) {
	const Known = LOGOS[ logo ];
	const image =
		children ??
		( url && <img src={ url } alt="" width={ 24 } height={ 24 } /> ) ??
		( Known && <Known /> );
	return image ? (
		<span className="admin-app__connections-logo" aria-hidden="true">
			{ image }
		</span>
	) : (
		<span
			className="admin-app__connections-logo is-initials"
			style={ { '--hue': getHue( name ) } as CSSProperties }
			aria-hidden="true"
		>
			{ getInitials( name ) }
		</span>
	);
}

/** The title of a panel, with the logo. */
export const PanelTitle = ( props: ComponentProps< typeof Logo > ) => (
	<span className="admin-app__connections-title">
		<Logo { ...props } />
		<span dir="auto">{ props.name }</span>
	</span>
);

/** An icon in place of a logo, for what is no app and no service. */
export const Plain = ( { icon }: { icon: typeof plus } ) => (
	<span className="admin-app__connections-logo is-plain" aria-hidden="true">
		<Icon icon={ icon } />
	</span>
);

export const Person = ( { person }: { person: ConnectedBy } ) => (
	<span className="admin-app__connections-person">
		{ person.avatar && (
			<img src={ person.avatar } alt="" width={ 24 } height={ 24 } />
		) }
		<span dir="auto">{ person.name }</span>
	</span>
);

export const Problem = ( { children }: { children: ReactNode } ) => (
	<span className="admin-app__connections-problem">
		<Icon icon={ errorIcon } size={ 20 } />
		{ children }
	</span>
);

export const Chevron = () => (
	<Icon className="admin-app__connections-chevron" icon={ chevronRight } />
);

/** The last row of a list, which adds something to it. */
export const AddRow = ( {
	label,
	isOpen,
	onClick,
}: {
	label: string;
	isOpen: boolean;
	onClick: () => void;
} ) => (
	<li>
		<button
			type="button"
			className={ `admin-app__connections-row is-add${
				isOpen ? ' is-current' : ''
			}` }
			aria-expanded={ isOpen }
			onClick={ onClick }
		>
			<Plain icon={ plus } />
			<span>{ label }</span>
		</button>
	</li>
);

export const Section = ( {
	title,
	children,
}: {
	title: string;
	children: ReactNode;
} ) => (
	<section className="admin-app__connections-section">
		<Text variant="heading-md" render={ <h3 /> }>
			{ title }
		</Text>
		{ children }
	</section>
);

/** What a sentence says that has no title for something. */
export const getNoTitle = () => __( '(no title)' );
