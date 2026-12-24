import { Icon as WCIcon } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { isRTL } from '@wordpress/i18n';
import { chevronDown, chevronLeft, chevronRight } from '@wordpress/icons';
import type { KeyboardEvent } from 'react';
import type { FileNode } from './file-editor-types';
import { getFolderId, getFolders } from './get-folders';

/**
 * The files of a plugin or a theme. The folders with the current file are open.
 *
 * @param props
 * @param props.label   The label.
 * @param props.files   The files.
 * @param props.current The path of the current file.
 * @param props.getUrl  Returns the URL of a file.
 * @param props.onOpen  Called when the user opens a file. It returns whether the link should do nothing.
 */
export function FileTree( {
	label,
	files,
	current,
	getUrl,
	onOpen,
}: {
	label: string;
	files: FileNode[];
	current: string;
	getUrl: ( path: string ) => string;
	onOpen: ( path: string ) => boolean;
} ) {
	const ref = useRef< HTMLUListElement >( null );
	const [ changes, setChanges ] = useState< Record< string, boolean > >( {} );
	// Only one item is a tab stop. That is the current file, until the focus moves.
	const [ focused, setFocused ] = useState< string >();
	const folders = getFolders( files, current );
	const currentFolders = folders ?? [];
	const isOpen = ( id: string ) =>
		changes[ id ] ?? currentFolders.includes( id );
	const setIsOpen = ( ids: string[], value: boolean ) =>
		setChanges( ( all ) => ( {
			...all,
			...Object.fromEntries( ids.map( ( id ) => [ id, value ] ) ),
		} ) );

	useEffect( () => {
		setFocused( undefined );
		// They stay open when the user opens a file somewhere else.
		setIsOpen( currentFolders, true );
		ref.current
			?.querySelector( '[aria-current]' )
			?.scrollIntoView( { block: 'nearest' } );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only for another file.
	}, [ current ] );

	const onKeyDown = ( event: KeyboardEvent ) => {
		const item = ( event.target as Element ).closest< HTMLElement >(
			'[role="treeitem"]'
		);
		if ( ! item || event.ctrlKey || event.metaKey || event.altKey ) {
			return;
		}
		const items = Array.from(
			ref.current!.querySelectorAll< HTMLElement >( '[role="treeitem"]' )
		);
		const index = items.indexOf( item );
		const { id } = item.dataset;
		const isFolder = item.hasAttribute( 'aria-expanded' );
		const isExpanded = item.getAttribute( 'aria-expanded' ) === 'true';
		const [ openKey, closeKey ] = isRTL()
			? [ 'ArrowLeft', 'ArrowRight' ]
			: [ 'ArrowRight', 'ArrowLeft' ];
		let next: HTMLElement | null | undefined;
		switch ( event.key ) {
			case 'ArrowDown':
				next = items[ index + 1 ];
				break;
			case 'ArrowUp':
				next = items[ index - 1 ];
				break;
			case 'Home':
				next = items[ 0 ];
				break;
			case 'End':
				next = items[ items.length - 1 ];
				break;
			case openKey:
				if ( isExpanded ) {
					next = items[ index + 1 ];
				} else if ( isFolder ) {
					setIsOpen( [ id! ], true );
				}
				break;
			case closeKey:
				if ( isExpanded ) {
					setIsOpen( [ id! ], false );
				} else {
					next =
						item.parentElement!.closest< HTMLElement >(
							'[role="treeitem"]'
						);
				}
				break;
			case 'Enter':
			case ' ':
				if ( isFolder ) {
					setIsOpen( [ id! ], ! isExpanded );
				} else {
					item.click();
				}
				break;
			case '*':
				setIsOpen(
					Array.from(
						item
							.closest( 'ul' )!
							.querySelectorAll< HTMLElement >(
								':scope > [aria-expanded]'
							),
						( folder ) => folder.dataset.id!
					),
					true
				);
				break;
			default:
				if ( event.key.length !== 1 ) {
					return;
				}
				next = [
					...items.slice( index + 1 ),
					...items.slice( 0, index ),
				].find( ( { textContent } ) =>
					textContent
						?.toLowerCase()
						.startsWith( event.key.toLowerCase() )
				);
		}
		event.preventDefault();
		next?.focus();
	};

	const renderFiles = ( all: FileNode[], parent: string, level: number ) =>
		all.map( ( { name, path, title, files: children }, index ) => {
			const id = path ?? getFolderId( parent, name );
			const position = {
				'data-id': id,
				'aria-level': level,
				'aria-posinset': index + 1,
				'aria-setsize': all.length,
				tabIndex: id === ( focused ?? current ) ? 0 : -1,
			};
			if ( ! children ) {
				return (
					<li key={ id } role="none">
						<a
							{ ...position }
							role="treeitem"
							href={ getUrl( id ) }
							aria-current={ id === current ? 'page' : undefined }
							onClick={ ( event ) => {
								if (
									! event.metaKey &&
									! event.ctrlKey &&
									! event.shiftKey &&
									onOpen( id )
								) {
									event.preventDefault();
								}
							} }
						>
							{ name }
							{ title && <span>{ title }</span> }
						</a>
					</li>
				);
			}
			const isExpanded = isOpen( id );
			const closedIcon = isRTL() ? chevronLeft : chevronRight;
			return (
				// eslint-disable-next-line jsx-a11y/click-events-have-key-events -- The tree has the keys, and `position` the tab stop.
				<li
					key={ id }
					{ ...position }
					role="treeitem"
					aria-expanded={ isExpanded }
					aria-label={ name }
					onClick={ ( event ) => {
						if ( event.target instanceof Element ) {
							const item =
								event.target.closest( '[role="treeitem"]' );
							if ( item === event.currentTarget ) {
								setIsOpen( [ id ], ! isExpanded );
							}
						}
					} }
				>
					<span className="admin-app__folder">
						<WCIcon
							icon={ isExpanded ? chevronDown : closedIcon }
							size={ 20 }
						/>
						{ name }
					</span>
					{ isExpanded && (
						<ul role="group">
							{ renderFiles( children, id, level + 1 ) }
						</ul>
					) }
				</li>
			);
		} );

	const hasFocused = focused !== undefined || !! folders;
	return (
		<ul
			ref={ ref }
			role="tree"
			aria-label={ label }
			className="admin-app__files"
			// Without the current file, the first item gets the focus.
			tabIndex={ hasFocused ? undefined : 0 }
			onKeyDown={ onKeyDown }
			onFocus={ ( { target } ) => {
				if ( target === ref.current ) {
					ref.current
						.querySelector< HTMLElement >( '[role="treeitem"]' )
						?.focus();
				} else {
					setFocused(
						target.closest< HTMLElement >( '[role="treeitem"]' )
							?.dataset.id
					);
				}
			} }
		>
			{ renderFiles( files, '', 1 ) }
		</ul>
	);
}
