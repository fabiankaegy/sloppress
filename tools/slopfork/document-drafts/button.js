// The button "From a document" next to "Add post". A link opens the screen without a page load.
const open = ( type ) => ( {
	callback() {
		const link = document.createElement( 'a' );
		link.href = `edit.php?page=document-drafts&type=${ type }`;
		document.body.append( link );
		link.click();
		link.remove();
	},
} );

export default {
	'document-drafts/open-post': open( 'post' ),
	'document-drafts/open-page': open( 'page' ),
};
