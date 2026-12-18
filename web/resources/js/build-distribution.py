# python build-distribution.py <Uganda 2023 GeoJSON> [--inspect]
import sys, collections, json, hashlib
from pathlib import Path
import pyproj, shapely
from shapely.geometry import shape, LineString, MultiLineString
from pyproj.transformer import TransformerGroup, AreaOfInterest

root = Path(__file__).resolve().parents[3]
folder = root / 'web/public/map-data/north'
region = shapely.make_valid(shape(json.loads((folder/'region.json').read_text())['features'][0]['geometry']))
shapely.prepare(region)
source = Path(sys.argv[1])
transformers = TransformerGroup('EPSG:21096','EPSG:10791',always_xy=True,
                               area_of_interest=AreaOfInterest(30.7,1.35,35.1,4.3),allow_ballpark=False)
for t in transformers.transformers:
    print(t.description,t.accuracy,t.area_of_use)
transform = transformers.transformers[0]
assert 'Arc 1960 to UGRF (1)' in transform.description
print(transform.definition)
print('Wakiso control',transform.transform(448735.9276,56557.9054))
display=pyproj.Transformer.from_crs(10791,4326,always_xy=True,allow_ballpark=False)
print(display.description,display.accuracy)
assert 'UGRF to WGS 84 (1)' in display.description
if '--inspect' in sys.argv:
    sys.exit()
data = json.loads(source.read_bytes())
assert data['crs']['properties']['name'].endswith('::21096')
groups = collections.defaultdict(list)
counts = collections.Counter()
for f in data['features']:
    a=f['properties']
    g=f['geometry']
    assert g['type'] in ('LineString','MultiLineString')
    for pts in g['coordinates'] if g['type']=='MultiLineString' else [g['coordinates']]:
        if len(pts)<2 or max(p[1] for p in pts)<140000: continue
        xs,ys=transform.transform([p[0] for p in pts],[p[1] for p in pts],errcheck=True)
        xs,ys=display.transform(xs,ys,errcheck=True)
        line=LineString(zip(xs,ys))
        if not region.intersects(line): continue
        key=(str(a['VOLTAGE']),a['Status'])
        clipped=line if region.contains(line) else region.intersection(line)
        for part in shapely.get_parts(clipped):
            if part.geom_type=='LineString' and part.length>0:
                groups[key].append(part)
                counts[key]+=1
print('Input segments intersecting the north',counts)
rows=[]
for (kv,status),parts in groups.items():
    merged=shapely.line_merge(MultiLineString(parts))
    for geom in shapely.get_parts(merged):
        coords=[[round(x,6),round(y,6)] for x,y in geom.coords]
        if len(set(map(tuple,coords)))>=2:
            rows.append([int(kv)*1000 if kv.isdigit() else 0,status,kv,coords])
assert rows
units=json.loads((folder/'districts.json').read_text())['features']
live=shapely.STRtree([LineString(r[3]) for r in rows if r[1]=='Operational'])
coverage={f['properties']['name']:len(live.query(shapely.make_valid(shape(f['geometry'])),predicate='intersects')) for f in units}
print('Operational intersections',coverage)
result=dict(lines=rows,source='GIZ / Uganda Energy Sector GIS Working Group 2023',license='CC BY 4.0',
            url='https://energydata.info/dataset/distribution-lines-2023',
            changes='Reprojected, clipped to Northern Uganda, merged by voltage and status, rounded to six decimals',
            sha256=hashlib.sha256(source.read_bytes()).hexdigest(),operation=[transform.definition,display.description],
            operation_accuracy_m=[transform.accuracy,display.accuracy],coverage=coverage)
out=json.dumps(result,separators=(',',':')).encode()
print('Output',len(rows),len(out))
for target in [folder,root/'app/assets']:
    (target/'distribution.json').write_bytes(out)
