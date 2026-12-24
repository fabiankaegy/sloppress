import { fetchAdmin, RequestError } from '@wordpress/routes-admin-app';
import { __, _x } from '@wordpress/i18n';
import type { PluginAction } from './types';

/** What `install_plugin_information()` prints about a plugin. */
export interface PluginInformation {
	title: string;
	banner: string | null;
	/** The markup of the version, the requirements and so on. */
	facts: { label: string; html: string }[];
	/** The links to other pages about it. */
	links: string[];
	sections: { id: string; title: string; html: string }[];
	/** What to know before installing it. */
	notes: string[];
	action: PluginAction | null;
}

const INFORMATION = 'plugin-install.php?tab=plugin-information&plugin=';

/**
 * Returns the markup of an element, with links that open in a new tab, as they would leave the
 * admin otherwise.
 *
 * @param element The element.
 */
function getHtml( element: Element ) {
	for ( const link of element.querySelectorAll( 'a[href]' ) ) {
		link.setAttribute( 'target', '_blank' );
		link.setAttribute( 'rel', 'noreferrer' );
	}
	return element.innerHTML.trim();
}

/**
 * Reads the button of the page.
 *
 * @param button The button.
 */
function parseAction( button: Element | null ): PluginAction | null {
	if ( ! button ) {
		return null;
	}
	const label = button.textContent!.trim();
	return {
		type:
			( [ 'install', 'update', 'activate' ] as const ).find( ( type ) =>
				button.classList.contains( `${ type }-now` )
			) ?? null,
		label,
		name: button.getAttribute( 'aria-label' ),
		url: button.getAttribute( 'href' ),
		plugin: button.getAttribute( 'data-plugin' ),
		isActive: label === _x( 'Active', 'plugin' ),
	};
}

/**
 * Reads the page that the classic screen shows in a frame.
 *
 * Plugins that are not from WordPress.org can have one too, and WordPress has already removed the
 * markup that is not safe.
 *
 * @param source The HTML of the page.
 * @return What it says, or undefined when it is something else, such as an error.
 */
export function parsePluginInformation(
	source: string
): PluginInformation | undefined {
	const page = new DOMParser().parseFromString( source, 'text/html' );
	const content = page.querySelector( '#section-holder' );
	if ( ! content ) {
		return undefined;
	}

	const facts: PluginInformation[ 'facts' ] = [];
	const links: string[] = [];
	for ( const item of page.querySelectorAll(
		'.fyi > ul:first-child > li'
	) ) {
		const label = item.querySelector( 'strong' );
		if ( label ) {
			label.remove();
			facts.push( {
				label: label.textContent!.replace( /\s*[:：]\s*$/, '' ).trim(),
				html: getHtml( item ),
			} );
		} else {
			links.push( getHtml( item ) );
		}
	}

	// The banner is the background of the title.
	const [ , banner = null ] =
		Array.from( page.querySelectorAll( 'style' ), ( { textContent } ) =>
			textContent!.match(
				/#plugin-information-title\.with-banner\s*{\s*background-image:\s*url\(\s*["']?([^"')\s]+)/
			)
		).find( Boolean ) ?? [];

	return {
		title: page.querySelector( 'h2' )?.textContent?.trim() ?? '',
		banner,
		facts,
		links,
		sections: Array.from(
			page.querySelectorAll( '#plugin-information-tabs a[name]' ),
			( tab ) => ( {
				id: tab.getAttribute( 'name' )!,
				title: tab.textContent!.trim(),
				section: content.querySelector(
					`#section-${ CSS.escape( tab.getAttribute( 'name' )! ) }`
				),
			} )
		)
			.filter( ( { section } ) => section?.textContent?.trim() )
			.map( ( { id, title, section } ) => ( {
				id,
				title,
				html: getHtml( section! ),
			} ) ),
		notes: Array.from(
			content.querySelectorAll( ':scope > .notice' ),
			getHtml
		),
		action: parseAction(
			page.querySelector( '#plugin-information-footer .button' )
		),
	};
}

/**
 * Requests what is known about a plugin.
 *
 * @param slug The slug of the plugin.
 */
export async function fetchPluginInformation( slug: string ) {
	const response = await fetchAdmin(
		INFORMATION + encodeURIComponent( slug )
	);
	const information = parsePluginInformation( await response.text() );
	if ( ! information ) {
		throw new RequestError(
			__( 'The plugin directory could not be reached.' )
		);
	}
	return information;
}
