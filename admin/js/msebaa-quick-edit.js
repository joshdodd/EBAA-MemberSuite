/**
 * Members Only checkbox in Quick Edit.
 *
 * Inserts the checkbox into the Quick Edit row from a template, so it does
 * not depend on which list-table columns are shown, then seeds it from the
 * row's hidden inline data when Quick Edit opens.
 */
( function ( $ ) {
	'use strict';

	if ( typeof window.inlineEditPost === 'undefined' ) {
		return;
	}

	$( function () {
		var template = document.getElementById( 'msebaa-quick-edit-template' );
		var $save = $( '#inline-edit .inline-edit-save' );
		if ( ! template || ! $save.length || $( '#inline-edit .msebaa-quick-edit' ).length ) {
			return;
		}

		$save.before( document.importNode( template.content, true ) );
	} );

	var originalEdit = window.inlineEditPost.edit;

	window.inlineEditPost.edit = function ( id ) {
		var result = originalEdit.apply( this, arguments );

		var postId = typeof id === 'object' ? parseInt( this.getId( id ), 10 ) : parseInt( id, 10 );
		if ( ! postId ) {
			return result;
		}

		var flagged = $.trim( $( '#inline_' + postId + ' .msebaa_members_only' ).text() ) === '1';
		$( '#edit-' + postId ).find( 'input[name="msebaa_members_only"]' ).prop( 'checked', flagged );

		return result;
	};
} )( jQuery );
