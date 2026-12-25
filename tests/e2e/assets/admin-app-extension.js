/**
 * The JavaScript parts of what admin-app-extension.php registers.
 */
const { createElement } = window.wp.element;

const words = {
	getValue: ( { item } ) =>
		( item.content?.raw ?? '' )
			.replace( /<[^>]*>/g, ' ' )
			.split( /\s+/ )
			.filter( Boolean ).length,
	render: ( { item, field } ) =>
		createElement( 'span', null, `${ field.getValue( { item } ) } words` ),
};

const broken = {
	getValue: () => '',
	render: () => {
		throw new Error( 'A field of a plugin fails.' );
	},
};

const closeComments = {
	isEligible: ( item ) => item.comment_status === 'open',
	callback: async ( items, { registry, onActionPerformed } ) => {
		const { saveEntityRecord } = registry.dispatch( 'core' );
		await Promise.all(
			items.map( ( { id, type } ) =>
				saveEntityRecord( 'postType', type, {
					id,
					comment_status: 'closed',
				} )
			)
		);
		onActionPerformed?.( items );
	},
};

const report = {
	RenderModal: ( { closeModal } ) =>
		createElement(
			'div',
			null,
			createElement( 'p', null, 'Every page has an owner.' ),
			createElement(
				window.wp.components.Button,
				{ variant: 'primary', onClick: closeModal },
				'Close report'
			)
		),
};

const tidy = {
	callback: ( items, { registry } ) => {
		registry
			.dispatch( 'core/notices' )
			.createSuccessNotice( 'All tidy.', { type: 'snackbar' } );
	},
};

export default {
	'acme/words': words,
	'acme/broken': broken,
	'acme/close-comments': closeComments,
	'acme/report': report,
	'acme/tidy': tidy,
};
