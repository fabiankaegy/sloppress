import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type {
	ComponentProps,
	ComponentType,
	ReactElement,
	ReactNode,
} from 'react';
import type { Message } from './messages';

export interface AppButtonProps {
	children?: ReactNode;
	className?: string;
	variant?: 'primary' | 'secondary' | 'tertiary' | 'link';
	size?: 'default' | 'compact' | 'small';
	icon?: ReactElement;
	label?: string;
	href?: string;
	isPressed?: boolean;
	isDestructive?: boolean;
	disabled?: boolean;
	accessibleWhenDisabled?: boolean;
	type?: 'button' | 'submit' | 'reset';
	onClick?: ( event: any ) => void;
	'aria-expanded'?: boolean;
	'aria-haspopup'?: ComponentProps< 'button' >[ 'aria-haspopup' ];
}

/**
 * Lightweight button matching WordPress `.components-button` markup without
 * loading `wp-components`.
 */
export function AppButton( {
	children,
	className = '',
	variant,
	size,
	icon,
	label,
	href,
	isPressed,
	isDestructive,
	disabled,
	accessibleWhenDisabled,
	type = 'button',
	onClick,
	...rest
}: AppButtonProps ) {
	const classes = [
		'components-button',
		variant && `is-${ variant }`,
		size === 'compact' && 'is-compact',
		size === 'small' && 'is-small',
		isPressed && 'is-pressed',
		isDestructive && 'is-destructive',
		icon && ! children && 'has-icon',
		className,
	]
		.filter( Boolean )
		.join( ' ' );

	const content = (
		<>
			{ icon }
			{ children }
		</>
	);

	if ( href && ! disabled ) {
		return (
			<a
				href={ href }
				className={ classes }
				aria-label={ label }
				onClick={ onClick }
			>
				{ content }
			</a>
		);
	}

	return (
		<button
			type={ type }
			className={ classes }
			aria-label={ label }
			aria-pressed={ isPressed }
			disabled={ accessibleWhenDisabled ? undefined : disabled }
			aria-disabled={
				accessibleWhenDisabled && disabled ? true : undefined
			}
			onClick={ disabled ? undefined : onClick }
			{ ...rest }
		>
			{ content }
		</button>
	);
}

export interface DropdownMenuItem {
	key: string;
	label: ReactNode;
	info?: string;
	href?: string;
	disabled?: boolean;
	onClick?: () => void;
}

/**
 * Accessible header dropdown menu without loading `wp-components`.
 *
 * @param props
 * @param props.icon  Trigger icon.
 * @param props.label Accessible label.
 * @param props.items Menu items.
 */
export function AppDropdownMenu( {
	icon,
	label,
	items,
}: {
	icon: ReactElement;
	label: string;
	items: DropdownMenuItem[];
} ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const wrapRef = useRef< HTMLDivElement >( null );

	useEffect( () => {
		if ( ! isOpen ) {
			return undefined;
		}
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( event.key === 'Escape' ) {
				setIsOpen( false );
			}
		};
		const onPointerDown = ( event: PointerEvent ) => {
			if ( ! wrapRef.current?.contains( event.target as Node ) ) {
				setIsOpen( false );
			}
		};
		document.addEventListener( 'keydown', onKeyDown );
		document.addEventListener( 'pointerdown', onPointerDown );
		return () => {
			document.removeEventListener( 'keydown', onKeyDown );
			document.removeEventListener( 'pointerdown', onPointerDown );
		};
	}, [ isOpen ] );

	return (
		<div
			ref={ wrapRef }
			className="components-dropdown-menu admin-app__menu"
		>
			<AppButton
				icon={ icon }
				label={ label }
				size="compact"
				aria-expanded={ isOpen }
				aria-haspopup="menu"
				onClick={ () => setIsOpen( ( open ) => ! open ) }
			/>
			{ isOpen && (
				<div
					role="menu"
					aria-label={ label }
					className="components-popover__content components-dropdown-menu__menu admin-app__menu-popover"
				>
					<div className="components-menu-group">
						{ items.map( ( item ) =>
							item.href ? (
								<a
									key={ item.key }
									role="menuitem"
									href={ item.href }
									className="components-button components-menu-item__button admin-app__menu-item"
									onClick={ () => setIsOpen( false ) }
								>
									<span>{ item.label }</span>
									{ item.info && (
										<span className="components-menu-item__info">
											{ item.info }
										</span>
									) }
								</a>
							) : (
								<button
									key={ item.key }
									type="button"
									role="menuitem"
									disabled={ item.disabled }
									className="components-button components-menu-item__button admin-app__menu-item"
									onClick={ () => {
										setIsOpen( false );
										item.onClick?.();
									} }
								>
									{ item.label }
								</button>
							)
						) }
					</div>
				</div>
			) }
		</div>
	);
}

/**
 * Lightweight snackbar list without loading `wp-components`.
 *
 * @param props
 * @param props.className Extra class name.
 * @param props.notices   Messages to show.
 * @param props.onRemove  Removes a message by ID.
 */
export function AppSnackbarList( {
	className = '',
	notices,
	onRemove,
}: {
	className?: string;
	notices: ( Message & { id: string } )[];
	onRemove: ( id: string ) => void;
} ) {
	if ( ! notices.length ) {
		return null;
	}
	return (
		<div
			className={ `components-snackbar-list ${ className }`.trim() }
			role="status"
			aria-live="polite"
		>
			{ notices.map( ( notice ) => (
				<div
					key={ notice.id }
					className="components-snackbar-list__notice-container"
				>
					<div className="components-snackbar" data-testid="snackbar">
						<div className="components-snackbar__content">
							{ notice.content }
							{ notice.actions?.map( ( action, i ) =>
								'url' in action && action.url ? (
									<a
										key={ i }
										href={ action.url }
										className="components-button components-snackbar__action is-link"
									>
										{ action.label }
									</a>
								) : (
									<button
										key={ i }
										type="button"
										className="components-button components-snackbar__action is-link"
										onClick={ () => {
											if ( 'onClick' in action ) {
												action.onClick?.();
											}
											onRemove( notice.id );
										} }
									>
										{ action.label }
									</button>
								)
							) }
						</div>
						<button
							type="button"
							aria-label={ __( 'Dismiss this notice' ) }
							className="components-button is-tertiary admin-app__snackbar-dismiss"
							onClick={ () => onRemove( notice.id ) }
						>
							×
						</button>
					</div>
				</div>
			) ) }
		</div>
	);
}

export interface BundleScriptEntry {
	id: string;
	src: string;
	before?: string;
	after?: string;
}

/**
 * Registry and on-demand script loader for split admin-app screen chunks.
 */
const registry = new Map< string, ComponentType< any > >();
const pending = new Map< string, Promise< ComponentType< any > > >();
const resolvers = new Map<
	string,
	( component: ComponentType< any > ) => void
>();
const listeners = new Set< () => void >();
const loadedScripts = new Map< string, Promise< void > >();
let idleScheduled = false;

export function registerBundle(
	name: string,
	component: ComponentType< any >
) {
	registry.set( name, component );
	resolvers.get( name )?.( component );
	resolvers.delete( name );
	listeners.forEach( ( fn ) => fn() );
}

export function getRegisteredBundle( name: string ) {
	return registry.get( name );
}

export function subscribeBundles( listener: () => void ) {
	listeners.add( listener );
	return () => void listeners.delete( listener );
}

function getBundleEntries(): Record<
	string,
	( string | BundleScriptEntry )[]
> {
	return ( window as any ).wpAdminAppBundles ?? {};
}

function runInline( code?: string ) {
	if ( ! code ) {
		return;
	}
	const el = document.createElement( 'script' );
	el.textContent = code;
	document.head.append( el );
}

function isScriptLoaded( item: BundleScriptEntry ): boolean {
	return Boolean(
		loadedScripts.has( item.id ) ||
		document.getElementById( `${ item.id }-js` ) ||
		document.querySelector( `script[src="${ item.src }"]` )
	);
}

function injectEntry( entry: string | BundleScriptEntry ): Promise< void > {
	const item: BundleScriptEntry =
		typeof entry === 'string' ? { id: entry, src: entry } : entry;
	const inflight = loadedScripts.get( item.id );
	if ( inflight ) {
		return inflight;
	}
	if ( isScriptLoaded( item ) ) {
		const done = Promise.resolve();
		loadedScripts.set( item.id, done );
		return done;
	}
	const promise = new Promise< void >( ( resolve, reject ) => {
		runInline( item.before );
		const el = document.createElement( 'script' );
		el.id = `${ item.id }-js`;
		el.src = item.src;
		el.async = false;
		el.onload = () => {
			runInline( item.after );
			resolve();
		};
		el.onerror = () =>
			reject( new Error( `Failed to load ${ item.src }` ) );
		document.head.append( el );
	} );
	loadedScripts.set( item.id, promise );
	return promise;
}

export function loadBundle( name: string ): Promise< ComponentType< any > > {
	const existing = registry.get( name );
	if ( existing ) {
		return Promise.resolve( existing );
	}
	const inflight = pending.get( name );
	if ( inflight ) {
		return inflight;
	}
	const entries = getBundleEntries()[ name ] ?? [];
	const promise = ( async () => {
		for ( const entry of entries ) {
			await injectEntry( entry );
		}
		const loaded = registry.get( name );
		if ( loaded ) {
			return loaded;
		}
		return await new Promise< ComponentType< any > >( ( resolve ) => {
			resolvers.set( name, resolve );
		} );
	} )();
	pending.set( name, promise );
	return promise;
}

function scheduleIdle( fn: () => void ) {
	if ( typeof window.requestIdleCallback === 'function' ) {
		window.requestIdleCallback( fn );
	} else {
		window.setTimeout( fn, 200 );
	}
}

/**
 * Loads and runs the scripts of `posts` and `list` ahead in quiet moments
 * after the current screen has shown, one script per idle callback, so the
 * first click to a list stays fast without blocking the first screen.
 * Skipped when the user asked the browser to save data.
 */
export function scheduleIdleBundles() {
	if ( idleScheduled ) {
		return;
	}
	const connection = ( navigator as any ).connection;
	if ( connection?.saveData ) {
		return;
	}
	const bundles = getBundleEntries();
	const queue: BundleScriptEntry[] = [];
	const seen = new Set< string >();
	for ( const name of [ 'posts', 'list' ] ) {
		if ( registry.has( name ) ) {
			continue;
		}
		for ( const raw of bundles[ name ] ?? [] ) {
			const item: BundleScriptEntry =
				typeof raw === 'string' ? { id: raw, src: raw } : raw;
			if ( ! seen.has( item.id ) && ! isScriptLoaded( item ) ) {
				seen.add( item.id );
				queue.push( item );
			}
		}
	}
	if ( ! queue.length ) {
		return;
	}
	idleScheduled = true;

	const step = () => {
		const next = queue.shift();
		if ( ! next ) {
			return;
		}
		void injectEntry( next )
			.catch( () => {} )
			.finally( () => {
				if ( queue.length ) {
					scheduleIdle( step );
				}
			} );
	};

	const start = () => scheduleIdle( step );
	if ( document.readyState === 'complete' ) {
		start();
	} else {
		window.addEventListener( 'load', start, { once: true } );
	}
}

/**
 * Predicts which split bundle a given admin path needs, and starts loading it.
 *
 * @param path Admin path such as `/wp-admin/edit.php`.
 */
export function preloadBundleForPath( path: string ) {
	const file = path.split( '?' )[ 0 ].split( '/' ).pop() ?? '';
	if ( file === 'edit.php' ) {
		void loadBundle( 'posts' );
	} else if (
		[
			'users.php',
			'plugins.php',
			'edit-comments.php',
			'edit-tags.php',
			'link-manager.php',
		].includes( file )
	) {
		void loadBundle( 'list' );
	} else if (
		! [
			'options-general.php',
			'options-writing.php',
			'options-reading.php',
			'options-discussion.php',
			'options-media.php',
			'options-permalink.php',
			'options-privacy.php',
			'profile.php',
			'user-edit.php',
			'user-new.php',
		].includes( file )
	) {
		void loadBundle( 'more' );
	}
}
