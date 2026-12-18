# Decode Terrarium elevation samples to a little-endian metre grid.
import io, struct, urllib.request, time
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from PIL import Image

def tile(pair):
    x,y=pair
    for n in range(4):
        try:
            with urllib.request.urlopen(f'https://s3.amazonaws.com/elevation-tiles-prod/terrarium/9/{x}/{y}.png',timeout=35) as r:
                img=Image.open(io.BytesIO(r.read())).convert('RGB')
            assert img.size==(256,256)
            return [r*256+g-32768 for r,g,b in img.getdata()]
        except Exception:
            if n==3: raise
            time.sleep(2**n)

# x=299..306, y=249..254. Web Mercator, 9/256 px.
grid=bytearray(2048*1536*2)
coords=[(x,y) for y in range(249,255) for x in range(299,307)]
with ThreadPoolExecutor(4) as pool:
    for (x,y),values in zip(coords,pool.map(tile,coords)):
        for row in range(256):
            start=2*((256*(y-249)+row)*2048+(x-299)*256)
            struct.pack_into('<256h',grid,start,*values[row*256:row*256+256])
out=Path(__file__).resolve().parents[2]/'public/map-data/north/elevation.bin'
out.write_bytes(grid)
print(len(grid))
