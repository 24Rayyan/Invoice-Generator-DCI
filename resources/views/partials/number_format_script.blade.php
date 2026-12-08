{{--
    Format angka global: setiap <input type="number"> otomatis tampil dengan pemisah ribuan
    (1.234.567,5) saat diketik. Nilai yang dikirim ke server tetap angka murni (1234567.5).

    - Tambahkan data-no-format pada input yang tidak perlu dipisah (mis. persen, tanggal bulan).
    - Skrip lain membaca nilainya lewat ErpNum.parse(input.value), bukan parseFloat().
    - Titik pada keyboard (numpad) dibaca sebagai koma desimal.
--}}
<script>
(function () {
    'use strict';

    var NUM_CHARS = /[\d,]/g;

    function group(intPart) {
        return intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    // Teks yang sedang diketik -> tampilan berformat.
    function formatTyped(text) {
        var cleaned = String(text).replace(/[^\d,]/g, '');
        var commaAt = cleaned.indexOf(',');
        var intRaw = commaAt === -1 ? cleaned : cleaned.slice(0, commaAt);
        var int = intRaw.replace(/^0+(?=\d)/, '');
        if (commaAt === -1) return group(int);
        return group(int === '' ? '0' : int) + ',' + cleaned.slice(commaAt + 1).replace(/,/g, '');
    }

    // Angka dari server / kode ("156424750.00") -> tampilan berformat.
    function format(value) {
        if (value === null || value === undefined || value === '') return '';
        var str = String(value).trim();
        if (!/^\d*\.?\d+$/.test(str) && !/^\d+\.$/.test(str)) return formatTyped(str);
        var parts = str.split('.');
        var decimals = (parts[1] || '').replace(/0+$/, '');
        return group(parts[0].replace(/^0+(?=\d)/, '') || '0') + (decimals ? ',' + decimals : '');
    }

    // Tampilan berformat -> string angka murni ("1234.5"); kosong jika tidak valid.
    function raw(text) {
        var s = String(text === null || text === undefined ? '' : text).trim();
        if (s === '') return '';
        if (s.indexOf(',') !== -1) {
            s = s.replace(/\./g, '').replace(',', '.');
        } else if (/^\d{1,3}(\.\d{3})+$/.test(s)) {
            s = s.replace(/\./g, '');
        }
        return /^\d*\.?\d+$|^\d+\.$/.test(s) ? s.replace(/\.$/, '') : '';
    }

    function parse(text) {
        var r = raw(text);
        return r === '' ? NaN : parseFloat(r);
    }

    function validate(el) {
        var value = parse(el.value);
        var message = '';
        if (!isNaN(value)) {
            var min = parseFloat(el.getAttribute('min'));
            var max = parseFloat(el.getAttribute('max'));
            if (!isNaN(min) && value < min) message = 'Nilai minimal ' + format(String(min)) + '.';
            else if (!isNaN(max) && value > max) message = 'Nilai maksimal ' + format(String(max)) + '.';
        }
        el.setCustomValidity(message);
    }

    function init(el) {
        if (el.dataset.numfmt || el.hasAttribute('data-no-format')) return;
        el.dataset.numfmt = '1';
        el.type = 'text';
        el.setAttribute('inputmode', 'decimal');
        el.setAttribute('autocomplete', 'off');
        el.value = format(el.value);
        validate(el);
    }

    function initAll(root) {
        if (root.matches && root.matches('input[type="number"]')) init(root);
        if (root.querySelectorAll) root.querySelectorAll('input[type="number"]').forEach(init);
    }

    document.addEventListener('input', function (event) {
        var el = event.target;
        if (!el.dataset || !el.dataset.numfmt) return;

        var text = el.value;
        var pos = el.selectionStart === null ? text.length : el.selectionStart;

        // Titik dari keyboard dianggap koma desimal bila belum ada koma.
        if (event.data === '.' && pos > 0) {
            var without = text.slice(0, pos - 1) + text.slice(pos);
            if (without.indexOf(',') === -1) text = text.slice(0, pos - 1) + ',' + text.slice(pos);
        }

        var significantBefore = (text.slice(0, pos).match(NUM_CHARS) || []).length;
        var formatted = formatTyped(text);
        if (formatted !== el.value) el.value = formatted;

        var seen = 0;
        var newPos = 0;
        while (newPos < formatted.length && seen < significantBefore) {
            if (/[\d,]/.test(formatted.charAt(newPos))) seen++;
            newPos++;
        }
        try { el.setSelectionRange(newPos, newPos); } catch (e) { /* abaikan */ }
        validate(el);
    }, true);

    // Saat dikirim, ubah kembali ke angka murni agar server menerima 1234.5, lalu tampilkan lagi.
    function rawify(form) {
        var fields = form.querySelectorAll('input[data-numfmt]');
        fields.forEach(function (el) {
            el.dataset.display = el.value;
            el.value = raw(el.value);
        });
        setTimeout(function () {
            fields.forEach(function (el) {
                if (el.dataset.display !== undefined) {
                    el.value = el.dataset.display;
                    delete el.dataset.display;
                }
            });
        }, 0);
    }

    document.addEventListener('submit', function (event) {
        if (event.target && event.target.querySelectorAll) rawify(event.target);
    }, true);

    var nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
        rawify(this);
        return nativeSubmit.call(this);
    };

    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        document.querySelectorAll('input[data-numfmt]').forEach(function (el) {
            el.value = format(raw(el.value));
        });
    });

    new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
            mutation.addedNodes.forEach(function (node) {
                if (node.nodeType === 1) initAll(node);
            });
        });
    }).observe(document.documentElement, { childList: true, subtree: true });

    window.ErpNum = { format: format, parse: parse, raw: raw, init: initAll };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initAll(document); });
    } else {
        initAll(document);
    }
})();
</script>
