import { __ } from '@wordpress/i18n';
import { postAjax } from '@wordpress/routes-admin-app';
import type { PrivacyRequest } from '../types';

/** What to do with the data of a person. */
export type Task = 'download' | 'email' | 'erase';

export interface Outcome {
	intent: 'success' | 'warning';
	message: string;
	details: string[];
	/** The file with the data. */
	url?: string;
}

interface Answer {
	done: boolean;
	url?: string;
	items_removed?: boolean;
	items_retained?: boolean;
	messages?: string[];
}

/**
 * Asks each exporter or eraser for all of its pages, one after another.
 *
 * @param id            The ID of the request.
 * @param request       What the server needs to know about it.
 * @param request.nonce
 * @param request.count
 * @param task          What to do.
 * @param onProgress    Gets a number from 0 to 1.
 * @return All answers.
 */
async function runPages(
	id: string,
	{ nonce, count }: PrivacyRequest,
	task: Task,
	onProgress: ( progress: number ) => void
): Promise< Answer[] > {
	const answers: Answer[] = [];
	for ( let index = 1; index <= count; index++ ) {
		for ( let page = 1, isDone = false; ! isDone; page++ ) {
			const { success, data } = JSON.parse(
				await postAjax( {
					id,
					page,
					security: nonce,
					...( task === 'erase'
						? {
								action: 'wp-privacy-erase-personal-data',
								eraser: index,
							}
						: {
								action: 'wp-privacy-export-personal-data',
								exporter: index,
								sendAsEmail: String( task === 'email' ),
							} ),
				} )
			);
			if ( ! success ) {
				throw new Error( typeof data === 'string' ? data : '' );
			}
			answers.push( data );
			isDone = data.done;
		}
		onProgress( index / count );
	}
	return answers;
}

function getEraseMessage( isRemoved: boolean, isRetained: boolean ) {
	if ( isRemoved ) {
		return isRetained
			? __(
					'Personal data was found for this user but some of the personal data found was not erased.'
				)
			: __( 'All of the personal data found for this user was erased.' );
	}
	return isRetained
		? __( 'Personal data was found for this user but was not erased.' )
		: __( 'No personal data was found for this user.' );
}

/**
 * Exports or erases the data of a person.
 *
 * @param id         The ID of the request.
 * @param request    What the server needs to know about it.
 * @param task       What to do.
 * @param onProgress Gets a number from 0 to 1.
 */
export async function runTask(
	id: string,
	request: PrivacyRequest,
	task: Task,
	onProgress: ( progress: number ) => void
): Promise< Outcome > {
	const answers = await runPages( id, request, task, onProgress );
	if ( task === 'erase' ) {
		const isRetained = answers.some( ( answer ) => answer.items_retained );
		return {
			intent: isRetained ? 'warning' : 'success',
			message: getEraseMessage(
				answers.some( ( answer ) => answer.items_removed ),
				isRetained
			),
			details: answers.flatMap( ( { messages } ) => messages ?? [] ),
		};
	}
	if ( task === 'email' ) {
		return {
			intent: 'success',
			message: __( 'This user’s personal data export link was sent.' ),
			details: [],
		};
	}
	const url = answers.at( -1 )?.url;
	if ( ! url ) {
		throw new Error( __( 'No personal data export file was generated.' ) );
	}
	return {
		intent: 'success',
		message: __( 'This user’s personal data export file was downloaded.' ),
		details: [],
		url,
	};
}
