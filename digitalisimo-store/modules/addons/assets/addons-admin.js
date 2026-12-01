/**
 * Editor de complementos del escritorio (DIGITALÍSIMO Tienda): agregar, quitar y subir campos y opciones, y mostrar sólo
 * lo que aplica a cada tipo. Escrito por DIGITALÍSIMO, sin dependencias.
 */
(function () {
  'use strict';
  var counter = Date.now();

  function refresh(block) {
    var type = block.querySelector('[data-addon-type]').value;
    block.querySelectorAll('[data-for-types]').forEach(function (el) {
      var show = el.getAttribute('data-for-types').split(' ').indexOf(type) !== -1;
      el.hidden = !show;
      el.querySelectorAll('input, select').forEach(function (input) { input.disabled = !show; });
    });
  }

  function fromTemplate(template, i, j) {
    var html = template.innerHTML.replace(/__i__/g, i).replace(/__j__/g, j || '0');
    var box = document.createElement('div');
    box.innerHTML = html.trim();
    return box.firstElementChild;
  }

  function indexOf(block) {
    var input = block.querySelector('input[name$="[name]"]');
    var match = input && input.name.match(/^digitalisimo_addons\[([^\]]+)\]/);
    return match ? match[1] : String(counter++);
  }

  document.querySelectorAll('[data-digitalisimo-addons-editor]').forEach(function (editor) {
    var list = editor.querySelector('.digitalisimo-addons-list');
    var addonTemplate = editor.querySelector('template[data-addon-template]');
    var optionTemplate = editor.querySelector('template[data-option-template]');
    list.querySelectorAll('.digitalisimo-addon-block').forEach(refresh);

    editor.addEventListener('change', function (event) {
      if (event.target.matches('[data-addon-type]')) refresh(event.target.closest('.digitalisimo-addon-block'));
      if (event.target.matches('[data-visibility-toggle]')) {
        var hidden = event.target.closest('.digitalisimo-addon-option').querySelector('[data-visibility]');
        if (hidden) hidden.value = event.target.checked ? '0' : '1';
      }
    });
    editor.addEventListener('click', function (event) {
      var target = event.target;
      var block = target.closest('.digitalisimo-addon-block');
      if (target.matches('[data-add-addon]')) {
        var fresh = fromTemplate(addonTemplate, String(counter++));
        list.appendChild(fresh);
        refresh(fresh);
        fresh.querySelector('input[type="text"]').focus();
      } else if (target.matches('[data-remove-addon]') && block) {
        block.remove();
      } else if (target.matches('[data-move-up]') && block && block.previousElementSibling) {
        block.parentNode.insertBefore(block, block.previousElementSibling);
      } else if (target.matches('[data-add-option]') && block) {
        block.querySelector('.digitalisimo-addon-options').appendChild(fromTemplate(optionTemplate, indexOf(block), String(counter++)));
      } else if (target.matches('[data-remove-option]')) {
        target.closest('.digitalisimo-addon-option').remove();
      } else {
        return;
      }
      event.preventDefault();
    });
  });
})();
