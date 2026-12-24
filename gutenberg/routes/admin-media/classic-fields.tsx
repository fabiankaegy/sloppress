import { Button as WCButton } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { createContext, useContext } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { Media } from '@wordpress/media-editor';
import { getPlugin, registerPlugin } from '@wordpress/plugins';
import { unlock } from '@wordpress/routes-lock-unlock';
import { useRun } from '../admin-screen/actions';
import { DomContent } from '../admin-screen/dom';
import { getRequest } from '../admin-screen/form';
import type { AdminScreen } from '../admin-screen/types';

const { MediaEditorPanel, MEDIA_EDITOR_PLUGIN_SCOPE } =
	unlock( editorPrivateApis );

const PLUGIN_NAME = 'admin-app-classic-fields';

/** What the media editor has itself. The form still sends the fields in it. */
const KNOWN = [
	'#titlediv',
	'.wp_attachment_holder',
	'.wp_attachment_details',
	'#submitdiv',
	'#authordiv',
	'#slugdiv',
	'.media-types-required-info',
].join();

/** The controls of the form with a value that the media editor changes. */
const FIELDS: Record< string, string > = {
	post_title: 'title',
	excerpt: 'caption',
	content: 'description',
	_wp_attachment_image_alt: 'alt_text',
};

export interface ClassicForm {
	form: HTMLFormElement;
	/** The part of the form that shows. */
	element: HTMLElement;
	screen: AdminScreen;
	id: number;
}

const forms = new WeakMap< AdminScreen, ClassicForm | null >();

/**
 * Returns what is only in the classic form for a file, such as the meta boxes and fields
 * of plugins.
 *
 * @param screen The screen.
 * @param id     The ID of the attachment.
 * @return The form, or null when it has nothing else.
 */
export function getClassicForm(
	screen: AdminScreen,
	id: number
): ClassicForm | null {
	let result = forms.get( screen );
	if ( result === undefined ) {
		const form = screen.content.querySelector< HTMLFormElement >( '#post' );
		const element = form?.querySelector< HTMLElement >( '#poststuff' );
		element
			?.querySelectorAll( KNOWN )
			.forEach( ( part ) => part.classList.add( 'admin-media-known' ) );
		const hasMore = element?.querySelector(
			'.compat-attachment-fields, .postbox:not(.admin-media-known, .hide-if-js)'
		);
		result =
			form && element && hasMore ? { form, element, screen, id } : null;
		forms.set( screen, result );
	}
	return result;
}

const ClassicFormContext = createContext< ClassicForm | null >( null );

export const ClassicFormProvider = ClassicFormContext.Provider;

const getText = ( value: string | { raw?: string } | undefined ) =>
	( typeof value === 'string' ? value : value?.raw ) ?? '';

function Content( { form, element, screen, id }: ClassicForm ) {
	const { run, isBusy } = useRun();
	const { clearEntityRecordEdits, invalidateResolution } =
		useDispatch( coreStore );
	const args = [ 'postType', 'attachment', id ] as const;
	const media = useSelect(
		( select ) =>
			select( coreStore ).getEditedEntityRecord( ...args ) as
				Media | undefined,
		// eslint-disable-next-line react-hooks/exhaustive-deps
		[ id ]
	);
	const save = async () => {
		// The panel is not in the form.
		element
			.querySelectorAll( 'input, select, textarea' )
			.forEach( ( control ) => control.setAttribute( 'form', form.id ) );
		// The form sends all of its fields, so it needs the values of the other panel.
		for ( const [ name, field ] of Object.entries( FIELDS ) ) {
			const control = form.elements.namedItem( name );
			if (
				control instanceof HTMLInputElement ||
				control instanceof HTMLTextAreaElement
			) {
				control.value = getText( media?.[ field ] );
			}
		}
		const button = form.querySelector< HTMLElement >( '#publish' );
		const notices = await screen.submit(
			...getRequest( form, button ?? undefined )
		);
		await clearEntityRecordEdits( ...args );
		await invalidateResolution( 'getEntityRecord', [ ...args ] );
		return notices;
	};

	return (
		<>
			<DomContent
				element={ element }
				className="admin-screen-content admin-media-more"
			/>
			<WCButton
				__next40pxDefaultSize
				variant="secondary"
				isBusy={ isBusy }
				disabled={ isBusy }
				accessibleWhenDisabled
				onClick={ () => run( save ) }
			>
				{ __( 'Save settings' ) }
			</WCButton>
		</>
	);
}

function ClassicPanel() {
	const classicForm = useContext( ClassicFormContext );
	return (
		classicForm && (
			<MediaEditorPanel
				name="core/classic-fields"
				title={ __( 'More settings' ) }
			>
				<Content { ...classicForm } />
			</MediaEditorPanel>
		)
	);
}

if ( ! getPlugin( PLUGIN_NAME ) ) {
	registerPlugin( PLUGIN_NAME, {
		scope: MEDIA_EDITOR_PLUGIN_SCOPE,
		render: ClassicPanel,
	} );
}
