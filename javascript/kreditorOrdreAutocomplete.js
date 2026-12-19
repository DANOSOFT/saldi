
(function () {
    'use strict';

    const CONFIG = {
        minSearchLength: 1,
        // SST-814 The customer field (type=kreditor here) searches adresser with
        // ILIKE '%term%'. A trigram index cannot match fewer than three characters, so a
        // shorter term is a full table scan no matter how the table is indexed - measured
        // at 70-176 ms per keystroke on 200k rows, against 1-20 ms from three characters
        // up. Three is therefore both where the index starts working and where the result
        // list is short enough to be worth showing.
        minAccountSearchLength: 3,
        debounceDelay: 200,
        maxResults: 50
    };

    // SST-814 Only the item field used to have a minimum, so the account field searched on
    // every keystroke - and on an empty field, which asked adresser for the first 50 of
    // every creditor on the books.
    function minLengthFor(type) {
        // customer searches adresser. This form waits for three characters, from which a
        // trigram index matches anywhere in the name (accountSearch.php itself matches two
        // characters only against the start, SD-890).
        if (type === 'customer') return CONFIG.minAccountSearchLength;
        // item had its own one-character minimum before this ticket; it keeps it.
        if (type === 'item') return CONFIG.minSearchLength;
        // Everything else - currency, project, employee - queries a small table and listed
        // its options when the field was focused empty. Review of #691 caught that sending
        // these through the customer gate silently took that away, which was never the
        // intent of the ticket: only the adresser lookup was supposed to change.
        return 0;
    }

    let activeDropdown = null;
    let activeInput = null;
    let debounceTimer = null;
    // Bumped on every keystroke, including one that the length gate refuses. A response
    // that comes back carrying an older number is for a value the field no longer holds,
    // so it is dropped rather than painted over the current state.
    let searchSeq = 0;
    let dropdownContainer = null;
    let selectionMade = false;

    function getDropdownContainer() {
        if (!dropdownContainer) {
            dropdownContainer = document.createElement('div');
            dropdownContainer.id = 'kreditor-ordre-autocomplete-container';
            document.body.appendChild(dropdownContainer);
        }
        return dropdownContainer;
    }

    function initKreditorOrdreAutocomplete() {
        // Item fields
        document.querySelectorAll('input[name="vare0"], input[name="beskrivelse0"]').forEach(input => {
            if (!input.autocompleteInitialized) {
                setupAutocomplete(input, 'item');
                input.autocompleteInitialized = true;
            }
        });

        // Lev. varenr field
        document.querySelectorAll('input[name="lev_varenr0"]').forEach(input => {
            if (!input.autocompleteInitialized) {
                setupAutocomplete(input, 'lev_item');
                input.autocompleteInitialized = true;
            }
        });

        // Creditor account fields
        document.querySelectorAll('input[name="kontonr"], input[name="newAccountNo"]').forEach(input => {
            if (!input.autocompleteInitialized) {
                setupAutocomplete(input, 'customer');
                input.autocompleteInitialized = true;
            }
        });

        // Currency fields
        document.querySelectorAll('input[name="valuta"]').forEach(input => {
            if (!input.autocompleteInitialized) {
                setupAutocomplete(input, 'currency');
                input.autocompleteInitialized = true;
            }
        });

        // Employee fields
        document.querySelectorAll('input[name="ref"]').forEach(input => {
            if (!input.autocompleteInitialized) {
                setupAutocomplete(input, 'employee');
                input.autocompleteInitialized = true;
            }
        });

        // Project fields
        document.querySelectorAll('input[name^="projekt"]').forEach(input => {
            if (!input.autocompleteInitialized) {
                setupAutocomplete(input, 'project');
                input.autocompleteInitialized = true;
            }
        });

        document.addEventListener('mousedown', function (e) {
            if (activeDropdown) {
                if (activeDropdown.contains(e.target)) return;
                if (activeInput && (e.target === activeInput || activeInput.contains(e.target))) return;
                closeDropdown();
            }
        });
    }

    function setupAutocomplete(input, type) {
        const dropdown = document.createElement('div');
        dropdown.className = 'ordre-autocomplete-dropdown';
        dropdown.style.display = 'none';
        getDropdownContainer().appendChild(dropdown);

        input.autocompleteType = type;
        input.autocompleteDropdown = dropdown;

        input.addEventListener('input', function () {
            if (selectionMade) return;
            handleInput(this);
        });

        input.addEventListener('focus', function () {
            if (selectionMade) return;
            // handleInput() is the single length gate now, so focusing an empty field no
            // longer starts a search of its own.
            handleInput(this);
        });

        input.addEventListener('keydown', function (e) {
            if (!activeDropdown || activeInput !== this) return;

            const items = activeDropdown.querySelectorAll('.autocomplete-item');
            const selected = activeDropdown.querySelector('.autocomplete-item.selected');
            let selectedIndex = Array.from(items).indexOf(selected);

            switch (e.key) {
                case 'ArrowDown':
                    e.preventDefault();
                    if (selectedIndex < items.length - 1) {
                        selectItemByIndex(items, selectedIndex + 1);
                    } else if (selectedIndex === -1 && items.length > 0) {
                        selectItemByIndex(items, 0);
                    }
                    break;
                case 'ArrowUp':
                    e.preventDefault();
                    if (selectedIndex > 0) {
                        selectItemByIndex(items, selectedIndex - 1);
                    }
                    break;
                case 'Enter':
                    if (selected) {
                        e.preventDefault();
                        handleSelection(this, selected);
                    }
                    break;
                case 'Escape':
                    e.preventDefault();
                    closeDropdown();
                    break;
            }
        });
    }

    function handleInput(input) {
        clearTimeout(debounceTimer);
        searchSeq++;
        const value = input.value.trim();

        if (value.length < minLengthFor(input.autocompleteType)) {
            closeDropdown();
            return;
        }

        debounceTimer = setTimeout(function () {
            performSearch(input, value);
        }, CONFIG.debounceDelay);
    }

    function performSearch(input, value) {
        let url = '';
        const type = input.autocompleteType;
        const basePath = '../debitor/';
        const kassePath = '../finans/kassekladde_includes/';

        switch (type) {
            case 'item': {
                const kontoId = (document.querySelector('input[name="konto_id"]') || {}).value || '0';
                url = basePath + 'itemSearch.php?search=' + encodeURIComponent(value);
                if (kontoId && kontoId !== '0') url += '&kreditor_order=1&konto_id=' + encodeURIComponent(kontoId);
                break;
            }
            case 'lev_item': {
                const kontoId = (document.querySelector('input[name="konto_id"]') || {}).value || '0';
                url = basePath + 'itemSearch.php?search=' + encodeURIComponent(value) + '&search_field=lev_varenr';
                if (kontoId && kontoId !== '0') url += '&kreditor_order=1&konto_id=' + encodeURIComponent(kontoId);
                break;
            }
            case 'customer':
                url = kassePath + 'accountSearch.php?type=kreditor&search=' + encodeURIComponent(value);
                break;
            case 'currency':
                url = kassePath + 'currencySearch.php?search=' + encodeURIComponent(value);
                break;
            case 'employee':
                url = kassePath + 'employeeSearch.php?search=' + encodeURIComponent(value);
                break;
            case 'project':
                url = basePath + 'projectSearch.php?search=' + encodeURIComponent(value);
                break;
        }

        const seq = searchSeq;
        fetch(url)
            .then(response => response.json())
            .then(data => {
                if (seq !== searchSeq) return;
                renderDropdown(input, data.results);
            })
            .catch(error => {
                if (seq !== searchSeq) return;
                console.error('Search error:', error);
                closeDropdown();
            });
    }

    function renderDropdown(input, results) {
        const dropdown = input.autocompleteDropdown;
        const type = input.autocompleteType;

        let title = 'Select ';
        switch (type) {
            case 'item': title += 'Item'; break;
            case 'lev_item': title += 'Lev. varenr'; break;
            case 'customer': title += 'Account'; break;
            case 'currency': title += 'Currency'; break;
            case 'employee': title += 'Employee'; break;
            case 'project': title += 'Project'; break;
        }

        let html = `
            <div class="ordre-autocomplete-header">
                <span class="ordre-autocomplete-header-title">${title}</span>
                <button type="button" class="ordre-autocomplete-close-btn">Close &times;</button>
            </div>
            <div class="ordre-autocomplete-results">
        `;

        const hasSupplier = type === 'item' && results && results.some(r => r.lev_id > 0);

        if (!results || results.length === 0) {
            html += '<div class="ordre-autocomplete-no-results">Ingen resultater fundet</div>';
        } else {
            html += '<table class="ordre-autocomplete-table"><thead><tr>';

            if (type === 'item') {
                html += '<th style="width: 100px;">Varenr.</th>';
                html += '<th>Beskrivelse</th>';
                if (hasSupplier) html += '<th style="width: 140px;">Leverandør</th>';
                html += '<th style="width: 80px; text-align: right;">Kostpris</th>';
            } else if (type === 'lev_item') {
                html += '<th style="width: 100px;">Lev. varenr</th>';
                html += '<th style="width: 100px;">Varenr.</th>';
                html += '<th>Beskrivelse</th>';
            } else if (type === 'customer') {
                html += '<th style="width: 100px;">Kontonr.</th>';
                html += '<th>Navn</th>';
            } else {
                html += '<th style="width: 100px;">Kode</th>';
                html += '<th>Beskrivelse</th>';
            }

            html += '</tr></thead><tbody>';

            results.forEach(item => {
                html += '<tr class="autocomplete-item">';

                // SST-1042 A variant row shows the variant's text, or its barcode, so the variants of one item can be told apart.
                const variantLabel = (type === 'item' || type === 'lev_item') && item.vv_stregkode
                    ? ` <small style="color:#666">(${escapeHtml(item.vv_variant_text || item.vv_stregkode)})</small>` : '';
                if (type === 'item') {
                    html += `<td class="code-cell">${escapeHtml(item.varenr)}</td>`;
                    html += `<td>${escapeHtml(item.beskrivelse)}${variantLabel}</td>`;
                    if (hasSupplier) {
                        const levLabel = item.lev_id > 0 ? escapeHtml((item.lev_kontonr ? item.lev_kontonr + ':' : '') + item.lev_firmanavn) : '';
                        html += `<td class="code-cell">${levLabel}</td>`;
                    }
                    html += `<td style="text-align: right;">${item.kostpris.toFixed(2)}</td>`;
                } else if (type === 'lev_item') {
                    html += `<td class="code-cell">${escapeHtml(item.lev_varenr)}</td>`;
                    html += `<td class="code-cell">${escapeHtml(item.varenr)}</td>`;
                    html += `<td>${escapeHtml(item.beskrivelse)}${variantLabel}</td>`;
                } else if (type === 'customer') {
                    html += `<td class="code-cell">${escapeHtml(item.kontonr)}</td>`;
                    html += `<td>${escapeHtml(item.beskrivelse)}</td>`;
                } else {
                    html += `<td class="code-cell">${escapeHtml(item.code || item.initials)}</td>`;
                    html += `<td>${escapeHtml(item.description || item.name)}</td>`;
                }

                html += '</tr>';
            });
            html += '</tbody></table>';
        }

        html += `</div>
            <div class="ordre-autocomplete-footer">
                <span class="ordre-autocomplete-info">Viser ${results ? results.length : 0} resultater</span>
            </div>
        `;

        dropdown.innerHTML = html;

        positionDropdown(input, dropdown);
        dropdown.style.display = 'flex';
        activeDropdown = dropdown;
        activeInput = input;

        // Event listeners for results
        dropdown.querySelectorAll('.autocomplete-item').forEach((item, index) => {
            // SST-1041 The row's id, value and supplier row are set on the element, not written into the HTML: a double
            // quote in an item number would cut the value short and add attributes to the row.
            const result = results[index] || {};
            item.dataset.id = String(result.id || result.kontonr || result.code);
            item.dataset.value = String(result.varenr || result.kontonr || result.code || result.initials);
            item.dataset.vareLevId = String(result.vare_lev_id || '');
            // SST-1042 A variant row carries the variant's barcode, so ordre.php adds the variant and not the plain item.
            item.dataset.variantBarcode = String(result.vv_stregkode || '');
            item.addEventListener('mouseenter', function () {
                dropdown.querySelectorAll('.autocomplete-item').forEach(i => i.classList.remove('selected'));
                this.classList.add('selected');
            });
            item.addEventListener('mousedown', function (e) {
                e.preventDefault();
                e.stopPropagation();
                handleSelection(input, this);
            });
        });

        // Close button
        dropdown.querySelector('.ordre-autocomplete-close-btn').addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            closeDropdown();
        });
    }

    function positionDropdown(input, dropdown) {
        const rect = input.getBoundingClientRect();
        const dropdownHeight = 450;
        const windowHeight = window.innerHeight;

        const spaceBelow = windowHeight - rect.bottom;
        const spaceAbove = rect.top;

        let top;
        if (spaceBelow >= dropdownHeight || spaceBelow >= spaceAbove) {
            // Show below — cap height to available space so it doesn't go off screen
            top = rect.bottom + window.scrollY;
            dropdown.style.maxHeight = Math.min(dropdownHeight, spaceBelow - 4) + 'px';
        } else {
            // Show above — cap height to available space so it doesn't cover the field
            const availableAbove = Math.min(dropdownHeight, spaceAbove - 4);
            top = rect.top + window.scrollY - availableAbove;
            dropdown.style.maxHeight = availableAbove + 'px';
        }

        dropdown.style.top = top + 'px';
        dropdown.style.left = (rect.left + window.scrollX) + 'px';
    }

    function selectItemByIndex(items, index) {
        items.forEach(item => item.classList.remove('selected'));
        if (items[index]) {
            items[index].classList.add('selected');
            items[index].scrollIntoView({ block: 'nearest' });
        }
    }

    function handleSelection(input, selected) {
        selectionMade = true;
        // Supersede any request already in flight: the dropdown is closing, and a
        // response that lands afterwards must not reopen it.
        searchSeq++;
        const type = input.autocompleteType;
        const value = selected.dataset.value;
        const id = selected.dataset.id;

        if (type === 'item' || type === 'lev_item') {
            const urlParams = new URLSearchParams(window.location.search);
            let orderId = urlParams.get('id');
            // Fallback: read from form hidden input (page is often loaded via POST, so URL may not have the id)
            if (!orderId) {
                const idInput = document.querySelector('input[name="id"]');
                if (idInput) orderId = idInput.value;
            }
            let url = `ordre.php?id=${orderId}&vare_id=${id}`;
            // SST-1041 On a new order without a supplier, ordre.php takes the supplier row that was picked in the Lev. varenr. search.
            if (type === 'lev_item' && selected.dataset.vareLevId) url += '&vare_lev_id=' + encodeURIComponent(selected.dataset.vareLevId);
            // SST-1042 A variant row sends the variant's barcode; ordre.php puts the variant on the line, as the barcode + Enter does.
            if (selected.dataset.variantBarcode) url += '&variant_stregkode=' + encodeURIComponent(selected.dataset.variantBarcode);
            window.location.href = url;
        } else if (type === 'customer') {
            const urlParams = new URLSearchParams(window.location.search);
            const orderId = urlParams.get('id');
            if (input.name === 'newAccountNo') {
                window.location.href = `ordre.php?id=${orderId}&swap_account=swap&newAccountNo=${value}`;
            } else {
                window.location.href = `ordre.php?konto_id=${id}`;
            }
        } else {
            input.value = value;
            closeDropdown();
            const event = new Event('change', { bubbles: true });
            input.dispatchEvent(event);
        }

        setTimeout(() => { selectionMade = false; }, 100);
    }

    function closeDropdown() {
        if (activeDropdown) {
            activeDropdown.style.display = 'none';
            activeDropdown = null;
            activeInput = null;
        }
    }

    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initKreditorOrdreAutocomplete);
    } else {
        initKreditorOrdreAutocomplete();
    }

    window.initKreditorOrdreAutocomplete = initKreditorOrdreAutocomplete;

})();
