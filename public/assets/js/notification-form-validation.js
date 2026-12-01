(function () {
    'use strict';

    function validDate(value) {
        if (!/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/.test(value)) {
            return false;
        }
        const date = new Date(value + 'T00:00:00Z');
        return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
    }

    function validWeight(value) {
        const number = Number(value);
        const parts = value.match(/^[+-]?([0-9]*)(?:\.([0-9]*))?(?:[eE]([+-]?[0-9]+))?$/);
        if (value === '' || !parts || !/[0-9]/.test(parts[1] + (parts[2] || ''))
            || !Number.isFinite(number) || number < 0 || number > 9999999999.99) {
            return false;
        }
        const digits = (parts[1] + (parts[2] || '')).replace(/^0+/, '');
        const trailingZeros = digits.length - digits.replace(/0+$/, '').length;
        return digits === '' || (parts[2] || '').length - Number(parts[3] || 0) - trailingZeros <= 2;
    }

    function attach(form, config) {
        if (!form) {
            return;
        }
        const messages = config.messages;
        const encoder = new TextEncoder();
        const field = function (name) { return form.elements.namedItem(name); };
        const value = function (name) { return field(name).value.trim(); };
        const message = function (key, row) { return messages[key].replace('%d', String(row)); };

        function reveal(input) {
            let parent = input.parentElement;
            while (parent && parent !== form) {
                parent.classList.remove('is-collapsed');
                parent = parent.parentElement;
            }
        }

        function validate() {
            Array.from(form.elements).forEach(function (element) {
                if (element.setCustomValidity) {
                    element.setCustomValidity('');
                }
            });
            form.querySelectorAll('textarea[name$="[remark]"], textarea[name="remark"]').forEach(function (input) {
                if (encoder.encode(input.value.trim()).length > 65535) {
                    const row = input.name.match(/\[([0-9]+)\]/);
                    input.setCustomValidity(config.type === 'weight'
                        ? messages.remark_too_long : message('remark_too_long', row ? Number(row[1]) + 1 : 1));
                }
            });
            if (config.type === 'weight') {
                ['importer', 'assessor'].forEach(function (type) {
                    const input = field('pending_' + type);
                    if (input.value.trim() !== '') {
                        input.setCustomValidity(messages['pending_' + type]);
                    } else if (!form.querySelector('input[name="' + (type === 'importer' ? 'importer_person_ids[]' : 'assessor_user_ids[]') + '"]')) {
                        input.setCustomValidity(messages[type + '_required']);
                    }
                });
                const date = field('assessment_date');
                if (date.value === '') {
                    date.setCustomValidity(messages.assessment_date_required);
                } else if (!validDate(date.value)) {
                    date.setCustomValidity(messages.assessment_date_invalid);
                }
                ['cc_weight_kg', 'estimated_weight_kg'].forEach(function (name) {
                    if (!validWeight(value(name))) {
                        field(name).setCustomValidity(messages[name === 'cc_weight_kg' ? 'cc_weight_invalid' : 'estimated_weight_invalid']);
                    }
                });
                if (validWeight(value('cc_weight_kg')) && validWeight(value('estimated_weight_kg'))) {
                    const cc = Number(value('cc_weight_kg'));
                    const estimated = Number(value('estimated_weight_kg'));
                    const excess = estimated - cc;
                    const percent = estimated > 0 ? (excess / estimated) * 100 : 0;
                    if (!Number.isFinite(percent) || Math.abs(percent) > 999999.9999 || Math.abs(excess) > 9999999999.99) {
                        field('estimated_weight_kg').setCustomValidity(messages.calculated_weight_out_of_range);
                    }
                }
            } else {
                const arrivalFields = form.querySelectorAll('input[name="arrival_date"], input[name$="[arrival_date]"]');
                arrivalFields.forEach(function (input, index) {
                    const prefix = input.name === 'arrival_date' ? '' : input.name.slice(0, -14);
                    const name = function (key) { return prefix ? prefix + '[' + key + ']' : key; };
                    const row = index + 1;
                    const port = field(name('port_id'));
                    const hasValues = ['port_id', 'arrival_date', 'arrival_time', 'unloading_date', 'unloading_time', 'remark']
                        .some(function (key) { return value(name(key)) !== ''; });
                    if (hasValues && port.value === '') {
                        port.setCustomValidity(message('port_row_requires_port', row));
                    }
                    ['arrival', 'unloading'].forEach(function (event) {
                        const date = field(name(event + '_date'));
                        const time = field(name(event + '_time'));
                        date.min = '1000-01-01';
                        date.max = '9999-12-31';
                        if (date.validity.badInput || (date.value !== '' && !validDate(date.value))) {
                            date.setCustomValidity(message(event + '_date_invalid', row));
                        }
                        if (time.value !== '' && !/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/.test(time.value)) {
                            time.setCustomValidity(message(event + '_time_invalid', row));
                        }
                        if (time.value !== '' && date.value === '') {
                            time.setCustomValidity(message(event + '_time_requires_date', row));
                        }
                    });
                    const arrival = value(name('arrival_date'));
                    const unloading = value(name('unloading_date'));
                    if (validDate(arrival) && validDate(unloading)) {
                        const arrivalTime = (value(name('arrival_time')) || '00:00:00').padEnd(8, ':00');
                        const unloadingTime = (value(name('unloading_time')) || '00:00:00').padEnd(8, ':00');
                        if (unloading + ' ' + unloadingTime < arrival + ' ' + arrivalTime) {
                            field(name('unloading_date')).setCustomValidity(message('unloading_before_arrival_datetime', row));
                        }
                    }
                });
                const order = field('port_order');
                if (order && (!/^[0-9]+$/.test(order.value) || Number(order.value) < 1 || Number(order.value) > 2147483647)) {
                    order.setCustomValidity(messages.port_order_invalid);
                }
                const ports = Array.from(form.querySelectorAll('select[name$="[port_id]"]'));
                if (ports.length > 0 && ports.every(function (input) { return input.value === ''; })
                    && !ports[0].validity.customError) {
                    ports[0].setCustomValidity(messages.at_least_one_port_required);
                }
                form.querySelectorAll('input[name$="[full_name]"]').forEach(function (input, index) {
                    const select = field(input.name.replace('[full_name]', '[person_id]'));
                    const entered = input.value.trim().toLocaleLowerCase();
                    const selected = select.value ? select.selectedOptions[0].textContent.trim().toLocaleLowerCase() : '';
                    const matches = Array.from(select.options).filter(function (option) {
                        return option.value !== '' && option.textContent.trim().toLocaleLowerCase() === entered;
                    });
                    if (Array.from(input.value).length > 255) {
                        input.setCustomValidity(message('importer_name_too_long', index + 1));
                    } else if (entered !== '' && selected !== '' && selected !== entered) {
                        input.setCustomValidity(message('importer_name_mismatch', index + 1));
                    } else if (entered !== '' && selected === '' && matches.length !== 1) {
                        input.setCustomValidity(message('importer_not_found', index + 1));
                    } else if (entered === '' && selected === ''
                        && value(input.name.replace('[full_name]', '[remark]')) !== '') {
                        select.setCustomValidity(message('importer_row_requires_person', index + 1));
                    }
                });
            }
        }

        form.addEventListener('input', validate);
        form.addEventListener('change', validate);
        form.addEventListener('invalid', function (event) { reveal(event.target); }, true);
        form.addEventListener('submit', function (event) {
            validate();
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopImmediatePropagation();
                const invalid = form.querySelector(':invalid');
                if (invalid) {
                    reveal(invalid);
                    invalid.reportValidity();
                }
            }
        }, true);
    }

    window.NotificationFormValidation = { attach: attach };
}());
