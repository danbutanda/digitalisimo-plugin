// DIGITALÍSIMO Suscripciones · carrito y pago de bloques (assets/digitalisimo/blocks.js), JavaScript propio y legible en
// lugar del compilado del original: se carga en una máquina virtual con wp y wc simulados y se comprueban los filtros
// (periodo junto al precio, «Total a pagar hoy», cuota de alta, resuscripción y cambio de plan, cupones escondidos,
// texto del botón) y el total recurrente bajo el total del pedido, con los datos que da la Store API.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync('digitalisimo-store/modules/subscriptions/assets/digitalisimo/blocks.js', 'utf8');
assert.ok(!source.split('\n').some((line) => line.length > 400), 'blocks.js debe ser legible (sin líneas minificadas).');
assert.ok(!/woocommerce-subscriptions['"]/.test(source), 'blocks.js usa el dominio de texto propio.');

const filters = {};
const plugins = {};
const hidden = { value: [] };
const element = (type, props, ...children) => ({ type, props: props || {}, children: children.flat() });
const context = {
  window: {},
};
context.window.wp = {
  element: { createElement: element },
  i18n: {
    __: (text) => text,
    _n: (one, many, count) => (count === 1 ? one : many),
    sprintf: (format, ...args) => {
      let i = 0;
      return format.replace(/%(\d+\$)?([sd])/g, (_, pos) => String(pos ? args[parseInt(pos, 10) - 1] : args[i++]));
    },
  },
  plugins: { registerPlugin: (name, settings) => { plugins[name] = settings; } },
  data: { select: () => ({ getCartData: () => ({ extensions: { subscriptions_cart_meta: { hidden_coupon_codes: hidden.value } } }) }) },
};
context.window.wc = {
  blocksCheckout: { registerCheckoutFilters: (name, f) => { filters[name] = f; }, ExperimentalOrderMeta: 'OrderMeta' },
  wcSettings: { getSetting: (key) => (key === 'subscriptions_data' ? { place_order_override: 'Suscribirme' } : {}) },
  priceFormat: { getCurrencyFromPriceResponse: (t) => ({ code: t.currency_code }), formatPrice: (value, currency) => `${currency.code} ${(value / 100).toFixed(2)}` },
};
runInNewContext(source, context);

const f = filters['digitalisimo-subscriptions'];
assert.ok(f, 'Registra sus filtros con el nombre propio.');
assert.ok(plugins['digitalisimo-subscriptions'] && plugins['digitalisimo-subscriptions'].scope === 'woocommerce-checkout', 'Registra el total recurrente en el pago.');
const monthly = { billing_period: 'month', billing_interval: 1, subscription_length: 0, sign_up_fees: '0' };
assert.equal(f.subtotalPriceFormat('<price/>', { subscriptions: monthly }), '<price/> / month');
assert.equal(f.subtotalPriceFormat('<price/>', { subscriptions: { billing_period: 'month', billing_interval: 3, subscription_length: 12 } }), '<price/> every 3 months for 12 months');
assert.equal(f.subtotalPriceFormat('<price/>', { subscriptions: { billing_period: 'year', billing_interval: 1, subscription_length: 1 } }), '<price/> / year', 'Un solo cobro no repite la duración.');
assert.equal(f.subtotalPriceFormat('<price/>', {}), '<price/>', 'Un producto normal no cambia.');
assert.equal(f.saleBadgePriceFormat('<price/>', { subscriptions: { billing_period: 'week', billing_interval: 2, subscription_length: 8 } }), '<price/> every 2 weeks');
assert.equal(f.totalLabel('Total', { subscriptions: [monthly] }), 'Total due today');
assert.equal(f.totalLabel('Total', { subscriptions: [] }), 'Total');
assert.equal(f.cartItemPrice('<price/>', { subscriptions: { ...monthly, sign_up_fees: '5000' } }), '<price/> due today');
assert.equal(f.cartItemPrice('<price/>', { subscriptions: monthly }), '<price/>');
assert.equal(f.itemName('Plan', { subscriptions: { is_resubscribe: true } }), 'Plan (resubscription)');
assert.equal(f.itemName('Plan', { subscriptions: { switch_type: 'upgraded' } }), 'Plan (Upgrade)');
hidden.value = ['renueva10'];
assert.deepEqual(f.coupons([{ code: 'renueva10' }, { code: 'hoy' }]).map((c) => c.code), ['hoy'], 'Esconde los cupones sólo de renovación.');
assert.equal(f.placeOrderButtonLabel('Pagar'), 'Suscribirme');

// El total recurrente: un renglón por carrito recurrente con su total, el primer cobro y los impuestos.
const tree = plugins['digitalisimo-subscriptions'].render();
assert.equal(tree.type, 'OrderMeta');
const Totals = tree.children[0].type;
assert.equal(Totals({ cart: { extensions: {} } }), null, 'Sin suscripciones no pinta nada.');
const rendered = Totals({ cart: { extensions: { subscriptions: [{ key: 'm', billing_period: 'month', billing_interval: 1, next_payment_date: '2027-01-15 00:00:00', totals: { currency_code: 'MXN', total_price: '11600', total_tax: '1600', total_shipping: '0' } }] } } });
const row = rendered.children[0];
const Row = row.type;
const html = JSON.stringify(Row(row.props));
assert.ok(html.includes('Monthly recurring total') && html.includes('MXN 116.00') && html.includes('MXN 16.00') && html.includes('2027'), `El total recurrente lleva título, total, impuestos y fecha: ${html}`);
console.log('Pago de bloques: JavaScript propio, filtros de periodo, total de hoy, cuota de alta, cupones, botón y total recurrente.');
