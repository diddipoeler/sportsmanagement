(function () {
    'use strict';

    if (window.__sportsManagementEditMatchEditingLoaded) {
        return;
    }

    window.__sportsManagementEditMatchEditingLoaded = true;

    function getElement(id) {
        return document.getElementById(id);
    }

    function editMatchConfig() {
        const options = window.Joomla && typeof window.Joomla.getOptions === 'function'
            ? (window.Joomla.getOptions('com_sportsmanagement.editmatch', {}) || {})
            : {};
        const rosters = Array.isArray(options.rosters)
            ? options.rosters
            : (Array.isArray(window.rosters) ? window.rosters : []);

        return {
            baseAjaxUrl: options.baseAjaxUrl || window.baseajaxurl || 'index.php?option=com_sportsmanagement',
            matchId: options.matchId ?? window.matchid ?? 0,
            projectId: options.projectId ?? 0,
            databaseSelector: options.databaseSelector ?? 0,
            teamId: options.teamId ?? window.teamid ?? 0,
            projectTime: options.projectTime ?? window.projecttime ?? 0,
            useEventTime: options.useEventTime ?? window.useeventtime ?? 0,
            doubleEvents: options.doubleEvents ?? window.doubleevents ?? 0,
            deleteLabel: options.deleteLabel || window.str_delete || 'Delete',
            rosters,
        };
    }

    function fieldValue(id) {
        const field = getElement(id);
        return field && 'value' in field ? field.value : '';
    }

    function selectedText(id) {
        const field = getElement(id);

        if (!(field instanceof HTMLSelectElement) || field.selectedIndex < 0) {
            return '';
        }

        return field.options[field.selectedIndex]?.text || '';
    }

    function ajaxResponse() {
        return getElement('ajaxresponse');
    }

    function setAjaxState(state, message) {
        const target = ajaxResponse();

        if (!target) {
            return;
        }

        target.classList.remove('ajax-loading', 'ajaxsuccess', 'ajaxerror');

        if (state) {
            target.classList.add(state);
        }

        target.textContent = message || '';
    }

    function startRequest() {
        setAjaxState('ajax-loading', '');
    }

    function resolveBaseUrl(baseUrl) {
        return baseUrl || editMatchConfig().baseAjaxUrl;
    }

    async function requestLegacyJson(action, params, baseUrl) {
        const url = new URL(resolveBaseUrl(baseUrl), window.location.href);
        url.searchParams.set('task', `matches.${action}`);
        url.searchParams.set('tmpl', 'component');

        const form = document.querySelector('#editmatch, #editevents, #editlineup, #adminForm, form[data-editmatch-form]');
        const tokenName = window.Joomla && typeof window.Joomla.getOptions === 'function'
            ? window.Joomla.getOptions('csrf.token')
            : null;
        const tokenField = form
            ? Array.from(form.querySelectorAll('input[type="hidden"][name]')).find((field) =>
                field.value === '1' && /^[a-f0-9]{32}$/i.test(field.name)
                && (!tokenName || tokenName === field.name)
            )
            : null;

        if (!tokenField) {
            throw new Error('Joomla CSRF form token is missing.');
        }

        const payload = new URLSearchParams();
        Object.entries(params).forEach(([key, value]) => {
            payload.set(key, value == null ? '' : String(value));
        });
        payload.set(tokenField.name, tokenField.value);
        const context = editMatchConfig();
        // The server validates both the project-scoped match and the actual
        // parent match of any event, comment or substitution being deleted.
        payload.set('p', String(context.projectId));
        payload.set('matchid', String(params.matchid ?? context.matchId));
        payload.set('cfg_which_database', String(context.databaseSelector));

        const response = await fetch(url.toString(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: payload.toString(),
        });

        if (!response.ok) {
            throw new Error(`Request failed with status ${response.status}`);
        }

        const body = await response.text();

        try {
            const decoded = JSON.parse(body);
            return typeof decoded === 'string' ? decoded : String(decoded ?? '');
        } catch (error) {
            return body;
        }
    }

    function responseParts(response) {
        return String(response || '').split('&');
    }

    function handleRequestError(error) {
        console.error('SportsManagement edit-match request failed.', error);
        setAjaxState('ajaxerror', error instanceof Error ? error.message : String(error));
    }

    function insertBeforeNewRow(tableId, row) {
        const table = getElement(tableId);
        const body = table?.tBodies?.[0];

        if (!body) {
            return;
        }

        const newRow = Array.from(body.rows).find((candidate) => candidate.id === 'row-new');
        body.insertBefore(row, newRow || null);
    }

    function createCell(text, className) {
        const cell = document.createElement('td');
        cell.textContent = text || '';

        if (className) {
            cell.className = className;
        }

        return cell;
    }

    function createDeleteButton(id, className, handler) {
        const button = document.createElement('input');
        button.type = 'button';
        button.id = id;
        button.className = `inputbox ${className}`;
        button.value = editMatchConfig().deleteLabel;
        button.addEventListener('click', handler);
        return button;
    }

    function clearFields(ids) {
        ids.forEach((id) => {
            const field = getElement(id);

            if (field && 'value' in field) {
                field.value = '';
            }
        });
    }

    function getPlayerSelect(index) {
        const select = document.createElement('select');
        select.id = 'teamplayer_id';
        select.className = 'inputbox span2';

        const rosters = editMatchConfig().rosters;
        const roster = Array.isArray(rosters[index]) ? rosters[index] : [];

        roster.forEach((player) => {
            const option = document.createElement('option');
            option.value = player.value ?? '';
            option.textContent = player.text ?? '';
            select.appendChild(option);
        });

        return select;
    }

    function updatePlayerSelect() {
        const container = getElement('cell-player');
        const teamSelect = getElement('team_id');

        if (!container || !(teamSelect instanceof HTMLSelectElement)) {
            return false;
        }

        container.replaceChildren(getPlayerSelect(teamSelect.selectedIndex));
        return true;
    }

    async function saveNewEvent(matchId, projectTime, baseUrl) {
        const eventSum = fieldValue('event_sum');

        if (eventSum === '') {
            return false;
        }

        const config = editMatchConfig();
        startRequest();

        try {
            const response = await requestLegacyJson('saveevent', {
                teamplayer_id: fieldValue('teamplayer_id'),
                projectteam_id: fieldValue('team_id'),
                event_type_id: fieldValue('event_type_id'),
                event_time: fieldValue('event_time'),
                match_id: matchId ?? config.matchId,
                projecttime: projectTime ?? config.projectTime,
                useeventtime: config.useEventTime,
                doubleevents: config.doubleEvents,
                event_sum: eventSum,
                notice: fieldValue('notice'),
            }, baseUrl);

            eventSaved(response);
        } catch (error) {
            handleRequestError(error);
        }

        return false;
    }

    function eventSaved(response) {
        const parts = responseParts(response);

        if (parts[0] === '0' || parts[0] === '') {
            setAjaxState('ajaxerror', parts[1] || '');
            clearFields(['notice', 'event_time', 'event_sum']);
            return;
        }

        const eventId = parts[0];
        const row = document.createElement('tr');
        row.id = `rowevent-${eventId}`;
        row.appendChild(createCell(selectedText('team_id')));
        row.appendChild(createCell(selectedText('teamplayer_id')));
        row.appendChild(createCell(selectedText('event_type_id'), 'text-center'));
        row.appendChild(createCell(fieldValue('event_sum'), 'text-center'));

        if (getElement('event_time')?.type !== 'hidden') {
            row.appendChild(createCell(fieldValue('event_time'), 'text-center'));
        }

        row.appendChild(createCell(fieldValue('notice')));

        const actionCell = createCell('', 'text-center');
        actionCell.appendChild(createDeleteButton(
            `deleteevent-${eventId}`,
            'button-delete-event',
            () => deleteEvent(eventId),
        ));
        row.appendChild(actionCell);
        insertBeforeNewRow('table-event', row);

        setAjaxState('ajaxsuccess', parts[1] || '');
        clearFields(['notice', 'event_time', 'event_sum']);
    }

    async function deleteEvent(eventId, baseUrl) {
        startRequest();

        try {
            const response = await requestLegacyJson('removeEvent', {
                event_id: eventId,
            }, baseUrl);
            eventDeleted(response);
        } catch (error) {
            handleRequestError(error);
        }

        return false;
    }

    function eventDeleted(response) {
        const parts = responseParts(response);

        if (parts[0] === '0' || parts[0] === '') {
            setAjaxState('ajaxerror', parts[1] || '');
            return;
        }

        getElement(`rowevent-${parts[2]}`)?.remove();
        setAjaxState('ajaxsuccess', parts[1] || '');
    }

    async function saveNewComment(matchId, projectTime, baseUrl) {
        const config = editMatchConfig();
        startRequest();

        try {
            const response = await requestLegacyJson('savecomment', {
                type: fieldValue('ctype'),
                event_time: fieldValue('c_event_time'),
                matchid: matchId ?? config.matchId,
                notes: fieldValue('notes'),
                projecttime: projectTime ?? config.projectTime,
            }, baseUrl);
            commentSaved(response);
        } catch (error) {
            handleRequestError(error);
        }

        return false;
    }

    function commentSaved(response) {
        const parts = responseParts(response);

        if (parts[0] === '0' || parts[0] === '') {
            setAjaxState('ajaxerror', parts[1] || '');
            return;
        }

        const commentId = parts[0];
        const row = document.createElement('tr');
        row.id = `rowcomment-${commentId}`;
        row.appendChild(createCell(selectedText('ctype')));
        row.appendChild(createCell(fieldValue('c_event_time'), 'text-center'));
        row.appendChild(createCell(fieldValue('notes')));

        const actionCell = createCell('', 'text-center');
        actionCell.appendChild(createDeleteButton(
            `deletecomment-${commentId}`,
            'button-delete-commentary',
            () => deleteCommentary(commentId),
        ));
        row.appendChild(actionCell);

        const table = getElement('table-commentary');
        const body = table?.tBodies?.[0];

        if (body) {
            const newRow = getElement('rowcomment-new');
            body.insertBefore(row, newRow || null);
        }

        setAjaxState('ajaxsuccess', parts[1] || '');
        clearFields(['notes', 'c_event_time']);
    }

    async function deleteCommentary(commentaryId, baseUrl) {
        startRequest();

        try {
            const response = await requestLegacyJson('removeCommentary', {
                event_id: commentaryId,
            }, baseUrl);
            commentaryDeleted(response);
        } catch (error) {
            handleRequestError(error);
        }

        return false;
    }

    function commentaryDeleted(response) {
        const parts = responseParts(response);

        if (parts[0] === '0' || parts[0] === '') {
            setAjaxState('ajaxerror', parts[1] || '');
            return;
        }

        getElement(`rowcomment-${parts[2]}`)?.remove();
        setAjaxState('ajaxsuccess', parts[1] || '');
    }

    async function saveNewSubstitution(matchId, teamId, projectTime, baseUrl) {
        const config = editMatchConfig();
        startRequest();

        try {
            const response = await requestLegacyJson('savesubst', {
                in: fieldValue('in'),
                out: fieldValue('out'),
                project_position_id: fieldValue('project_position_id'),
                in_out_time: fieldValue('in_out_time'),
                teamid: teamId ?? config.teamId,
                matchid: matchId ?? config.matchId,
                projecttime: projectTime ?? config.projectTime,
            }, baseUrl);
            substitutionSaved(response);
        } catch (error) {
            handleRequestError(error);
        }

        return false;
    }

    function substitutionSaved(response) {
        const parts = responseParts(response);

        if (parts[0] === '0' || parts[0] === '') {
            setAjaxState('ajaxerror', parts[1] || '');
            return;
        }

        const substitutionId = parts[0];
        const row = document.createElement('tr');
        row.id = `sub-${substitutionId}`;
        row.appendChild(createCell(selectedText('out')));
        row.appendChild(createCell(selectedText('in')));
        row.appendChild(createCell(selectedText('project_position_id')));
        row.appendChild(createCell(fieldValue('in_out_time')));

        const actionCell = document.createElement('td');
        actionCell.appendChild(createDeleteButton(
            `deletesubst-${substitutionId}`,
            'button-delete-subst',
            () => deleteSubstitution(substitutionId),
        ));
        row.appendChild(actionCell);
        insertBeforeNewRow('table-substitutions', row);

        setAjaxState('ajaxsuccess', parts[1] || '');
        clearFields(['in_out_time']);

        ['in', 'out', 'project_position_id'].forEach((id) => {
            const select = getElement(id);

            if (select instanceof HTMLSelectElement) {
                select.selectedIndex = 0;
            }
        });
    }

    async function deleteSubstitution(substitutionId, baseUrl) {
        startRequest();

        try {
            const response = await requestLegacyJson('removeSubst', {
                substid: substitutionId,
            }, baseUrl);
            substitutionDeleted(response);
        } catch (error) {
            handleRequestError(error);
        }

        return false;
    }

    function substitutionDeleted(response) {
        const parts = responseParts(response);

        if (parts[0] === '0' || parts[0] === '') {
            setAjaxState('ajaxerror', parts[1] || '');
            return;
        }

        getElement(`sub-${parts[2]}`)?.remove();
        setAjaxState('ajaxsuccess', parts[1] || '');
    }

    function bindButton(id, handler) {
        const button = getElement(id);

        if (button && !button.hasAttribute('onclick') && !button.dataset.jsmBound) {
            button.dataset.jsmBound = '1';
            button.addEventListener('click', handler);
        }
    }

    function bindDeleteButtons(selector, prefix, handler) {
        document.querySelectorAll(selector).forEach((button) => {
            if (button.hasAttribute('onclick') || button.dataset.jsmBound) {
                return;
            }

            const identifier = Number.parseInt(button.id.slice(prefix.length), 10);

            if (Number.isInteger(identifier) && identifier > 0) {
                button.dataset.jsmBound = '1';
                button.addEventListener('click', () => handler(identifier));
            }
        });
    }

    function bindTaskButtons() {
        document.querySelectorAll('[data-editmatch-submit-task]').forEach((button) => {
            if (button.dataset.jsmBound) {
                return;
            }

            button.dataset.jsmBound = '1';
            button.addEventListener('click', () => {
                const form = button.form;
                const task = button.dataset.editmatchSubmitTask || '';

                if (form && task && window.Joomla && typeof window.Joomla.submitform === 'function') {
                    window.Joomla.submitform(task, form);
                }
            });
        });
    }

    function initialize() {
        const teamSelect = getElement('team_id');

        if (teamSelect instanceof HTMLSelectElement && !teamSelect.dataset.jsmBound) {
            teamSelect.dataset.jsmBound = '1';
            updatePlayerSelect();
            teamSelect.addEventListener('change', updatePlayerSelect);
        }

        bindButton('save-new-event', () => saveNewEvent());
        bindButton('save-new-comment', () => saveNewComment());
        bindButton('save-new-subst', () => saveNewSubstitution());
        bindDeleteButtons('.button-delete-event[id^="deleteevent-"]', 'deleteevent-', deleteEvent);
        bindDeleteButtons('.button-delete-commentary[id^="deletecomment-"]', 'deletecomment-', deleteCommentary);
        bindDeleteButtons('.button-delete-subst[id^="deletesubst-"]', 'deletesubst-', deleteSubstitution);
        bindTaskButtons();
    }

    const api = {
        updatePlayerSelect,
        getPlayerSelect,
        saveNewEvent,
        eventSaved,
        deleteEvent,
        eventDeleted,
        saveNewComment,
        commentSaved,
        deleteCommentary,
        commentaryDeleted,
        saveNewSubstitution,
        substitutionSaved,
        deleteSubstitution,
        substitutionDeleted,
        initialize,
    };

    window.SportsManagementEditMatch = api;
    window.updatePlayerSelect = updatePlayerSelect;
    window.getPlayerSelect = getPlayerSelect;
    window.save_new_event = saveNewEvent;
    window.eventsaved = eventSaved;
    window.deleteevent = deleteEvent;
    window.eventdeleted = eventDeleted;
    window.save_new_comment = saveNewComment;
    window.commentsaved = commentSaved;
    window.deletecommentary = deleteCommentary;
    window.button_delete_commentary = deleteCommentary;
    window.commentarydeleted = commentaryDeleted;
    window.save_new_subst = saveNewSubstitution;
    window.substsaved = substitutionSaved;
    window.deletesubst = deleteSubstitution;
    window.delete_subst = deleteSubstitution;
    window.substdeleted = substitutionDeleted;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, {once: true});
    } else {
        initialize();
    }
}());
