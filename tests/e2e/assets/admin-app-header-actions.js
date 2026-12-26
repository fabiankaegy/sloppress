const { createElement } = window.wp.element;

export default {
	'acme/automate': {
		RenderModal: ( { closeModal } ) =>
			createElement(
				window.wp.components.Button,
				{ variant: 'primary', onClick: closeModal },
				'Start'
			),
	},
	'acme/clean': {
		callback: ( items, { registry } ) =>
			registry
				.dispatch( 'core/notices' )
				.createSuccessNotice( 'All clean.', { type: 'snackbar' } ),
	},
};
