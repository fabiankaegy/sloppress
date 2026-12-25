import { __ } from '@wordpress/i18n';
import {
	differsOnlyInColor,
	findLayoutProblems,
	getOnlyColorMessage,
	putIntoState,
	type ProblemType,
} from './checks';

interface ComponentVersion {
	label: string;
	group: string;
	width: number;
	url: string;
	state: {
		block: string;
		index: number;
		name: string;
		selector: string;
	} | null;
}

interface VersionsProblem {
	type: ProblemType;
	message: string;
	/** Name of the block type, and the one that its author gave it. */
	block: string;
	name: string;
	versions: string[];
}

const SCREEN_HEIGHT = 900;
// Many frames at once are slower, because the server renders each of them.
const AT_ONCE = 4;

function load( { url, width }: ComponentVersion ) {
	return new Promise< HTMLIFrameElement >( ( resolve, reject ) => {
		const frame = document.createElement( 'iframe' );
		frame.width = String( width );
		frame.height = String( SCREEN_HEIGHT );
		frame.src = url;
		frame.addEventListener( 'load', () => resolve( frame ) );
		frame.addEventListener( 'error', () => reject( new Error( url ) ) );
		document.body.append( frame );
	} );
}

function getStateBlock( target: Document, state: ComponentVersion[ 'state' ] ) {
	return state
		? target.querySelectorAll( `[data-wp-block-type="${ state.block }"]` )[
				state.index
			]
		: undefined;
}

/**
 * Checks all versions of a component, for a page of the site. The result is in the page, as a list
 * for people and as JSON in `#wp-component-check-result`.
 *
 * @param data          What to check.
 * @param data.versions The versions, from `wp_get_component_versions()`.
 * @param data.maxWidth The width that the component has on a page, if it is not all of it.
 */
export async function checkVersions( {
	versions,
	maxWidth,
}: {
	versions: ComponentVersion[];
	maxWidth: number | null;
} ) {
	const found = new Map< string, VersionsProblem >();
	const add = (
		version: ComponentVersion,
		element: Element,
		type: ProblemType,
		message: string
	) => {
		const block = element.getAttribute( 'data-wp-block-type' ) ?? '';
		const name = element.getAttribute( 'data-wp-block-label' ) ?? '';
		// Among those of its type, because other blocks can be hidden in a version.
		const index = [
			...element.ownerDocument.querySelectorAll(
				`[data-wp-block-type="${ block }"]`
			),
		].indexOf( element );
		const id = `${ type } ${ block } ${ index }`;
		const known = found.get( id );
		if ( known ) {
			known.versions.push( version.label );
		} else {
			found.set( id, {
				type,
				message,
				block,
				name,
				versions: [ version.label ],
			} );
		}
	};

	const check = async ( version: ComponentVersion ) => {
		const { state } = version;
		const frame = await load( version );
		const target = frame.contentDocument!;
		if ( maxWidth ) {
			const style = target.createElement( 'style' );
			style.textContent = `.wp-site-blocks > *{max-width:${ maxWidth }px;margin-inline:auto!important}`;
			target.head.append( style );
		}
		await target.fonts.ready;
		const block = getStateBlock( target, state );
		if ( block ) {
			putIntoState( block, state!.selector );
		}
		findLayoutProblems( target.body, {
			blockSelector: '[data-wp-block-type]',
		} ).forEach( ( { block: element, type, message } ) =>
			add( version, element, type, message )
		);
		if ( block && ! state!.selector.includes( 'aria-expanded' ) ) {
			const other = await load( version );
			const before = getStateBlock( other.contentDocument!, state );
			if ( before && differsOnlyInColor( block, before ) ) {
				add(
					version,
					block,
					'only-color',
					getOnlyColorMessage( version.label )
				);
			}
			other.remove();
		}
		frame.remove();
	};

	const queue = [ ...versions ];
	const work = async () => {
		for ( let version = queue.shift(); version; version = queue.shift() ) {
			await check( version );
		}
	};
	await Promise.all( Array.from( { length: AT_ONCE }, work ) );

	const problems = [ ...found.values() ];
	const list = document.createElement( 'ul' );
	list.append(
		...problems.map( ( { message, name, block, versions: labels } ) => {
			const item = document.createElement( 'li' );
			item.textContent = `${ name || block }: ${ message } (${ labels.join( ', ' ) })`;
			return item;
		} )
	);
	document
		.getElementById( 'wp-component-check' )
		?.append( problems.length ? list : __( 'Nothing is broken.' ) );

	const result = document.createElement( 'script' );
	result.type = 'application/json';
	result.id = 'wp-component-check-result';
	result.textContent = JSON.stringify( {
		versions: versions.map( ( { label, group, width } ) => ( {
			label,
			group,
			width,
		} ) ),
		problems,
	} ).replaceAll( '<', '\\u003c' );
	document.body.append( result );
}
