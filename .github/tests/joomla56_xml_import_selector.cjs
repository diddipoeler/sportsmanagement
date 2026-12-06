// Exercise the actual browser selector script in a minimal DOM fixture.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('admin/assets/js/jlxmlimport-selector.js', 'utf8');
const main = fs.readFileSync('admin/assets/js/jlxmlimports.js', 'utf8');
assert.doesNotMatch(main, /\beval\s*\(/);
for (const [type, kind, selectName] of [
    ['1','Team','teamID'], ['2','Club','clubID'], ['3','Person','personID'],
    ['4','Playground','playgroundID'], ['5','Event','eventID'],
    ['6','Position','positionID'], ['7','ParentPosition','parentPositionID'],
    ['8','Statistic','statisticID'], ['9','Team','teamID'], ['10','Club','clubID']
]) {
    const fields = new Map();
    for (const name of ['db'+kind+'ID','choose'+kind,'dbPersonLastname','dbPersonFirstname',
        'dbPersonNickname','dbPersonBirthday','dbTeamName','matching_TeamID','matching_ClubID',
        'dbClubID','dbClubName','dbClubCountry','dbPlaygroundName','dbEventName','dbPositionName',
        'dbParentPositionName','dbStatisticName','impClubName','impClubCountry','impTeamName']) {
        fields.set(name+'_0', {value:'',checked:false,disabled:true});
    }
    const form = {elements:{namedItem:n=>fields.get(n)??null}};
    let handler, closed = false;
    const select = {value:'0',addEventListener:(event,fn)=>{if(event==='change')handler=fn;}};
    const popup = {elements:{namedItem:n=>n===selectName?select:null},addEventListener(){}};
    const description = {textContent:''};
    const data = {type,record:'0',rows:{'7':{name:"O'Neil <test>",lastname:"O'Neil",firstname:'Anna',
        country:'DEU',clubid:'4',clubname:'Club',teamname:'Team',clubID:'4'}}};
    const parent = {closed:false,document:{forms:{namedItem:()=>form},getElementById:()=>null},focus(){}};
    const document = {readyState:'complete',getElementById:id=>({
        'jsm-xml-selector-data':{textContent:JSON.stringify(data)},'jsm-xml-selector':popup,description
    })[id]??null};
    vm.runInNewContext(source,{document,window:{opener:parent,close(){closed=true;}},console});
    assert.equal(typeof handler,'function',type);
    handler();
    assert.equal(closed,false,'placeholder must not close');
    select.value='999';
    handler();
    assert.equal(closed,false,'unknown ID must not close');
    select.value='7';
    handler();
    assert.equal(fields.get('db'+kind+'ID_0').value,'7',type);
    assert.equal(closed,true,type);
    if(type==='3')assert.equal(fields.get('dbPersonLastname_0').value,"O'Neil");
}
console.log('All ten XML import selector fixtures passed.');
