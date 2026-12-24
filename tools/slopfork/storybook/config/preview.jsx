import { useArgs } from 'storybook/preview-api';
import { within } from 'storybook/test';
import catalog from 'virtual:wordpress-catalog';
import { loadThemeStyles, Story } from '../preview/frames';
import { isForWordPress, toBlocks } from '../preview/reference.mjs';
import '../preview/style.css';

import.meta.hot?.on( 'wordpress:change', ( detail ) => {
	// The browser keeps modules, so it only gets other stories when it loads the page again.
	if ( detail.isDefinition ) {
		window.location.reload();
		return;
	}
	// A story that opens later needs it, too.
	window.wordpressChange = detail;
	window.dispatchEvent( new CustomEvent( 'wordpress:change', { detail } ) );
} );

/** WordPress renders what the story returns, unless it is a normal component. */
function withWordPress( Original, context ) {
	const { args, component, globals, id, originalStoryFn, parameters, playFunction, viewMode } = context;
	const [ , updateArgs ] = useArgs();
	const node = originalStoryFn( args, context );
	const { block, error, inside = [], pattern, template } = parameters.wordpress ?? component?.meta?.parameters.wordpress ?? {};
	if ( ! error && ! parameters.wordpress && ! isForWordPress( node ) ) {
		return (
			<div dir={ globals.direction || undefined } style={ { padding: 32 } }>
				<Original />
			</div>
		);
	}
	const blocks = toBlocks( node );
	/** What people change in the editor is in the controls, and on the site. */
	const onEdit = ( [ outer ] ) => {
		const edited = inside.reduce( ( current ) => current?.innerBlocks[ 0 ], outer );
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
	return <Story key={ id } storyId={ id } canSave={ ! error && Boolean( block || pattern ) } blocks={ blocks } globals={ globals } viewMode={ viewMode } template={ template } error={ error } intended={ playFunction ? 'The test of this story changes the site.' : parameters.siteAndEditor?.intended } onEdit={ onEdit } />;
}

/** Waits until the story is on the site. Tests look for elements there, and not in the preview around it. */
const mount = ( context ) => async ( ui ) => {
	if ( ! context.parameters.wordpress && ! isForWordPress( ui ?? context.originalStoryFn( context.args, context ) ) ) {
		context.originalStoryFn = ui ? () => ui : context.originalStoryFn;
		await loadThemeStyles( context.globals );
		await context.renderToCanvas();
		return context.canvas;
	}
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
	const body = ( await ready )?.contentDocument.body ?? context.canvasElement;
	context.canvasElement = body;
	context.canvas = within( body );
	return context.canvas;
};

const toItems = ( items ) => Object.entries( items ).map( ( [ value, title ] ) => ( { value, title } ) );

export default {
	mount,
	decorators: [ withWordPress ],
	argsEnhancers: [ ( { component, initialArgs } ) => ( { ...component?.meta?.args, ...initialArgs } ) ],
	// Storybook guesses some from the arguments, and knows less about them.
	argTypesEnhancers: [ ( { argTypes, component } ) => Object.fromEntries( [ ...new Set( [ ...Object.keys( component?.meta?.argTypes ?? {} ), ...Object.keys( argTypes ) ] ) ].map( ( name ) => [ name, { ...component?.meta?.argTypes[ name ], ...argTypes[ name ], ...( component?.meta?.argTypes[ name ]?.control && ! argTypes[ name ]?.control && { control: component.meta.argTypes[ name ].control } ) } ] ) ) ],
	parameters: {
		layout: 'fullscreen',
		// These are about whole pages.
		a11y: { test: 'error', options: { rules: Object.fromEntries( [ 'landmark-one-main', 'page-has-heading-one', 'region' ].map( ( id ) => [ id, { enabled: false } ] ) ) } },
		controls: { sort: 'none', expanded: true, disable: catalog.isStatic },
		options: { storySort: { method: 'alphabetical', includeNames: false } },
	},
	initialGlobals: { view: 'site', variation: '', direction: '', scheme: '', locale: '' },
	// Only the first two show their choice, because the toolbar has little space.
	globalTypes: {
		// Only a Storybook with PHP has the editor.
		...( ! catalog.isStatic && { view: { description: 'Where to show the component', toolbar: { icon: 'browser', dynamicTitle: true, items: toItems( { site: 'Site', editor: 'Editor', both: 'Site and editor' } ) } } } ),
		...( ( ! catalog.isStatic || catalog.hasVariations ) && { variation: { description: 'Styles of the theme', toolbar: { icon: 'paintbrush', dynamicTitle: true, items: [ { value: '', title: catalog.themeTitle ?? 'Theme' }, ...toItems( catalog.variations ) ] } } } ),
		...( ! catalog.isStatic && { direction: { description: 'Direction of the text', toolbar: { icon: 'transfer', dynamicTitle: false, items: [ { value: '', title: 'Left to right' }, { value: 'rtl', title: 'Right to left' } ] } } } ),
		...( ! catalog.isStatic && { scheme: { description: 'Light or dark mode of the system', toolbar: { icon: 'mirror', dynamicTitle: false, items: [ { value: '', title: 'Your system' }, { value: 'light', title: 'Light mode' }, { value: 'dark', title: 'Dark mode' } ] } } } ),
		...( ! catalog.isStatic && Object.keys( catalog.languages ).length && { locale: { description: 'Language of the site', toolbar: { icon: 'globe', dynamicTitle: false, items: [ { value: '', title: 'English' }, ...toItems( catalog.languages ) ] } } } ),
	},
};
