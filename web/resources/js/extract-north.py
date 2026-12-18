# Run from repository root with pyosmium 4.4 installed.
import json, sys, osmium
from pathlib import Path

source = sys.argv[1]
folder = Path('web/public/map-data/north')
west, south, east, north = json.loads((folder/'region.json').read_text())['features'][0]['bbox']
places, assets, lines, roads = [], [], [], []
def inside(x,y):
    return west-.05 <= x <= east+.05 and south-.05 <= y <= north+.05

def point(location):
    return [round(location.lon,6),round(location.lat,6)]

def voltage(tags):
    return max((int(v) for v in tags.get('voltage','').split(';') if v.isdigit()), default=0)

# Only retain coordinates for matching ways to keep peak memory bounded.
ways = []
needed = set()
for w in osmium.FileProcessor(source, osmium.osm.WAY).with_filter(osmium.filter.KeyFilter('power','highway')):
    power = w.tags.get('power')
    road = w.tags.get('highway')
    if power not in ('line','minor_line','cable','substation','plant','transformer') and road not in ('trunk','primary','secondary','tertiary','motorway'):
        continue
    ids = [n.ref for n in w.nodes]
    if len(ids)<2: continue
    ways.append((ids,power,road,voltage(w.tags),w.tags.get('name','')))
    needed.update(ids)
locations={}
for n in osmium.FileProcessor(source, osmium.osm.NODE):
    if n.id not in needed and not len(n.tags): continue
    x,y = point(n.location)
    if not inside(x,y): continue
    if n.id in needed: locations[n.id]=[x,y]
    if not len(n.tags): continue
    place = n.tags.get('place')
    name = n.tags.get('name:en') or n.tags.get('name')
    if place in ('city','town','village','hamlet','suburb','neighbourhood','locality','isolated_dwelling') and name:
        places.append([x,y,place,name])
    power=n.tags.get('power')
    if power in ('substation','transformer','plant','tower','pole'):
        assets.append([x,y,power,name or '',voltage(n.tags)])
for ids,power,road,v,name in ways:
    if power in ('substation','plant','transformer'):
        pts = [locations[i] for i in ids if i in locations]
        if pts:
            assets.append([*pts[len(pts)//2],power,name,v])
        continue
    part=[]
    for i in ids+[None]:
        if i in locations:
            part.append(locations[i])
            continue
        if len(part)>1:
            if power in ('line','minor_line','cable'):
                lines.append([v,power,name,part])
            else:
                roads.append([road,part])
        part=[]
places.sort(key=lambda p: ['city','town','suburb','village','hamlet','neighbourhood','locality','isolated_dwelling'].index(p[2]))
data=dict(places=places,lines=lines,assets=assets,roads=roads,source=Path(source).name)
print({k:len(v) for k,v in data.items()})
assert places and lines and roads
(folder/'atlas.json').write_text(json.dumps(data,separators=(',',':')),encoding='utf8')
