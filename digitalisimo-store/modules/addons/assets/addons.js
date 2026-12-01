/**
 * Total en vivo de los complementos en la ficha del producto (DIGITALÍSIMO Tienda). Escrito por DIGITALÍSIMO, sin
 * dependencias. Sólo muestra: el precio que cuenta lo calcula la tienda al agregar al carrito.
 */
(function () {
  'use strict';

  function format(box, amount) {
    var decimals = parseInt(box.getAttribute('data-decimals'), 10) || 0;
    var fixed = Math.abs(amount).toFixed(decimals).split('.');
    var whole = fixed[0].replace(/\B(?=(\d{3})+(?!\d))/g, box.getAttribute('data-thousand') || ',');
    var text = (box.getAttribute('data-symbol') || '$') + whole + (decimals ? (box.getAttribute('data-decimal') || '.') + fixed[1] : '');
    return (amount < 0 ? '-' : '') + text;
  }

  function priceOf(amount, type, base, quantity) {
    amount = parseFloat(amount) || 0;
    if (type === 'percentage_based') return base * amount / 100 * quantity;
    if (type === 'flat_fee') return amount;
    return amount * quantity;
  }

  function update(box) {
    var form = box.closest('form');
    var qtyInput = form ? form.querySelector('input[name="quantity"]') : null;
    var quantity = Math.max(1, parseInt(qtyInput && qtyInput.value, 10) || 1);
    var base = parseFloat(box.getAttribute('data-base')) || 0;
    var extra = 0;
    box.querySelectorAll('.digitalisimo-addon').forEach(function (field) {
      var type = field.getAttribute('data-type');
      if (type === 'multiple_choice' || type === 'checkbox') {
        field.querySelectorAll('option:checked, input:checked').forEach(function (choice) {
          if (choice.value !== '') extra += priceOf(choice.getAttribute('data-price'), choice.getAttribute('data-price-type'), base, quantity);
        });
        return;
      }
      var input = field.querySelector('input, textarea');
      if (!input || !input.value) return;
      if (type === 'custom_price') { extra += (parseFloat(input.value) || 0) * quantity; return; }
      var price = field.getAttribute('data-price');
      // Cantidad: su precio por cada unidad que escribe el cliente, cobrado según su forma (por pieza, una vez o porcentaje).
      if (type === 'input_multiplier') price = (parseFloat(price) || 0) * (parseInt(input.value, 10) || 0);
      extra += priceOf(price, field.getAttribute('data-price-type'), base, quantity);
    });
    box.querySelector('.digitalisimo-addons-extra').textContent = format(box, extra);
    box.querySelector('.digitalisimo-addons-total').textContent = format(box, Math.max(0, base * quantity + extra));
  }

  document.querySelectorAll('[data-digitalisimo-addons]').forEach(function (box) {
    var form = box.closest('form') || box;
    var initial = box.getAttribute('data-base');
    form.addEventListener('change', function () { update(box); });
    form.addEventListener('input', function () { update(box); });
    // Producto variable: el precio base es el de la variación elegida (WooCommerce avisa con sus eventos de jQuery).
    if (window.jQuery) {
      window.jQuery(form).on('found_variation', function (event, variation) {
        if (variation && variation.display_price !== undefined) box.setAttribute('data-base', variation.display_price);
        update(box);
      }).on('reset_data', function () { box.setAttribute('data-base', initial); update(box); });
    }
    update(box);
  });
})();
