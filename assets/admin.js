( function () {
	'use strict';

	// Confirm before destructive single-ticket forms.
	document.querySelectorAll( 'form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );

	// List: select all, confirm bulk delete, do nothing when no action is chosen.
	var list = document.querySelector( '.wpd-listform' );
	if ( list ) {
		var all = list.querySelector( '[data-select-all]' );
		if ( all ) {
			all.addEventListener( 'change', function () {
				list.querySelectorAll( 'input[name="ids[]"]' ).forEach( function ( box ) {
					box.checked = all.checked;
				} );
			} );
		}
		list.addEventListener( 'submit', function ( e ) {
			var action = list.querySelector( 'select[name="bulk"]' );
			var ticked = list.querySelectorAll( 'input[name="ids[]"]:checked' ).length;
			if ( ! action || '' === action.value || 0 === ticked ) {
				e.preventDefault();
				return;
			}
			if ( 'delete' === action.value && ! window.confirm( list.getAttribute( 'data-confirm-delete' ) ) ) {
				e.preventDefault();
			}
		} );
	}

	// Ticket page: Ctrl/Cmd + Enter sends; the status picker only matters for real replies.
	var composer = document.querySelector( '.wpd-composer' );
	if ( composer ) {
		var area = composer.querySelector( 'textarea' );
		var after = composer.querySelector( '.wpd-after' );
		if ( area ) {
			area.addEventListener( 'keydown', function ( e ) {
				if ( ( e.ctrlKey || e.metaKey ) && 'Enter' === e.key ) {
					e.preventDefault();
					if ( composer.reportValidity() ) {
						composer.submit();
					}
				}
			} );
		}
		composer.querySelectorAll( 'input[name="kind"]' ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				if ( after ) {
					after.style.display = 'reply' === radio.value ? '' : 'none';
				}
			} );
		} );
	}

	// Board: drag a card to another column to change its status.
	var board = document.querySelector( '.wpd-board' );
	if ( board && window.wpdesk ) {
		var dragged = null;
		var home = null;

		var recount = function () {
			board.querySelectorAll( '.wpd-col' ).forEach( function ( col ) {
				var n = col.querySelectorAll( '.wpd-card-t' ).length;
				var badge = col.querySelector( '[data-count]' );
				if ( badge ) {
					badge.textContent = String( n );
				}
			} );
		};

		board.addEventListener( 'dragstart', function ( e ) {
			var card = e.target.closest ? e.target.closest( '.wpd-card-t' ) : null;
			if ( ! card ) {
				return;
			}
			dragged = card;
			home = card.parentNode;
			card.classList.add( 'is-dragging' );
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData( 'text/plain', card.getAttribute( 'data-id' ) );
		} );

		board.addEventListener( 'dragend', function () {
			if ( dragged ) {
				dragged.classList.remove( 'is-dragging' );
			}
			board.querySelectorAll( '.wpd-col.is-over' ).forEach( function ( c ) {
				c.classList.remove( 'is-over' );
			} );
			dragged = null;
		} );

		board.querySelectorAll( '.wpd-col' ).forEach( function ( col ) {
			col.addEventListener( 'dragover', function ( e ) {
				if ( dragged ) {
					e.preventDefault();
					col.classList.add( 'is-over' );
				}
			} );
			col.addEventListener( 'dragleave', function ( e ) {
				if ( ! col.contains( e.relatedTarget ) ) {
					col.classList.remove( 'is-over' );
				}
			} );
			col.addEventListener( 'drop', function ( e ) {
				e.preventDefault();
				col.classList.remove( 'is-over' );
				if ( ! dragged ) {
					return;
				}
				var card = dragged;
				var target = col.querySelector( '.wpd-cards' );
				if ( target === home ) {
					return;
				}
				var previous = home;
				target.insertBefore( card, target.firstChild );
				recount();

				var body = new URLSearchParams();
				body.set( 'action', 'wpdesk_move' );
				body.set( 'nonce', window.wpdesk.nonce );
				body.set( 'ticket', card.getAttribute( 'data-id' ) );
				body.set( 'status', col.getAttribute( 'data-status' ) );
				window.fetch( window.wpdesk.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( json ) {
						if ( ! json || ! json.success ) {
							throw new Error( 'move failed' );
						}
						card.classList.remove( 'is-unread' );
					} )
					.catch( function () {
						previous.insertBefore( card, previous.firstChild );
						recount();
						window.alert( window.wpdesk.error );
					} );
			} );
		} );
	}
}() );
