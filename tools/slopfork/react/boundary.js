import { Component, createElement, Suspense } from 'react';
import { fiberOf, turnOff } from './dom';

const START = 'react-block:';

let marks;
let isComplete = false;

/** Returns the comment before a block from the server. Each one belongs to the first component that asks for it. */
function takeMark( name ) {
	if ( ! isComplete ) {
		isComplete = document.readyState !== 'loading';
		marks = new Map();
		const walker = document.createTreeWalker( document.body, NodeFilter.SHOW_COMMENT );
		while ( walker.nextNode() ) {
			const { data } = walker.currentNode;
			if ( data.startsWith( START ) ) {
				marks.set( data.slice( START.length ), walker.currentNode );
			}
		}
	}
	const mark = marks.get( name );
	marks.delete( name );
	return mark;
}

/** Notes about components that fail, for people who can edit them. PHP has the text. */
export const notes = {};

function createNote( name, error ) {
	const template = document.createElement( 'template' );
	template.innerHTML = notes[ name ] ?? '';
	const message = template.content.querySelector( 'code' );
	message?.append( `: ${ error?.message ?? error }` );
	return [ ...template.content.childNodes ];
}

/**
 * Keeps what is on the page when a component fails, or does not load. React would leave an empty place.
 *
 * Its controls are off then, until the app shows something new.
 */
export class RootBoundary extends Component {
	state = { hasFailed: false };

	static getDerivedStateFromError( error ) {
		return { hasFailed: true, error };
	}
	/** Returns the nodes on the page. */
	find() {
		return this.props.container.childNodes;
	}
	insert( node ) {
		this.props.container.appendChild( node );
	}
	content() {
		return this.props.children;
	}
	render() {
		if ( ! this.state.hasFailed ) {
			return this.content();
		}
		this.nodes ??= this.find(); // React removes them after this.
		this.failed ??= this.props.children;
		return null;
	}
	componentDidCatch() {
		if ( ! this.note ) {
			turnOff( this.nodes );
			this.note = createNote( this.props.name, this.state.error );
			this.nodes = [ ...this.nodes, ...this.note ];
		}
		this.nodes.forEach( ( node ) => this.insert( node ) );
	}
	componentDidUpdate() {
		if ( ! this.nodes ) {
			return;
		}
		if ( ! this.state.hasFailed ) {
			this.removeNodes();
			this.nodes = this.note = null;
		} else if ( this.failed !== this.props.children ) {
			this.failed = null;
			this.setState( { hasFailed: false } ); // The nodes stay until this works.
		}
	}
	componentWillUnmount() {
		this.removeNodes();
	}
	removeNodes() {
		this.nodes?.forEach( ( node ) => node.remove() );
	}
}

/**
 * Does the same for a block in the component of another one, so that the others continue.
 *
 * `<Suspense>` keeps React from starting everything again when only this block fails.
 */
export class Boundary extends RootBoundary {
	componentDidMount() {
		this.start = takeMark( this.props.name );
	}
	content() {
		return createElement( Suspense, null, this.props.children );
	}
	find() {
		if ( ! this.start?.isConnected ) {
			throw this.state.error; // The browser rendered it. The boundary around this one knows its nodes.
		}
		const nodes = [];
		let isInside = true;
		for ( let node = this.start.nextSibling; node; node = node.nextSibling ) {
			if ( node.data === `/${ this.start.data }` ) {
				this.end = node;
				isInside = false;
			} else if ( node.nodeType !== Node.COMMENT_NODE && ( isInside || this.owns( node ) ) ) {
				nodes.push( node );
			}
		}
		return nodes;
	}
	/** React adds new nodes after the comment at the end. */
	owns( node ) {
		let fiber = fiberOf( node );
		while ( fiber && fiber.stateNode !== this ) {
			fiber = fiber.return;
		}
		return Boolean( fiber );
	}
	insert( node ) {
		this.end.before( node );
	}
}
