(function () {
    var instances = [];

    function normalize(text) {
        return (text || '').trim().toLowerCase();
    }

    function getLabelText(select) {
        if (!select.id) {
            return 'options';
        }

        var label = document.querySelector('label[for="' + select.id + '"]');
        if (!label) {
            return 'options';
        }

        return label.textContent.replace('*', '').trim() || 'options';
    }

    function cloneOptionData(option) {
        return {
            value: option.value,
            text: option.text,
            disabled: option.disabled
        };
    }

    function getPlaceholder(select, options) {
        var emptyOption = options.find(function (option) {
            return option.value === '';
        });

        if (emptyOption && emptyOption.text) {
            return emptyOption.text;
        }

        return select.dataset.searchPlaceholder || ('Select ' + getLabelText(select).toLowerCase());
    }

    function getSelectedOption(instance) {
        return instance.options.find(function (option) {
            return option.value === instance.select.value;
        }) || null;
    }

    function getDisplayText(instance) {
        var selectedOption = getSelectedOption(instance);
        return selectedOption && selectedOption.value !== '' ? selectedOption.text : '';
    }

    function getFilteredOptions(instance) {
        var query = normalize(instance.input.value);

        return instance.options.filter(function (option) {
            if (option.disabled) {
                return false;
            }

            if (!query) {
                return true;
            }

            if (option.value === '') {
                return false;
            }

            return option.text.toLowerCase().includes(query);
        });
    }

    function validateSelection(instance) {
        if (!instance.required) {
            instance.input.setCustomValidity('');
            return;
        }

        if (instance.select.value) {
            instance.input.setCustomValidity('');
            return;
        }

        if (normalize(instance.input.value)) {
            instance.input.setCustomValidity('Please choose an option from the list.');
            return;
        }

        instance.input.setCustomValidity('Please select an option.');
    }

    function syncInputWithSelection(instance) {
        instance.input.value = getDisplayText(instance);
        instance.input.placeholder = instance.placeholder;
        validateSelection(instance);
    }

    function dispatchNativeChange(select) {
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function renderDropdown(instance) {
        instance.filteredOptions = getFilteredOptions(instance);

        if (instance.activeIndex >= instance.filteredOptions.length) {
            instance.activeIndex = instance.filteredOptions.length - 1;
        }

        instance.dropdown.innerHTML = '';

        if (!instance.filteredOptions.length) {
            var emptyState = document.createElement('div');
            emptyState.className = 'searchable-select-empty';
            emptyState.textContent = 'No matching options';
            instance.dropdown.appendChild(emptyState);
            return;
        }

        instance.filteredOptions.forEach(function (optionData, index) {
            var option = document.createElement('button');
            option.type = 'button';
            option.className = 'searchable-select-option';
            option.textContent = optionData.text;
            option.dataset.value = optionData.value;

            if (index === instance.activeIndex) {
                option.classList.add('is-active');
            }

            option.addEventListener('mousedown', function (event) {
                event.preventDefault();
            });

            option.addEventListener('click', function () {
                selectOption(instance, optionData);
            });

            instance.dropdown.appendChild(option);
        });
    }

    function openDropdown(instance) {
        if (instance.isOpen || instance.input.disabled) {
            return;
        }

        instance.isOpen = true;
        instance.wrapper.classList.add('is-open');
        instance.input.setAttribute('aria-expanded', 'true');
        instance.dropdown.hidden = false;
        instance.activeIndex = -1;
        renderDropdown(instance);
    }

    function closeDropdown(instance) {
        instance.isOpen = false;
        instance.wrapper.classList.remove('is-open');
        instance.input.setAttribute('aria-expanded', 'false');
        instance.dropdown.hidden = true;
        instance.activeIndex = -1;
    }

    function selectOption(instance, optionData) {
        var previousValue = instance.select.value;

        instance.select.value = optionData.value;
        syncInputWithSelection(instance);
        closeDropdown(instance);

        if (previousValue !== instance.select.value) {
            dispatchNativeChange(instance.select);
        }
    }

    function findExactMatch(instance, value) {
        var query = normalize(value);

        if (!query) {
            return null;
        }

        return instance.options.find(function (option) {
            return !option.disabled && option.value !== '' && normalize(option.text) === query;
        }) || null;
    }

    function handleInput(instance) {
        if (!instance.isOpen) {
            openDropdown(instance);
        }

        var exactMatch = findExactMatch(instance, instance.input.value);

        if (exactMatch) {
            instance.select.value = exactMatch.value;
        } else {
            instance.select.value = '';
        }

        instance.activeIndex = 0;
        renderDropdown(instance);
        validateSelection(instance);
    }

    function commitInput(instance) {
        var exactMatch = findExactMatch(instance, instance.input.value);

        if (exactMatch) {
            selectOption(instance, exactMatch);
            return;
        }

        syncInputWithSelection(instance);
        closeDropdown(instance);
    }

    function prepareBrowseMode(instance) {
        var selectedText = normalize(getDisplayText(instance));
        var currentText = normalize(instance.input.value);

        if (selectedText && currentText === selectedText) {
            instance.input.value = '';
        }
    }

    function moveActiveOption(instance, step) {
        if (!instance.isOpen) {
            openDropdown(instance);
        }

        if (!instance.filteredOptions.length) {
            return;
        }

        if (instance.activeIndex < 0) {
            instance.activeIndex = step > 0 ? 0 : instance.filteredOptions.length - 1;
        } else {
            instance.activeIndex += step;

            if (instance.activeIndex < 0) {
                instance.activeIndex = instance.filteredOptions.length - 1;
            }

            if (instance.activeIndex >= instance.filteredOptions.length) {
                instance.activeIndex = 0;
            }
        }

        renderDropdown(instance);

        var activeOption = instance.dropdown.querySelector('.searchable-select-option.is-active');
        if (activeOption) {
            activeOption.scrollIntoView({ block: 'nearest' });
        }
    }

    function focusInput(instance) {
        instance.input.focus();

        window.setTimeout(function () {
            if (document.activeElement === instance.input && instance.input.value) {
                instance.input.select();
            }
        }, 0);
    }

    function enhanceSelect(select) {
        if (select.dataset.searchEnhanced === 'true' || select.multiple) {
            return;
        }

        select.dataset.searchEnhanced = 'true';

        var options = Array.from(select.options).map(cloneOptionData);
        var wrapper = document.createElement('div');
        wrapper.className = 'searchable-select';

        var input = document.createElement('input');
        input.type = 'text';
        input.className = 'searchable-select-control';
        input.autocomplete = 'off';
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');

        var toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'searchable-select-toggle';
        toggle.setAttribute('aria-label', 'Toggle ' + getLabelText(select).toLowerCase() + ' options');

        var dropdown = document.createElement('div');
        dropdown.className = 'searchable-select-dropdown';
        dropdown.hidden = true;

        select.parentNode.insertBefore(wrapper, select);
        wrapper.appendChild(input);
        wrapper.appendChild(toggle);
        wrapper.appendChild(dropdown);
        wrapper.appendChild(select);

        select.classList.add('searchable-select-native');
        select.tabIndex = -1;

        var label = select.id ? document.querySelector('label[for="' + select.id + '"]') : null;
        var wasRequired = select.required;
        if (wasRequired) {
            input.required = true;
            select.removeAttribute('required');
        }

        var instance = {
            select: select,
            input: input,
            toggle: toggle,
            dropdown: dropdown,
            wrapper: wrapper,
            label: label,
            options: options,
            filteredOptions: [],
            activeIndex: -1,
            isOpen: false,
            required: wasRequired,
            placeholder: getPlaceholder(select, options)
        };

        syncInputWithSelection(instance);
        instances.push(instance);

        if (select.disabled) {
            input.disabled = true;
            toggle.disabled = true;
        }

        if (label) {
            label.addEventListener('click', function (event) {
                event.preventDefault();
                focusInput(instance);
                prepareBrowseMode(instance);
                openDropdown(instance);
            });
        }

        input.addEventListener('focus', function () {
            focusInput(instance);
            prepareBrowseMode(instance);
            openDropdown(instance);
        });

        input.addEventListener('click', function () {
            prepareBrowseMode(instance);
            openDropdown(instance);
        });

        input.addEventListener('input', function () {
            handleInput(instance);
        });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                moveActiveOption(instance, 1);
                return;
            }

            if (event.key === 'ArrowUp') {
                event.preventDefault();
                moveActiveOption(instance, -1);
                return;
            }

            if (event.key === 'Enter') {
                if (!instance.isOpen) {
                    return;
                }

                event.preventDefault();

                if (instance.activeIndex >= 0 && instance.filteredOptions[instance.activeIndex]) {
                    selectOption(instance, instance.filteredOptions[instance.activeIndex]);
                    return;
                }

                if (instance.filteredOptions.length === 1) {
                    selectOption(instance, instance.filteredOptions[0]);
                    return;
                }

                commitInput(instance);
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                syncInputWithSelection(instance);
                closeDropdown(instance);
            }
        });

        input.addEventListener('blur', function () {
            window.setTimeout(function () {
                if (document.activeElement && instance.wrapper.contains(document.activeElement)) {
                    return;
                }

                commitInput(instance);
            }, 150);
        });

        toggle.addEventListener('click', function () {
            if (instance.isOpen) {
                syncInputWithSelection(instance);
                closeDropdown(instance);
                return;
            }

            focusInput(instance);
            prepareBrowseMode(instance);
            openDropdown(instance);
        });

        select.addEventListener('change', function () {
            syncInputWithSelection(instance);

            if (instance.isOpen) {
                renderDropdown(instance);
            }
        });
    }

    function initSearchableSelects(root) {
        var scope = root || document;
        scope.querySelectorAll('select[data-searchable]').forEach(enhanceSelect);
    }

    document.addEventListener('click', function (event) {
        instances.forEach(function (instance) {
            if (!instance.wrapper.contains(event.target)) {
                syncInputWithSelection(instance);
                closeDropdown(instance);
            }
        });
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initSearchableSelects(document);
        });
    } else {
        initSearchableSelects(document);
    }

    window.initSearchableSelects = initSearchableSelects;
})();
