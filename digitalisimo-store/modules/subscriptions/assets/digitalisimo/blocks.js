/**
 * DIGITALÍSIMO Suscripciones · carrito y pago de bloques.
 *
 * JavaScript propio y legible, sin compilación (wp.element, como el Asistente de IA Tools), en lugar del compilado del
 * original (build/index.js), cuya fuente no venía en el paquete. Lee los datos que la Store API ya expone
 * (WC_Subscriptions_Extend_Store_Endpoint: `extensions.subscriptions` en cada artículo y en el carrito, y
 * `subscriptions_cart_meta`) y:
 *
 *  - muestra el periodo junto al precio de cada artículo («/ mes», «cada 3 meses», «durante 12 meses»), el «hoy» de la
 *    cuota de alta y el tipo de artículo (resuscripción, cambio de plan);
 *  - llama «Total a pagar hoy» al total cuando el carrito lleva suscripciones;
 *  - añade, bajo el total, el total recurrente de cada periodo con la fecha del primer cobro;
 *  - esconde los cupones que sólo aplican a la renovación y usa el texto del botón que pide el servidor.
 */
( function ( wp, wc ) {
	'use strict';

	if ( ! wp || ! wc || ! wc.blocksCheckout || ! wp.element || ! wp.i18n ) {
		return;
	}

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;
	var checkout = wc.blocksCheckout;
	var settings = wc.wcSettings || {};
	var priceFormat = wc.priceFormat || {};

	/** Nombre del periodo, en singular o plural. */
	function periodName( period, count ) {
		switch ( period ) {
			case 'day':
				return _n( 'day', 'days', count, 'digitalisimo-subscriptions' );
			case 'week':
				return _n( 'week', 'weeks', count, 'digitalisimo-subscriptions' );
			case 'year':
				return _n( 'year', 'years', count, 'digitalisimo-subscriptions' );
			default:
				return _n( 'month', 'months', count, 'digitalisimo-subscriptions' );
		}
	}

	/** «/ mes» o «cada 3 meses». */
	function frequency( interval, period ) {
		interval = parseInt( interval, 10 ) || 1;
		if ( 1 === interval ) {
			/* translators: %s: billing period (month, year…). */
			return sprintf( __( '/ %s', 'digitalisimo-subscriptions' ), periodName( period, 1 ) );
		}
		/* translators: 1: number of periods, 2: billing period (months, years…). */
		return sprintf( __( 'every %1$d %2$s', 'digitalisimo-subscriptions' ), interval, periodName( period, interval ) );
	}

	/** «durante 12 meses» (vacío si no tiene fin o si dura un solo cobro). */
	function length( subscriptionLength, interval, period ) {
		subscriptionLength = parseInt( subscriptionLength, 10 ) || 0;
		if ( ! subscriptionLength || subscriptionLength === ( parseInt( interval, 10 ) || 1 ) ) {
			return '';
		}
		/* translators: 1: number of periods, 2: billing period (months, years…). */
		return sprintf( __( 'for %1$d %2$s', 'digitalisimo-subscriptions' ), subscriptionLength, periodName( period, subscriptionLength ) );
	}

	/** El formato de precio de WooCommerce («<price/>») con el periodo detrás. */
	function withPeriod( format, data, includeLength ) {
		if ( ! data || ! data.billing_period || ! data.billing_interval ) {
			return format;
		}
		var out = format + ' ' + frequency( data.billing_interval, data.billing_period );
		var extra = includeLength ? length( data.subscription_length, data.billing_interval, data.billing_period ) : '';
		return extra ? out + ' ' + extra : out;
	}

	/** Moneda de una respuesta de la Store API (o la de la tienda). */
	function currencyOf( totals ) {
		if ( priceFormat.getCurrencyFromPriceResponse ) {
			return priceFormat.getCurrencyFromPriceResponse( totals );
		}
		return priceFormat.getCurrency ? priceFormat.getCurrency() : {};
	}

	/** Importe en unidades menores (como viene de la Store API) con la moneda dada. */
	function money( value, currency ) {
		if ( priceFormat.formatPrice ) {
			return priceFormat.formatPrice( parseInt( value, 10 ) || 0, currency );
		}
		return String( value );
	}

	/** Fecha de la Store API (AAAA-MM-DD HH:MM:SS) en el formato corto del navegador. */
	function shortDate( value ) {
		if ( ! value ) {
			return '';
		}
		var date = new Date( String( value ).replace( ' ', 'T' ) + 'Z' );
		if ( isNaN( date.getTime() ) ) {
			return String( value );
		}
		try {
			return date.toLocaleDateString( undefined, { year: 'numeric', month: 'long', day: 'numeric' } );
		} catch ( e ) {
			return date.toISOString().slice( 0, 10 );
		}
	}

	/** Título del total recurrente: «Total recurrente mensual», «Total recurrente cada 3 meses»… */
	function recurringTitle( cart ) {
		var interval = parseInt( cart.billing_interval, 10 ) || 1;
		if ( 1 === interval ) {
			switch ( cart.billing_period ) {
				case 'day':
					return __( 'Daily recurring total', 'digitalisimo-subscriptions' );
				case 'week':
					return __( 'Weekly recurring total', 'digitalisimo-subscriptions' );
				case 'year':
					return __( 'Yearly recurring total', 'digitalisimo-subscriptions' );
				default:
					return __( 'Monthly recurring total', 'digitalisimo-subscriptions' );
			}
		}
		/* translators: 1: number of periods, 2: billing period (months, years…). */
		return sprintf( __( 'Recurring total every %1$d %2$s', 'digitalisimo-subscriptions' ), interval, periodName( cart.billing_period, interval ) );
	}

	/** Total recurrente de un periodo, con el primer cobro y, si lo tiene, su duración. */
	function RecurringCart( props ) {
		var cart = props.cart;
		var totals = cart.totals || {};
		var currency = currencyOf( totals );
		var due = shortDate( cart.next_payment_date );
		var duration = length( cart.subscription_length, cart.billing_interval, cart.billing_period );
		/* translators: %s: date of the first renewal payment. */
		var when = due ? sprintf( __( 'First renewal: %s', 'digitalisimo-subscriptions' ), due ) : '';
		var lines = [];
		if ( parseInt( totals.total_shipping, 10 ) > 0 ) {
			/* translators: %s: amount. */
			lines.push( sprintf( __( 'Shipping: %s', 'digitalisimo-subscriptions' ), money( totals.total_shipping, currency ) ) );
		}
		if ( parseInt( totals.total_tax, 10 ) > 0 ) {
			/* translators: %s: amount. */
			lines.push( sprintf( __( 'Including %s in taxes', 'digitalisimo-subscriptions' ), money( totals.total_tax, currency ) ) );
		}
		return el(
			'div',
			{ className: 'wc-block-components-totals-item digitalisimo-subscriptions-recurring' },
			el( 'span', { className: 'wc-block-components-totals-item__label' }, recurringTitle( cart ) ),
			el( 'span', { className: 'wc-block-components-totals-item__value' }, money( totals.total_price, currency ) ),
			el(
				'div',
				{ className: 'wc-block-components-totals-item__description digitalisimo-subscriptions-recurring__details' },
				[ when, duration ].concat( lines ).filter( Boolean ).join( ' · ' )
			)
		);
	}

	/** Bajo el total: un total recurrente por periodo (lo que el servidor calculó para cada carrito recurrente). */
	function RecurringTotals( props ) {
		var extensions = ( props && props.cart && props.cart.extensions ) || {};
		var carts = extensions.subscriptions;
		if ( ! Array.isArray( carts ) || ! carts.length ) {
			return null;
		}
		return el(
			'div',
			{ className: 'digitalisimo-subscriptions-recurring-totals' },
			carts.map( function ( cart ) {
				return el( RecurringCart, { key: cart.key || cart.billing_period + cart.billing_interval, cart: cart } );
			} )
		);
	}

	if ( wp.plugins && wp.plugins.registerPlugin && checkout.ExperimentalOrderMeta ) {
		wp.plugins.registerPlugin( 'digitalisimo-subscriptions', {
			scope: 'woocommerce-checkout',
			render: function () {
				return el( checkout.ExperimentalOrderMeta, null, el( RecurringTotals, null ) );
			},
		} );
	}

	if ( checkout.registerCheckoutFilters ) {
		checkout.registerCheckoutFilters( 'digitalisimo-subscriptions', {
			totalLabel: function ( label, extensions ) {
				var carts = extensions && extensions.subscriptions;
				return Array.isArray( carts ) && carts.length ? __( 'Total due today', 'digitalisimo-subscriptions' ) : label;
			},
			subtotalPriceFormat: function ( format, extensions ) {
				return withPeriod( format, extensions && extensions.subscriptions, true );
			},
			saleBadgePriceFormat: function ( format, extensions ) {
				return withPeriod( format, extensions && extensions.subscriptions, false );
			},
			cartItemPrice: function ( format, extensions ) {
				var data = extensions && extensions.subscriptions;
				if ( data && parseInt( data.sign_up_fees, 10 ) > 0 ) {
					/* translators: %s: price to pay today. */
					return sprintf( __( '%s due today', 'digitalisimo-subscriptions' ), format );
				}
				return format;
			},
			itemName: function ( name, extensions ) {
				var data = extensions && extensions.subscriptions;
				if ( ! data ) {
					return name;
				}
				if ( data.is_resubscribe ) {
					/* translators: %s: product name. */
					return sprintf( __( '%s (resubscription)', 'digitalisimo-subscriptions' ), name );
				}
				var kinds = { upgraded: __( 'Upgrade', 'digitalisimo-subscriptions' ), downgraded: __( 'Downgrade', 'digitalisimo-subscriptions' ), crossgraded: __( 'Crossgrade', 'digitalisimo-subscriptions' ) };
				if ( data.switch_type && kinds[ data.switch_type ] ) {
					/* translators: 1: product name, 2: switch type (upgrade, downgrade, crossgrade). */
					return sprintf( __( '%1$s (%2$s)', 'digitalisimo-subscriptions' ), name, kinds[ data.switch_type ] );
				}
				return name;
			},
			coupons: function ( coupons ) {
				if ( ! Array.isArray( coupons ) || ! coupons.length || ! wp.data || ! wp.data.select ) {
					return coupons;
				}
				var store = wp.data.select( 'wc/store/cart' );
				var data = store && store.getCartData ? store.getCartData() : null;
				var hidden = data && data.extensions && data.extensions.subscriptions_cart_meta && data.extensions.subscriptions_cart_meta.hidden_coupon_codes;
				if ( ! Array.isArray( hidden ) || ! hidden.length ) {
					return coupons;
				}
				return coupons.filter( function ( coupon ) {
					return hidden.indexOf( coupon.code ) === -1;
				} );
			},
			placeOrderButtonLabel: function ( label ) {
				var data = settings.getSetting ? settings.getSetting( 'subscriptions_data', {} ) : {};
				return data && data.place_order_override ? data.place_order_override : label;
			},
		} );
	}

	// Para las pruebas (tests/subscriptions-blocks.mjs): las funciones puras, sin tocar la página.
	window.digitalisimoSubscriptionsBlocks = { frequency: frequency, length: length, withPeriod: withPeriod, recurringTitle: recurringTitle };
} )( window.wp, window.wc );
