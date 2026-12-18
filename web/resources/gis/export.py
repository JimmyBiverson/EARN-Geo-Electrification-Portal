# Stream a role-filtered collection from Laravel through GDAL. Never accept paths from clients.
import json, sys, zipfile, tempfile
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'storage/proj-tools'))
import numpy as np
import pyogrio
import shapely

def convert(data,fmt,out):
    driver={'gpkg':'GPKG','shp':'ESRI Shapefile','gdb':'OpenFileGDB'}[fmt]
    features=data['features']
    fields=['feature_id','title','district','subcounty','parish','status','category','estimated_scale','longitude','latitude','earn_component','outcome_reason']
    names={'estimated_scale':'est_scale','earn_component':'component','outcome_reason':'reason'} if fmt=='shp' else {}
    columns=[]
    for field in fields:
        values=[f['properties'].get(field) for f in features]
        if field in ('longitude','latitude','estimated_scale'):
            columns.append(np.asarray(values,dtype='float64'))
        else:
            if fmt=='shp' and any(len((v or '').encode('utf8'))>254 for v in values):
                raise ValueError('DBF field exceeds 254 bytes')
            columns.append(np.asarray(values,dtype=object))
    geometry=np.asarray([shapely.to_wkb(shapely.Point(f['geometry']['coordinates'])) for f in features],dtype=object)
    with tempfile.TemporaryDirectory() as tmp:
        folder=Path(tmp)
        path=folder/('reports.'+fmt)
        pyogrio.raw.write(path,geometry,columns,[names.get(k,k) for k in fields],driver=driver,layer='reports',crs='EPSG:4326',geometry_type='Point',encoding='UTF-8')
        if pyogrio.read_info(path,layer='reports')['features']!=len(features):
            raise RuntimeError('Unexpected output count')
        if fmt=='gpkg':
            out.write(path.read_bytes())
        else:
            with zipfile.ZipFile(out,'w',compression=zipfile.ZIP_DEFLATED) as z:
                for file in folder.rglob('*'):
                    if file.is_file():z.write(file,file.relative_to(folder).as_posix())

if __name__=='__main__':
    convert(json.load(sys.stdin.buffer),sys.argv[1],sys.stdout.buffer)
