import { useArgs } from 'storybook/preview-api';
import { within } from 'storybook/test';
import catalog from 'virtual:wordpress-catalog';
import { Story } from '../preview/frames';
import { toBlocks } from '../preview/reference.mjs';
import '../preview/style.css';

import.meta.hot?.on( 'wordpress:change', ( detail ) => window.dispatchEvent( new CustomEvent( 'wordpress:change', { detail } ) ) );

/** WordPress renders what the story returns. */
function withWordPress( _, context ) {
	const { args, component, globals, id, originalStoryFn, parameters, playFunction, viewMode } = context;
	const [ , updateArgs ] = useArgs();
	const blocks = toBlocks( originalStoryFn( args, context ) );
	const { block } = parameters.wordpress ?? component?.meta?.parameters.wordpress ?? {};
	/** What people change in the editor is in the controls, and on the site. */
	const onEdit = ( [ edited ] ) => {
		if ( ! block || edited?.name !== block || blocks.length !== 1 ) {
			return;
		}
		const toBlock = ( { name, attributes, innerBlocks } ) => ( { name, attributes, innerBlocks: innerBlocks.map( toBlock ) } );
		const next = { ...edited.attributes, ...( 'children' in args && { children: edited.innerBlocks.map( toBlock ) } ) };
		const changed = Object.fromEntries( Object.entries( next ).filter( ( [ name, value ] ) => JSON.stringify( value ) !== JSON.stringify( args[ name ] ) ) );
		if ( Object.keys( changed ).length ) {
			updateArgs( changed );
		}
	};
	return <Story key={ id } storyId={ id } blocks={ blocks } globals={ globals } viewMode={ viewMode } intended={ playFunction ? 'The test of this story changes the site.' : parameters.siteAndEditor?.intended } onEdit={ onEdit } />;
}

/** Waits until the story is on the site. Tests look for elements there, and not in the preview around it. */
const mount = ( context ) => async () => {
	const ready = new Promise( ( resolve ) => {
		const listener = ( { detail } ) => {
			if ( detail.storyId === context.id ) {
				window.removeEventListener( 'wordpress:ready', listener );
				resolve( detail.frame );
			}
		};
		window.addEventListener( 'wordpress:ready', listener );
	} );
	await context.renderToCanvas();
	const { body } = ( await ready ).contentDocument;
	context.canvasElement = body;
	context.canvas = within( body );
	return context.canvas;
};

const toItems = ( items ) => Object.entries( items ).map( ( [ value, title ] ) => ( { value, title } ) );

export default {
	mount,
	decorators: [ withWordPress ],
	argsEnhancers: [ ( { component, initialArgs } ) => ( { ...component?.meta?.args, ...initialArgs } ) ],
	argTypesEnhancers: [ ( { argTypes, component } ) => ( { ...component?.meta?.argTypes, ...argTypes } ) ],
	parameters: {
		layout: 'fullscreen',
		// These are about whole pages.
		a11y: { test: 'error', options: { rules: Object.fromEntries( [ 'landmark-one-main', 'page-has-heading-one', 'region' ].map( ( id ) => [ id, { enabled: false } ] ) ) } },
		controls: { sort: 'none', expanded: true },
		options: { storySort: { method: 'alphabetical', includeNames: false } },
	},
	initialGlobals: { view: 'site', variation: '', direction: '' },
	globalTypes: {
		view: { description: 'Where to show the component', toolbar: { icon: 'browser', dynamicTitle: true, items: toItems( { site: 'Site', editor: 'Editor', both: 'Site and editor' } ) } },
		variation: { description: 'Styles of the theme', toolbar: { icon: 'paintbrush', dynamicTitle: true, items: [ { value: '', title: catalog.theme }, ...toItems( catalog.variations ) ] } },
		direction: { description: 'Direction of the text', toolbar: { icon: 'transfer', dynamicTitle: true, items: [ { value: '', title: 'Left to right' }, { value: 'rtl', title: 'Right to left' } ] } },
	},
};
