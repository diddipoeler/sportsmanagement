/**
 * Native frontend results editor: select edited rows and synchronize selection.
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
(() => {
    'use strict';
    const initialise = () => {
        document.querySelectorAll('[data-jsm-results-editor]').forEach((form) => {
            const selectAll = form.querySelector('[data-jsm-results-select-all]');
            const enabledRows = () => Array.from(form.querySelectorAll('.result-row-selector:not(:disabled)'));
            const syncSelection = () => {
                if (!selectAll) return;
                const rows = enabledRows();
                const selected = rows.filter((checkbox) => checkbox.checked).length;
                selectAll.checked = rows.length > 0 && selected === rows.length;
                selectAll.indeterminate = selected > 0 && selected < rows.length;
                selectAll.disabled = rows.length === 0;
            };

            if (selectAll) {
                selectAll.addEventListener('change', () => {
                    enabledRows().forEach((checkbox) => {
                        checkbox.checked = selectAll.checked;
                    });
                    syncSelection();
                });
            }

            const selectEditedRow = (event) => {
                const field = event.target.closest('.result-edit-field');
                if (field && !field.disabled) {
                    const row = field.closest('tr[data-match-id]');
                    const checkbox = row && row.querySelector('.result-row-selector:not(:disabled)');
                    if (checkbox) checkbox.checked = true;
                }
                syncSelection();
            };

            form.addEventListener('input', selectEditedRow);
            form.addEventListener('change', selectEditedRow);
            syncSelection();
        });
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialise, {once: true});
    } else {
        initialise();
    }
})();
