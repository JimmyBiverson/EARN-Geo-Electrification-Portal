const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const root = __dirname + '/../public/';
const context = {document:{querySelector:()=>null}};
vm.runInNewContext(fs.readFileSync(root+'atlas.js','utf8'), context);
const units = require(root+'map-data/north/districts.json').features;
const atlas = require(root+'map-data/north/atlas.json');
const {containing} = context;
assert.equal(units.length,41);
const found = new Set();
const totals = new Map();
let count=0;
for (const [x,y] of atlas.places) {
    const unit=containing(units,x,y);
    if(unit){found.add(unit.properties.file);count++;const name=unit.properties.name;totals.set(name,(totals.get(name)||0)+1);}
}
assert.equal(found.size,units.length);
const unit=containing(units,32.304427,2.770239);
assert.equal(unit.properties.name,'Gulu City');
const city = require(root+'map-data/north/'+unit.properties.file+'.json');
assert.equal(containing(city.parish,32.304427,2.770239).properties.name,'Vanguard Ward');
for(const f of units) assert.ok(fs.existsSync(root+'map-data/north/'+f.properties.file+'.json'));
for(const file of ['atlas.json','districts.json','distribution.json'])assert.ok(fs.readFileSync(root+'map-data/north/'+file).equals(fs.readFileSync(root+'../../app/assets/'+file)));
console.log({units:found.size,placesInside:count,lines:atlas.lines.length,assets:atlas.assets.length});

const distribution = require(root+'map-data/north/distribution.json');
assert.ok(distribution.lines.some(r=>r[1]==='Operational'));
assert.ok(distribution.lines.some(r=>r[1]==='Proposed'));
const [volts, , , path] = distribution.lines.find(r => r[1] === 'Operational');
assert.ok(context.nearestReference({earnNetwork: [{path, volts}]}, ...path[0]).endsWith(' 0 m'));
console.log(Object.keys(distribution.coverage).filter(k=>distribution.coverage[k]===0));

if(process.argv.includes('--report')){
    const rows = [
        '# Northern Uganda map coverage',
        '',
        'The 38 districts and three cities below are the complete reference catalogue. Confirm the EARN target list with MEMD before reporting programme totals.',
        '',
        'Place counts assign each named OpenStreetMap point to its first matching polygon, with cities first. The line column counts merged 2023 operational geometries that intersect each polygon. One geometry may cross several areas. A zero means the layer has no matching geometry. It does not establish the absence of electricity.',
        '',
        'Sources include [GIZ and Uganda ESGWG distribution lines](https://energydata.info/dataset/distribution-lines-2023) under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/), [OpenStreetMap contributors](https://www.openstreetmap.org/copyright) via [Geofabrik Uganda](https://download.geofabrik.de/africa/uganda.html) and the [administrative reference](https://data.mnwll.tech/data). The distribution features were reprojected, clipped and merged. The original GeoJSON SHA-256 is '+distribution.sha256+'.',
        '',
        '| District or city | Named points | 2023 operational lines intersecting |',
        '|---|---:|---:|',
    ];
    for(const name of [...totals.keys()].sort()){
        rows.push('| '+name+' | '+totals.get(name)+' | '+distribution.coverage[name]+' |');
    }
    fs.writeFileSync(root+'../../MAP-COVERAGE.md',rows.join('\n')+'\n');
}
