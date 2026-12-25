import { Button as WCButton } from '@wordpress/components';
import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useOptimisticState } from '@wordpress/routes-admin-app/optimistic-state';
import { InputControl, Stack, TextareaControl } from '@wordpress/ui';
import { formatDate } from '../format';
import { addDraft, saveDraft } from '../quick-draft';
import type { Draft, WidgetProps } from '../types';

export interface Text {
	title: string;
	content: string;
}

const EMPTY: Text = { title: '', content: '' };

const isEmpty = ( { title, content }: Text ) =>
	! title.trim() && ! content.trim();

/**
 * Writes down an idea for a post.
 *
 * @param props
 * @param props.data     The last drafts.
 * @param props.admin    What `useAdminScreen()` returned.
 * @param props.text     What the user typed.
 * @param props.onChange Changes that.
 */
export function QuickDraft( {
	data,
	admin,
	text,
	onChange,
}: WidgetProps< { drafts: Draft[] } > & {
	text: Text;
	onChange: ( update: ( text: Text ) => Text ) => void;
} ) {
	const ref = useRef< HTMLFormElement >( null );
	const [ drafts, apply ] = useOptimisticState(
		admin,
		data.drafts,
		addDraft
	);

	const save = ( event: React.SyntheticEvent ) => {
		event.preventDefault();
		if ( isEmpty( text ) ) {
			return;
		}
		const words = text.content.trim().split( /\s+/ );
		const draft: Draft = {
			id: -Date.now(),
			title: text.title.trim() || __( '(no title)' ),
			href: '',
			date: new Date().toISOString(),
			excerpt:
				words.slice( 0, 10 ).join( ' ' ) +
				( words.length > 10 ? '…' : '' ),
		};
		onChange( () => EMPTY );
		ref.current?.querySelector( 'input' )?.focus();
		apply(
			draft,
			async () => {
				try {
					const change = await saveDraft(
						draft,
						text.title,
						text.content
					);
					return {
						change,
						message: {
							content: __( 'Draft saved.' ),
							actions: [
								{ label: __( 'Edit' ), url: change.href },
							],
						},
					};
				} catch ( error ) {
					onChange( ( current ) =>
						isEmpty( current )
							? text
							: {
									title: current.title || text.title,
									content: [ current.content, text.content ]
										.filter( Boolean )
										.join( '\n\n' ),
								}
					);
					throw error;
				}
			},
			__( 'The draft could not be saved.' )
		);
	};

	return (
		<>
			<form ref={ ref } onSubmit={ save }>
				<Stack direction="column" gap="lg">
					<InputControl
						label={ __( 'Title' ) }
						value={ text.title }
						autoComplete="off"
						onValueChange={ ( title ) =>
							onChange( ( current ) => ( { ...current, title } ) )
						}
					/>
					<TextareaControl
						label={ __( 'Content' ) }
						placeholder={ __( 'What’s on your mind?' ) }
						value={ text.content }
						rows={ 4 }
						onValueChange={ ( content ) =>
							onChange( ( current ) => ( {
								...current,
								content,
							} ) )
						}
						onKeyDown={ ( event: React.KeyboardEvent ) => {
							if (
								event.key === 'Enter' &&
								( event.metaKey || event.ctrlKey )
							) {
								save( event );
							}
						} }
					/>
					<div>
						<WCButton
							__next40pxDefaultSize
							variant="secondary"
							type="submit"
							disabled={ isEmpty( text ) }
							accessibleWhenDisabled
						>
							{ __( 'Save draft' ) }
						</WCButton>
					</div>
				</Stack>
			</form>
			{ drafts.length > 0 && (
				<>
					<h3>
						{ __( 'Your recent drafts' ) }
						{ drafts.length > 3 && (
							<a href="edit.php?post_status=draft">
								{ __( 'View all drafts' ) }
							</a>
						) }
					</h3>
					<ul className="admin-app__rows">
						{ drafts
							.slice( 0, 3 )
							.map( ( { id, title, href, date, excerpt } ) => (
								<li key={ id } className="admin-app__draft">
									<a href={ href || undefined }>{ title }</a>
									<time dateTime={ date }>
										{ formatDate( date ) }
									</time>
									{ excerpt && <p>{ excerpt }</p> }
								</li>
							) ) }
					</ul>
				</>
			) }
		</>
	);
}
