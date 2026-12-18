const fs = require('node:fs');
const path = require('node:path');

const [input, output] = process.argv.slice(2);
if (!input || !output) {
    throw new Error('Usage: node build-map-reference.cjs <source-directory> <output-directory>');
}
fs.mkdirSync(output, { recursive: true });

const read = name => JSON.parse(fs.readFileSync(path.join(input, name + '.geojson'), 'utf8')).features;
const write = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data) + '\n');
const collection = features => ({ type: 'FeatureCollection', features });
const inNorth = feature => feature.properties.region_id === 'region:northern';
const round = value => Math.round(value * 100000) / 100000;

function geometryWithBounds(feature, properties) {
    const bbox = [180, 90, -180, -90];
    function trim(coordinates) {
        if (typeof coordinates[0] !== 'number') return coordinates.map(trim);
        const [x, y] = coordinates;
        bbox[0] = Math.min(bbox[0], x);
        bbox[1] = Math.min(bbox[1], y);
        bbox[2] = Math.max(bbox[2], x);
        bbox[3] = Math.max(bbox[3], y);
        return [round(x), round(y)];
    }
    const coordinates = trim(feature.geometry.coordinates);
    return { type: 'Feature', properties, bbox, geometry: { type: feature.geometry.type, coordinates } };
}

const northernUnits = [...read('cities'), ...read('districts')].filter(inNorth);
const records = new Map(northernUnits.map(({ properties: p }) => [
    p.id, { name: p.name, county: [], subcounty: [], parish: [], places: [], villagesByParish: {} },
]));
const districtByName = new Map([...records].map(([id, record]) => [record.name.toLowerCase(), id]));
const parishDistrict = new Map();
for (const [level, source] of [['county', 'counties'], ['subcounty', 'subcounties'], ['parish', 'parishes']]) {
    for (const feature of read(source).filter(inNorth)) {
        const p = feature.properties;
        if (!records.has(p.district_id)) continue;
        records.get(p.district_id)[level].push(geometryWithBounds(feature, { id: p.id, name: p.name }));
        if (level === 'parish') parishDistrict.set(p.id, p.district_id);
    }
}

const villages = fs.readFileSync(path.join(input, 'villages.csv'), 'utf8').split(/\r?\n/);
for (const line of villages) {
    if (!line.includes(',Northern,')) continue;
    const [, region, , district, county, , subcounty, parish, village, , parishId] =
        [...line.matchAll(/(?:^|,)(?:"((?:[^"]|"")*)"|([^",]*))/g)].map(match =>
            match[1] !== undefined ? match[1].replaceAll('""', '"') : match[2],
        );
    if (region !== 'Northern' || !district) continue;
    const key = parishDistrict.get(parishId) ?? districtByName.get(district.toLowerCase());
    const record = records.get(key);
    if (!record) continue;
    if (!record.parishIndex) record.parishIndex = new Map();
    const group = JSON.stringify([county, subcounty, parish]);
    if (!record.parishIndex.has(group)) {
        const place = { district: record.name, county, subcounty, parish, villages: [] };
        record.places.push(place);
        record.parishIndex.set(group, place);
    }
    const choices = record.parishIndex.get(group).villages;
    if (village && !choices.includes(village)) choices.push(village);
    if (parishId && village) {
        const choicesByParish = record.villagesByParish[parishId] ??= [];
        if (!choicesByParish.includes(village)) choicesByParish.push(village);
    }
}

const areas = northernUnits.map(feature => {
    const p = feature.properties;
    const file = p.id.replace(':', '-');
    const { parishIndex, ...record } = records.get(p.id);
    write(file, record);
    return geometryWithBounds(feature, { name: p.name, file, kind: p.id.split(':')[0], subregion: p.subregion_id });
});
const region = read('regions').find(feature => feature.properties.id === 'region:northern');
write('districts', collection(areas));
write('region', collection([geometryWithBounds(region, { name: 'Northern Uganda' })]));

