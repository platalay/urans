(function (window, $) {
    'use strict';

    const reorderedTables = new WeakSet();

    window.UransDataTables = {
        create: function (selector, options) {
            const $table = $(selector);
            if (!$table.length) {
                return $table.DataTable(options);
            }
            if ($.fn.dataTable.isDataTable($table[0])) {
                return $table.DataTable();
            }

            const table = $table[0];
            const count = table.tHead.rows[0].cells.length;
            const actions = table.getAttribute('data-actions-column');
            const internalId = table.getAttribute('data-internal-id-column');
            const originalIndices = Array.from({ length: count }, function (_, index) { return index; });
            function readIndex(value) {
                const index = Number(value);
                if (!Number.isInteger(index) || index < 0 || index >= count) {
                    throw new Error(table.id + ': invalid DataTables presentation column ' + value);
                }
                return index;
            }
            if (actions !== null) {
                const index = readIndex(actions);
                originalIndices.splice(index, 1);
                originalIndices.unshift(index);
            }
            function displayIndex(index) {
                return originalIndices.indexOf(index < 0 ? count + index : index);
            }

            const settings = $.extend({}, options);
            if (options.columns) {
                settings.columns = originalIndices.map(function (index) {
                    return $.extend({}, options.columns[index]);
                });
            } else {
                settings.columns = originalIndices.map(function () { return {}; });
            }
            if (internalId !== null) {
                settings.columns[displayIndex(readIndex(internalId))].visible = false;
            }
            if (options.order) {
                settings.order = options.order.map(function (order) {
                    return [displayIndex(order[0]), order[1]];
                });
            }
            if (options.columnDefs) {
                settings.columnDefs = options.columnDefs.map(function (definition) {
                    const mapped = $.extend({}, definition);
                    const targets = Array.isArray(definition.targets) ? definition.targets : [definition.targets];
                    mapped.targets = targets.map(function (target) {
                        return typeof target === 'number' ? displayIndex(target) : target;
                    });
                    return mapped;
                });
            }

            if (actions !== null && !reorderedTables.has(table)) {
                Array.from(table.rows).forEach(function (row) {
                    const cells = Array.from(row.cells);
                    if (cells.length !== count) {
                        throw new Error(table.id + ': inconsistent DataTables row column count');
                    }
                    originalIndices.forEach(function (index) { row.appendChild(cells[index]); });
                });
                // DataTables preserves this DOM order when destroyed and reinitialized.
                reorderedTables.add(table);
            }

            if (options.serverSide && actions !== null) {
                // Endpoints retain their original numeric column/sort contracts.
                $table.on('preXhr.dt.uransPresentation', function (event, config, request) {
                    const columns = request.columns.slice();
                    originalIndices.forEach(function (originalIndex, index) {
                        request.columns[originalIndex] = columns[index];
                    });
                    request.order.forEach(function (order) {
                        order.column = originalIndices[order.column];
                    });
                });
                $table.one('destroy.dt.uransPresentation', function () {
                    $table.off('.uransPresentation');
                });
            }
            return $table.DataTable(settings);
        }
    };
})(window, jQuery);
