/**
 * Ofertas en el carrito de DIGITALÍSIMO Tienda: la casilla agrega o quita la oferta. En el pago clásico y el carrito va
 * por `?wc-ajax=digitalisimo_store_offer` y luego refresca el pago; en el pago de bloques, por la Store API
 * (`extensionCartUpdate`), que vuelve a dibujar el resumen solo. El precio nunca sale de aquí: lo pone el servidor.
 */
( function () {
	'use strict';
	var busy = false;
	function refreshClassic() {
		if ( window.jQuery ) {
			window.jQuery( document.body ).trigger( 'update_checkout' );
			window.jQuery( document.body ).trigger( 'wc_update_cart' );
		}
		if ( ! document.querySelector( 'form.checkout' ) && ! document.querySelector( '.woocommerce-cart-form' ) ) {
			window.location.reload();
		}
	}
	function send( box, input ) {
		var offer = input.value;
		var accept = input.checked;
		if ( busy ) {
			input.checked = ! accept;
			return;
		}
		busy = true;
		input.disabled = true;
		var done = function ( ok ) {
			busy = false;
			input.disabled = false;
			if ( ! ok ) {
				input.checked = ! accept;
			}
		};
		var blocks = window.wc && window.wc.blocksCheckout && 'function' === typeof window.wc.blocksCheckout.extensionCartUpdate;
		if ( 'blocks' === box.getAttribute( 'data-mode' ) && blocks ) {
			window.wc.blocksCheckout.extensionCartUpdate( { namespace: box.getAttribute( 'data-namespace' ), data: { offer: offer, accept: accept } } )
				.then( function () { done( true ); } )
				.catch( function () { done( false ); } );
			return;
		}
		var body = new window.FormData();
		body.append( 'security', box.getAttribute( 'data-nonce' ) );
		body.append( 'offer', offer );
		body.append( 'accept', accept ? '1' : '0' );
		window.fetch( box.getAttribute( 'data-ajax' ), { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( json ) {
				done( !! ( json && json.success ) );
				if ( json && json.success ) {
					refreshClassic();
				} else if ( json && json.data && json.data.message ) {
					window.alert( json.data.message );
				}
			} )
			.catch( function () { done( false ); } );
	}
	document.addEventListener( 'change', function ( event ) {
		var input = event.target;
		if ( ! input || ! input.matches || ! input.matches( '[data-offer-toggle]' ) ) {
			return;
		}
		var box = input.closest( '[data-digitalisimo-offers]' );
		if ( box ) {
			send( box, input );
		}
	} );
} )();
