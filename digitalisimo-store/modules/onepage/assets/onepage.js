/**
 * Pago en una página de DIGITALÍSIMO Tienda: cambiar las piezas de un producto lo pone en el carrito por
 * `?wc-ajax=digitalisimo_store_onepage` y refresca el pago de la misma página (o la recarga si todavía no había pago).
 * El precio lo calcula la tienda en el servidor; aquí sólo se manda qué producto y cuántas piezas.
 */
( function () {
	'use strict';
	function send( box, row, quantity ) {
		var body = new window.FormData();
		body.append( 'security', box.getAttribute( 'data-nonce' ) );
		body.append( 'ids', box.getAttribute( 'data-ids' ) );
		body.append( 'sig', box.getAttribute( 'data-sig' ) );
		body.append( 'product', row.getAttribute( 'data-product' ) );
		body.append( 'quantity', String( quantity ) );
		row.setAttribute( 'aria-busy', 'true' );
		window.fetch( box.getAttribute( 'data-ajax' ), { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( json ) {
				row.removeAttribute( 'aria-busy' );
				if ( ! json || ! json.success ) {
					window.alert( json && json.data && json.data.message ? json.data.message : 'No se pudo actualizar tu pedido.' );
					return;
				}
				if ( ! document.querySelector( 'form.checkout' ) || json.data.empty ) {
					window.location.reload();
					return;
				}
				if ( window.jQuery ) {
					window.jQuery( document.body ).trigger( 'update_checkout' );
				}
			} )
			.catch( function () { row.removeAttribute( 'aria-busy' ); } );
	}
	document.addEventListener( 'change', function ( event ) {
		var input = event.target;
		if ( ! input || ! input.matches || ! input.matches( '[data-onepage-qty]' ) ) {
			return;
		}
		var row = input.closest( '[data-product]' );
		var box = input.closest( '[data-digitalisimo-onepage]' );
		if ( row && box ) {
			send( box, row, Math.max( 0, parseInt( input.value, 10 ) || 0 ) );
		}
	} );
	document.addEventListener( 'click', function ( event ) {
		var button = event.target && event.target.closest ? event.target.closest( '[data-onepage-add]' ) : null;
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		var row = button.closest( '[data-product]' );
		var box = button.closest( '[data-digitalisimo-onepage]' );
		var input = row ? row.querySelector( '[data-onepage-qty]' ) : null;
		var quantity = input ? Math.max( 1, parseInt( input.value, 10 ) || 1 ) : 1;
		if ( input ) {
			input.value = String( quantity );
		}
		if ( row && box ) {
			send( box, row, quantity );
		}
	} );
} )();
