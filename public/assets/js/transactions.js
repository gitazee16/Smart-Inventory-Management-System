/**
 * SMARTA — form transaksi stok multi-item.
 * Menambah/menghapus baris, memberi indeks ulang name="items[n][...]",
 * dan menampilkan stok terkini barang yang dipilih.
 */
(function () {
    'use strict';

    var form = document.querySelector('[data-transaction-form]');
    if (!form) {
        return;
    }

    var list = form.querySelector('[data-item-list]');
    var template = form.querySelector('[data-item-template]');
    var addButton = form.querySelector('[data-item-add]');
    var maxRows = 50;

    var rows = function () {
        return Array.prototype.slice.call(list.querySelectorAll('[data-item-row]'));
    };

    var reindex = function () {
        rows().forEach(function (row, index) {
            Array.prototype.slice.call(row.querySelectorAll('[name]')).forEach(function (input) {
                input.name = input.name.replace(/items\[\d+\]/, 'items[' + index + ']');
            });
        });
    };

    var refreshHint = function (row) {
        var select = row.querySelector('[data-item-product]');
        var hint = row.querySelector('[data-item-hint]');
        var qty = row.querySelector('[data-item-qty]');

        if (!select || !hint) {
            return;
        }

        var option = select.options[select.selectedIndex];
        var stock = option ? option.getAttribute('data-stock') : null;
        var unit = option ? option.getAttribute('data-unit') : '';

        if (!option || !option.value || stock === null) {
            hint.textContent = '';
            if (qty) {
                qty.removeAttribute('max');
            }
            return;
        }

        hint.textContent = 'Stok tersedia: ' + stock + ' ' + unit;
        if (qty) {
            qty.setAttribute('max', stock);
            qty.setAttribute('placeholder', 'Maks. ' + stock);
        }
    };

    var bind = function (row) {
        var select = row.querySelector('[data-item-product]');
        var remove = row.querySelector('[data-item-remove]');

        if (select) {
            select.addEventListener('change', function () {
                var option = select.options[select.selectedIndex];
                var qty = row.querySelector('[data-item-qty]');
                var cost = row.querySelector('[name^="items["][name$="[unit_cost]"]');

                // Harga satuan default dari harga beli barang (bila masih kosong).
                if (cost && cost.value === '' && option) {
                    cost.value = option.getAttribute('data-cost') || '';
                }

                refreshHint(row);
            });
        }

        if (remove) {
            remove.addEventListener('click', function () {
                if (rows().length <= 1) {
                    if (select) {
                        select.value = '';
                    }
                    var qty = row.querySelector('[data-item-qty]');
                    var cost = row.querySelector('[name$="[unit_cost]"]');
                    if (qty) {
                        qty.value = '';
                    }
                    if (cost) {
                        cost.value = '';
                    }
                    refreshHint(row);
                    return;
                }

                row.remove();
                reindex();
            });
        }

        refreshHint(row);
    };

    rows().forEach(bind);

    if (addButton && template) {
        addButton.addEventListener('click', function () {
            if (rows().length >= maxRows) {
                window.alert('Maksimal ' + maxRows + ' jenis barang per transaksi.');
                return;
            }

            var markup = template.innerHTML.replace(/__INDEX__/g, String(rows().length));
            var holder = document.createElement('div');
            holder.innerHTML = markup.trim();

            var row = holder.firstElementChild;
            if (!row) {
                return;
            }

            list.appendChild(row);
            bind(row);
            reindex();

            var firstField = row.querySelector('[data-item-product]');
            if (firstField) {
                firstField.focus();
            }
        });
    }
})();
