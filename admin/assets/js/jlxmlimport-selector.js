/**
 * Native XML import selector. Copies selected reference records into the
 * same-origin parent form without executing server-provided JavaScript.
 */
(function () {
    'use strict';
    const configs = {
        '1': ['Team', 'teamID', 'tetd'],
        '2': ['Club', 'clubID', 'cltd'],
        '3': ['Person', 'personID', 'prtd'],
        '4': ['Playground', 'playgroundID', 'pltd'],
        '5': ['Event', 'eventID', 'evtd'],
        '6': ['Position', 'positionID', 'potd'],
        '7': ['ParentPosition', 'parentPositionID', 'pptd'],
        '8': ['Statistic', 'statisticID', 'sttd'],
        '9': ['Team', 'teamID', 'tetd'],
        '10': ['Club', 'clubID', 'cltd']
    };

    /** Apply a selection only to the matching parent import row. */
    function assign(data, id, parent) {
        const config = configs[data.type];
        if (!config || !/^[0-9]{1,10}$/.test(data.record)
            || !/^[1-9][0-9]*$/.test(id) || !Object.hasOwn(data.rows, id)) {
            return false;
        }
        const row = data.rows[id];
        const [kind, , colorId] = config;
        const form = parent.document.forms.namedItem('adminForm');
        if (!form) { return false; }
        const field = name => form.elements.namedItem(name + '_' + data.record);
        const set = (name, value, property = 'value') => {
            const target = field(name);
            if (target && property in target) { target[property] = value; }
        };
        const mark = (prefix, color) => {
            const cell = parent.document.getElementById(prefix + data.record);
            if (cell) { cell.style.backgroundColor = color; }
        };
        if (!field('db' + kind + 'ID')) { return false; }
        set('db' + kind + 'ID', id);
        set('db' + kind + 'ID', false, 'disabled');
        set('choose' + kind, true, 'checked');
        set('choose' + kind, false, 'disabled');
        if (data.type === '3') {
            for (const [suffix, source] of Object.entries({Lastname:'lastname', Firstname:'firstname', Nickname:'nickname', Birthday:'birthday'})) {
                set('dbPerson' + suffix, row[source] ?? '');
            }
        } else if (data.type === '4') {
            set('dbPlaygroundClubID', false, 'disabled');
            set('playgroundName', row.name ?? '');
            set('playgroundShortname', row.short_name ?? '');
            set('playgroundName', false, 'disabled');
            set('playgroundShortname', false, 'disabled');
            set('dbPlaygroundName', row.name ?? '');
            set('dbPaygroundShortname', row.short_name ?? '');
            set('dbPlaygroundShortname', row.short_name ?? '');
        } else if (data.type === '9' || data.type === '10') {
            const clubId = data.type === '9' ? row.clubid : id;
            set('matching_ClubID', clubId ?? '');
            set('dbClubID', clubId ?? '');
            set('dbClubID', false, 'disabled');
            set('dbClubCountry', row.country ?? '');
            set('dbClubName', data.type === '9' ? row.clubname ?? '' : row.name ?? '');
            for (const name of ['clubID','clubFileID','clubName','clubCountry']) { set(name, true, 'disabled'); }
            set('dbClubPlaygroundID', false, 'disabled');
            if (data.type === '9') {
                set('matching_TeamID', id);
                set('dbTeamName', row.teamname ?? '');
                for (const name of ['teamShortname','teamMiddleName','teamInfo','matching_TeamID','teamID','teamFileID','teamName']) { set(name, true, 'disabled'); }
            } else {
                set('dbTeamName', field('impTeamName')?.value ?? '');
            }
        } else if (data.type === '2') {
            set('clubID', true, 'disabled');
            mark('tetd', 'orange');
        } else if (data.type === '1') {
            set('dbTeamName', row.teamname ?? '');
            set('matching_TeamID', id);
            set('dbClubID', row.clubID ?? '');
            set('matching_ClubID', row.clubID ?? '');
            set('teamID', true, 'disabled');
        } else {
            set('db' + kind + 'Name', row.name ?? '');
        }
        mark(colorId, 'lightgreen');
        return true;
    }

    /** Bind the popup select and populate its description as plain text. */
    function init() {
        const node = document.getElementById('jsm-xml-selector-data');
        const form = document.getElementById('jsm-xml-selector');
        if (!node || !form) { return; }
        const data = JSON.parse(node.textContent);
        const config = configs[data.type];
        if (!config || !/^[0-9]{1,10}$/.test(data.record)) { return; }
        let parent;
        try {
            parent = window.opener;
            if (!parent || parent.closed || !parent.document.forms.namedItem('adminForm')) { return; }
        } catch { return; }
        const select = form.elements.namedItem(config[1]);
        if (!select) { return; }
        const description = document.getElementById('description');
        if (description && ['9','10'].includes(data.type)) {
            const original = parent.document.forms.namedItem('adminForm');
            const value = name => original.elements.namedItem(name + '_' + data.record)?.value ?? '';
            const country = value('impClubCountry');
            description.textContent = value('impClubName') + (country ? ' (' + country + ')' : '')
                + (data.type === '9' ? ' - ' + value('impTeamName') : '');
        }
        form.addEventListener('submit', event => event.preventDefault());
        select.addEventListener('change', () => {
            try {
                if (assign(data, select.value, parent)) {
                    parent.focus();
                    window.close();
                }
            } catch (error) {
                console.error('SportsManagement: selection could not be transferred.', error);
            }
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); }
    else { init(); }
}());
