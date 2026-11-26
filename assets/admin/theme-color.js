/**
 * Color token fields: swatch/picker left of text input, kept in sync.
 */
(function () {
  'use strict';

  function toHex6(raw) {
    if (!raw || typeof raw !== 'string') {
      return null;
    }
    var s = raw.trim();
    var m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(s);
    if (!m) {
      return null;
    }
    var h = m[1];
    if (h.length === 3) {
      h = h
        .split('')
        .map(function (c) {
          return c + c;
        })
        .join('');
    }
    return ('#' + h).toLowerCase();
  }

  function bindField(field) {
    var text = field.querySelector('[data-color-text]');
    var picker = field.querySelector('[data-color-picker]');
    var swatch = field.querySelector('[data-color-swatch]');
    if (!text) {
      return;
    }

    function paint(value) {
      var hex = toHex6(value);
      var css = (value || '').trim();
      if (swatch) {
        if (hex) {
          swatch.style.background = hex;
          swatch.classList.remove('is-empty');
        } else if (css !== '') {
          swatch.style.background = css;
          swatch.classList.toggle('is-empty', swatch.style.background === '');
        } else {
          swatch.style.background = '';
          swatch.classList.add('is-empty');
        }
      }
      if (picker && hex) {
        picker.value = hex;
      }
    }

    paint(text.value);

    text.addEventListener('input', function () {
      paint(text.value);
    });
    text.addEventListener('change', function () {
      paint(text.value);
    });

    if (picker) {
      picker.addEventListener('input', function () {
        text.value = picker.value;
        paint(picker.value);
        text.dispatchEvent(new Event('input', { bubbles: true }));
      });
    }

    if (swatch && picker) {
      swatch.addEventListener('click', function () {
        picker.click();
      });
    }
  }

  document.querySelectorAll('[data-theme-color]').forEach(bindField);
})();
