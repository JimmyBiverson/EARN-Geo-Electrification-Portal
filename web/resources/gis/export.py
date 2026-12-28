# Stream a role-filtered collection from Laravel through GDAL. Never accept paths from clients.
import io, json, sys, zipfile, tempfile
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'storage/proj-tools'))
import numpy as np
import pyogrio
import shapely
from shapely.geometry import MultiPolygon, shape

def convert(data,fmt,out,layer):
    driver={'gpkg':'GPKG','shp':'ESRI Shapefile','gdb':'OpenFileGDB'}[fmt]
    features=data['features']
    fields=list(dict.fromkeys(key for feature in features for key in feature['properties']))
    names={'estimated_scale':'est_scale','earn_component':'component','outcome_reason':'reason'} if fmt=='shp' else {}
    columns=[]
    for field in fields:
        values=[f['properties'].get(field) for f in features]
        if any(isinstance(v,(int,float)) for v in values) and all(v is None or isinstance(v,(int,float)) for v in values):
            columns.append(np.asarray(values,dtype='float64'))
        else:
            values=[None if v is None else str(v) for v in values]
            if fmt=='shp' and any(len((v or '').encode('utf8'))>254 for v in values):
                raise ValueError('DBF field exceeds 254 bytes')
            columns.append(np.asarray(values,dtype=object))
    shapes=[shape(f['geometry']) for f in features]
    kinds={feature.geom_type for feature in shapes}
    if kinds == {'Polygon', 'MultiPolygon'}:
        shapes=[MultiPolygon([feature]) if feature.geom_type == 'Polygon' else feature for feature in shapes]
    geometry=np.asarray([shapely.to_wkb(feature) for feature in shapes],dtype=object)
    with tempfile.TemporaryDirectory() as tmp:
        folder=Path(tmp)
        path=folder/(layer+'.'+fmt)
        pyogrio.raw.write(path,geometry,columns,[names.get(k,k) for k in fields],driver=driver,layer=layer,crs='EPSG:4326',geometry_type=shapes[0].geom_type,encoding='UTF-8')
        if pyogrio.read_info(path,layer=layer)['features']!=len(features):
            raise RuntimeError('Unexpected output count')
        if fmt=='gpkg':
            out.write(path.read_bytes())
        else:
            archive = io.BytesIO()
            with zipfile.ZipFile(archive,'w',compression=zipfile.ZIP_DEFLATED) as z:
                for file in folder.rglob('*'):
                    if file.is_file():z.write(file,file.relative_to(folder).as_posix())
            out.write(archive.getvalue())

if __name__=='__main__':
    convert(json.load(sys.stdin.buffer),sys.argv[1],sys.stdout.buffer,sys.argv[2])
