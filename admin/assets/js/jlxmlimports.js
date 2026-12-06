/**
 * Resolve a named import form control without evaluating executable strings.
 * Missing optional controls are ignored, including on partial import layouts.
 */
function jsmImportField(name, form = document.forms.namedItem('adminForm')) {
    return form ? form.elements.namedItem(String(name)) : null;
}

/** Change only the supported boolean control properties. */
function jsmImportSet(name, property, value) {
    const field = jsmImportField(name);
    if (field && (property === 'checked' || property === 'disabled') && property in field) {
        field[property] = Boolean(value);
    }
}

/** Check whether a selectable record already has a value. */
function jsmImportHasValue(name) {
    const field = jsmImportField(name);
    return field !== null && String(field.value ?? '') !== '';
}

function stripslashes(str)
{
	str = str.replace(/\\'/g, '\'');
	str = str.replace(/\\"/g, '"');
	str = str.replace(/\\0/g, '\0');
	str = str.replace(/\\\\/g, '\\');
	return str;
}

function trim(stringToTrim)
{
	return stringToTrim.replace(/^\s+|\s+$/g,"");
}

// TODO: When deselecting the checkbox, revert to the previous state or determine automatically which radiobutton to select
function checkAllNewClubTeam(n)
{
	const f = document.forms.namedItem('adminForm');
	if (!f) { return; }
	const toggle = jsmImportField('toggleTeamsClubs', f);
	if (!toggle) { return; }
	const c = toggle.checked;
	const selectionType = 10;
	for (let i = 0; i < n; i++)
	{
		const nct = jsmImportField('ncnt_' + i, f);
		if (nct)
		{
			nct.checked=c;
			if (c)
			{
				resetToImportValues(i, selectionType);
			}
		}
	}
}

// In case the user wants to select a value from the database but the database has no entries, 
// an alert is shown and the selection is reset (e.g. if no club in database and user wants to select an existing club,
// the radiobutton can be pressed, but it is set to new club and new team after identiying that there is no club in the db).
function alertAndRestore(key, selectionType, msg)
{
	switch (selectionType)
	{
		case 10:
			alert(msg);
			jsmImportSet('ncnt_' + key, 'checked', true);
			break;
	}
}

function checkAllPlaygrounds(n,fldName)
{
	if (!fldName) { fldName='pl'; }

	const f = document.forms.namedItem('adminForm');
	if (!f) { return; }
	const toggle = jsmImportField('togglePlaygrounds', f);
	if (!toggle) { return; }
	const c = toggle.checked;
	var n5=0;

	for (let i = 0; i < n; i++)
	{
		const pl = jsmImportField(fldName + i, f);
		if (pl)
		{
			pl.checked=c;
			testPlaygroundData(pl,pl.value);
			n5++;
		}
	}
}

function testPlaygroundData(box,id)
{
	if (!box) { return; }
	if (box.checked)
	{
		jsmImportSet('choosePlayground_' + id, 'disabled', true);
		jsmImportSet('choosePlayground_' + id, 'checked', false);
		jsmImportSet('selectPlayground_' + id, 'disabled', true);
		jsmImportSet('selectPlayground_' + id, 'checked', false);
		jsmImportSet('createPlayground_' + id, 'disabled', false);
		jsmImportSet('createPlayground_' + id, 'checked', true);
		jsmImportSet('playgroundName_' + id, 'disabled', false);
		jsmImportSet('playgroundShortname_' + id, 'disabled', false);
		jsmImportSet('playgroundID_' + id, 'disabled', false);
	}
	else
	{
		if (jsmImportHasValue('selectPlayground_' + id))
		{
			jsmImportSet('choosePlayground_' + id, 'disabled', false);
		}
		jsmImportSet('selectPlayground_' + id, 'disabled', false);
		jsmImportSet('selectPlayground_' + id, 'checked', false);
		jsmImportSet('createPlayground_' + id, 'checked', false);
		jsmImportSet('playgroundName_' + id, 'disabled', true);
		jsmImportSet('playgroundShortname_' + id, 'disabled', true);
		jsmImportSet('playgroundID_' + id, 'disabled', true);
	}
}

function checkAllEvents(n,fldName)
{
	if (!fldName) { fldName='ev'; }

	const f = document.forms.namedItem('adminForm');
	if (!f) { return; }
	const toggle = jsmImportField('toggleEvents', f);
	if (!toggle) { return; }
	const c = toggle.checked;
	var n5=0;

	for (let i = 0; i < n; i++)
	{
		const ev = jsmImportField(fldName + i, f);
		if (ev)
		{
			ev.checked=c;
			testEventsData(ev,ev.value);
			n5++;
		}
	}
}

function testEventsData(box,id)
{
	if (!box) { return; }
	if (box.checked)
	{
		jsmImportSet('chooseEvent_' + id, 'disabled', true);
		jsmImportSet('chooseEvent_' + id, 'checked', false);
		jsmImportSet('selectEvent_' + id, 'disabled', true);
		jsmImportSet('selectEvent_' + id, 'checked', false);
		jsmImportSet('createEvent_' + id, 'disabled', false);
		jsmImportSet('createEvent_' + id, 'checked', true);
		jsmImportSet('eventName_' + id, 'disabled', false);
		jsmImportSet('eventID_' + id, 'disabled', false);
	}
	else
	{
		if (jsmImportHasValue('selectEvent_' + id))
		{
			jsmImportSet('chooseEvent_' + id, 'disabled', false);
		}
		jsmImportSet('selectEvent_' + id, 'disabled', false);
		jsmImportSet('selectEvent_' + id, 'checked', false);
		jsmImportSet('createEvent_' + id, 'checked', false);
		jsmImportSet('eventName_' + id, 'disabled', true);
		jsmImportSet('eventID_' + id, 'disabled', true);
	}
}

function checkAllParentPositions(n,fldName)
{
	if (!fldName) { fldName='pp'; }

	const f = document.forms.namedItem('adminForm');
	if (!f) { return; }
	const toggle = jsmImportField('toggleParentPositions', f);
	if (!toggle) { return; }
	const c = toggle.checked;
	var n5=0;

	for (let i = 0; i < n; i++)
	{
		const pp = jsmImportField(fldName + i, f);
		if (pp) {
			pp.checked=c;
			testParentPositionsData(pp,pp.value);
			n5++;
		}
	}
}

function testParentPositionsData(box,id)
{
	if (!box) { return; }
	if (box.checked)
	{
		jsmImportSet('chooseParentPosition_' + id, 'disabled', true);
		jsmImportSet('chooseParentPosition_' + id, 'checked', false);
		jsmImportSet('selectParentPosition_' + id, 'disabled', true);
		jsmImportSet('selectParentPosition_' + id, 'checked', false);
		jsmImportSet('createParentPosition_' + id, 'disabled', false);
		jsmImportSet('createParentPosition_' + id, 'checked', true);
		jsmImportSet('parentPositionName_' + id, 'disabled', false);
		jsmImportSet('parentPositionID_' + id, 'disabled', false);
	}
	else
	{
		if (jsmImportHasValue('selectParentPosition_' + id))
		{
			jsmImportSet('chooseParentPosition_' + id, 'disabled', false);
		}
		jsmImportSet('selectParentPosition_' + id, 'disabled', false);
		jsmImportSet('selectParentPosition_' + id, 'checked', false);
		jsmImportSet('createParentPosition_' + id, 'checked', false);
		jsmImportSet('parentPositionName_' + id, 'disabled', true);
		jsmImportSet('parentPositionID_' + id, 'disabled', true);
	}
}

function checkAllPositions(n,fldName)
{
	if (!fldName) { fldName='po'; }

	const f = document.forms.namedItem('adminForm');
	if (!f) { return; }
	const toggle = jsmImportField('togglePositions', f);
	if (!toggle) { return; }
	const c = toggle.checked;
	var n5=0;

	for (let i = 0; i < n; i++)
	{
		const po = jsmImportField(fldName + i, f);
		if (po)
		{
			po.checked=c;
			testPositionsData(po,po.value);
			n5++;
		}
	}
}

function testPositionsData(box,id)
{
	if (!box) { return; }
	if (box.checked)
	{
		jsmImportSet('choosePosition_' + id, 'disabled', true);
		jsmImportSet('choosePosition_' + id, 'checked', false);
		jsmImportSet('selectPosition_' + id, 'disabled', true);
		jsmImportSet('selectPosition_' + id, 'checked', false);
		jsmImportSet('createPosition_' + id, 'disabled', false);
		jsmImportSet('createPosition_' + id, 'checked', true);
		jsmImportSet('positionName_' + id, 'disabled', false);
		jsmImportSet('positionID_' + id, 'disabled', false);
	}
	else
	{
		if (jsmImportHasValue('selectPosition_' + id))
		{
			jsmImportSet('choosePosition_' + id, 'disabled', false);
		}
		jsmImportSet('selectPosition_' + id, 'disabled', false);
		jsmImportSet('selectPosition_' + id, 'checked', false);
		jsmImportSet('createPosition_' + id, 'checked', false);
		jsmImportSet('positionName_' + id, 'disabled', true);
		jsmImportSet('positionID_' + id, 'disabled', true);
	}
}

function checkAllStatistics(n,fldName)
{
	if (!fldName) { fldName='st'; }

	const f = document.forms.namedItem('adminForm');
	if (!f) { return; }
	const toggle = jsmImportField('toggleStatistics', f);
	if (!toggle) { return; }
	const c = toggle.checked;
	var n5=0;

	for (let i = 0; i < n; i++)
	{
		const st = jsmImportField(fldName + i, f);
		if (st)
		{
			st.checked=c;
			testStatisticsData(st,st.value);
			n5++;
		}
	}
}

function testStatisticsData(box,id)
{
	if (!box) { return; }
	if (box.checked)
	{
		jsmImportSet('chooseStatistic_' + id, 'disabled', true);
		jsmImportSet('chooseStatistic_' + id, 'checked', false);
		jsmImportSet('selectStatistic_' + id, 'disabled', true);
		jsmImportSet('selectStatistic_' + id, 'checked', false);
		jsmImportSet('createStatistic_' + id, 'disabled', false);
		jsmImportSet('createStatistic_' + id, 'checked', true);
		jsmImportSet('statisticName_' + id, 'disabled', false);
		jsmImportSet('statisticID_' + id, 'disabled', false);
	}
	else
	{
		if (jsmImportHasValue('selectStatistic_' + id))
		{
			jsmImportSet('chooseStatistic_' + id, 'disabled', false);
		}
		jsmImportSet('selectStatistic_' + id, 'disabled', false);
		jsmImportSet('selectStatistic_' + id, 'checked', false);
		jsmImportSet('createStatistic_' + id, 'checked', false);
		jsmImportSet('statisticName_' + id, 'disabled', true);
		jsmImportSet('statisticID_' + id, 'disabled', true);
	}
}

function checkAllPersons(n,fldName)
{
	if (!fldName) { fldName='pe'; }

	const f = document.forms.namedItem('adminForm');
	if (!f) { return; }
	const toggle = jsmImportField('togglePersons', f);
	if (!toggle) { return; }
	const c = toggle.checked;
	var n5=0;

	for (let i = 0; i < n; i++)
	{
		const pe = jsmImportField(fldName + i, f);
		if (pe)
		{
			pe.checked=c;
			testPersonsData(pe,pe.value);
			n5++;
		}
	}
}

function testPersonsData(box,id)
{
	if (!box) { return; }
	if (box.checked)
	{
		jsmImportSet('choosePerson_' + id, 'disabled', true);
		jsmImportSet('choosePerson_' + id, 'checked', false);
		jsmImportSet('selectPerson_' + id, 'disabled', true);
		jsmImportSet('selectPerson_' + id, 'checked', false);
		jsmImportSet('createPerson_' + id, 'disabled', false);
		jsmImportSet('createPerson_' + id, 'checked', true);

		jsmImportSet('personLastname_' + id, 'disabled', false);
		jsmImportSet('personFirstname_' + id, 'disabled', false);
		jsmImportSet('personNickname_' + id, 'disabled', false);
		jsmImportSet('personBirthday_' + id, 'disabled', false);
		jsmImportSet('personID_' + id, 'disabled', false);
	}
	else
	{
		if (jsmImportHasValue('selectPerson_' + id))
		{
			jsmImportSet('choosePerson_' + id, 'disabled', false);
		}
		jsmImportSet('selectPerson_' + id, 'disabled', false);
		jsmImportSet('selectPerson_' + id, 'checked', false);
		jsmImportSet('createPerson_' + id, 'checked', false);
		jsmImportSet('personLastname_' + id, 'disabled', true);
		jsmImportSet('personFirstname_' + id, 'disabled', true);
		jsmImportSet('personNickname_' + id, 'disabled', true);
		jsmImportSet('personBirthday_' + id, 'disabled', true);
		jsmImportSet('personID_' + id, 'disabled', true);
	}
}

function openSelectWindow(recordid,key,selector,box,datatype)
{
	if (datatype==1){ // Team-Selector
	}
	else if (datatype==2){ // Club-Selector
	}
	else if (datatype==3){ // Person-Selector
		jsmImportSet('choosePerson_' + key, 'checked', false);
		jsmImportSet('selectPerson_' + key, 'checked', false);
		jsmImportSet('createPerson_' + key, 'checked', false);
		jsmImportSet('personLastname_' + key, 'disabled', true);
		jsmImportSet('personFirstname_' + key, 'disabled', true);
		jsmImportSet('personNickname_' + key, 'disabled', true);
		jsmImportSet('personBirthday_' + key, 'disabled', true);
	}
	else if (datatype==4){ // Playground-Selector
		jsmImportSet('choosePlayground_' + key, 'checked', false);
		jsmImportSet('selectPlayground_' + key, 'checked', false);
		jsmImportSet('createPlayground_' + key, 'checked', false);
		jsmImportSet('playgroundName_' + key, 'disabled', true);
		jsmImportSet('playgroundShortname_' + key, 'disabled', true);
	}
	else if (datatype==5){ // Event-Selector
		jsmImportSet('chooseEvent_' + key, 'checked', false);
		jsmImportSet('selectEvent_' + key, 'checked', false);
		jsmImportSet('createEvent_' + key, 'checked', false);
		jsmImportSet('eventName_' + key, 'disabled', true);
	}
	else if (datatype==6){ // Position-Selector
		jsmImportSet('choosePosition_' + key, 'checked', false);
		jsmImportSet('selectPosition_' + key, 'checked', false);
		jsmImportSet('createPosition_' + key, 'checked', false);
		jsmImportSet('positionName_' + key, 'disabled', true);
	}
	else if (datatype==7){ // ParentPosition-Selector
		jsmImportSet('chooseParentPosition_' + key, 'checked', false);
		jsmImportSet('selectParentPosition_' + key, 'checked', false);
		jsmImportSet('createParentPosition_' + key, 'checked', false);
		jsmImportSet('parentPositionName_' + key, 'disabled', true);
	}
	else if (datatype==8){ // Statistic-Selector
		jsmImportSet('chooseStatistic_' + key, 'checked', false);
		jsmImportSet('selectStatistic_' + key, 'checked', false);
		jsmImportSet('createStatistic_' + key, 'checked', false);
		jsmImportSet('statisticName_' + key, 'disabled', true);
	}
	else if (datatype==9){ // Club&Team-Selector
		// For now do nothing
	}
	else if (datatype==10){ // New Club-Selector
		// For now do nothing
	}
	//alert(datatype + "-" + recordid + "-" + key + "-" + selector + "-" + box);
	const query='index.php?option=com_sportsmanagement'
		+ '&tmpl=component'
		+ '&view=jlxmlimports'
		+ '&task=jlxmlimport.select'
		+ '&type=' + encodeURIComponent(datatype)
		+ '&id=' + encodeURIComponent(key);

	// Center the popup on the screen
	const popupWidth = 400;
	const popupHeight = 400;
	const screenWidth = screen.availWidth;
	const screenHeight = screen.availHeight;
	const selectWindow=window.open(query,'teamSelectWindow','width='+popupWidth+',height='+popupHeight+',scrollbars=yes,resizable=yes');
	if (!selectWindow) { return false; }
	selectWindow.moveTo((screenWidth-popupWidth)/2, (screenHeight-popupHeight)/2);
	selectWindow.focus();

	return false;
}

// When the radiobutton for club/team or club selection is pressed while 
// there are no clubs/teams, this function will restore to the imported values.
function resetToImportValues(key,datatype)
{
	if (datatype==10)
	{
		var adminform = document.forms['adminForm'];
		adminform['dbClubID_'+key].value = adminform['matching_ClubID_'+key].value;
		adminform['dbTeamID_'+key].value = adminform['matching_TeamID_'+key].value;
		adminform['dbTeamName_'+key].value = adminform['impTeamName_'+key].value;
		adminform['dbClubCountry_'+key].value = adminform['impClubCountry_'+key].value;
		adminform['dbClubName_'+key].value = adminform['impClubName_'+key].value;
	}
}

// Upon selection of a club and team in the popup, the appropriate input fields in the main
// import window are set properly and the popup is closed.
function insertClubAndTeam(anId)
{
	myteamID=this.document.selectorForm.teamID.value;
	var adminform = opener.document.forms['adminForm'];
	adminform['dbTeamID_'+anId].value=myteamID;
	adminform['matching_TeamID_'+anId].value=myteamID;
	adminform['dbTeamName_'+anId].value=stripslashes(clubsteams[myteamID].teamname);
	adminform['dbClubCountry_'+anId].value=stripslashes(clubsteams[myteamID].country);
	adminform['dbClubName_'+anId].value=stripslashes(clubsteams[myteamID].clubname);
	adminform['matching_ClubID_'+anId].value=stripslashes(clubsteams[myteamID].clubid);
	adminform['dbClubID_'+anId].value=stripslashes(clubsteams[myteamID].clubid);
	adminform['teamShortname_'+anId].disabled=true;
	adminform['teamMiddleName_'+anId].disabled=true;
	adminform['teamInfo_'+anId].disabled=true;
	adminform['matching_TeamID_'+anId].disabled=true;
	adminform['teamID_'+anId].disabled=true;
	adminform['dbTeamID_'+anId].disabled=false;
	adminform['teamFileID_'+anId].disabled=true;
	adminform['teamName_'+anId].disabled=true;
	adminform['dbClubID_'+anId].disabled=false;
	adminform['clubID_'+anId].disabled=true;
	adminform['clubFileID_'+anId].disabled=true;
	adminform['clubName_'+anId].disabled=true;
	adminform['clubCountry_'+anId].disabled=true;
	adminform['dbClubPlaygroundID_'+anId].disabled=false;	
	
	opener.focus();
	window.close();
	return false;
}

// Upon selection of a team in the popup, the appropriate input fields in the main 
// import window are set properly and the popup is closed.
function insertNewClub(anId)
{
	myclubID=this.document.selectorForm.clubID.value;
	var adminform = opener.document.forms['adminForm']; 
	
	adminform['matching_ClubID_'+anId].value=myclubID;
	adminform['dbClubID_'+anId].disabled=false;
	adminform['clubID_'+anId].disabled=true;
	adminform['clubFileID_'+anId].disabled=true;
	adminform['clubName_'+anId].disabled=true;
	adminform['clubCountry_'+anId].disabled=true;
	adminform['dbClubPlaygroundID_'+anId].disabled=false;	
	adminform['dbClubID_'+anId].value=myclubID;
	adminform['dbClubCountry_'+anId].value=stripslashes(clubs[myclubID].country);
	adminform['dbClubName_'+anId].value=stripslashes(clubs[myclubID].name);
	adminform['dbTeamName_'+anId].value = adminform['impTeamName_'+anId].value;
	
	opener.focus();
	window.close();
	return false;
}
