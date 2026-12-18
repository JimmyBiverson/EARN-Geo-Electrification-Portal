// Compare one interior sample per reference unit using the shipped browser code.
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const fs=require('node:fs');
const vm=require('node:vm');
const assert=require('node:assert/strict');
const cwd=path.join(__dirname,'..');
const context={document:{querySelector:()=>null}};
vm.runInNewContext(fs.readFileSync(path.join(cwd,'public/atlas.js'),'utf8'),context);
const network=require('../public/map-data/north/distribution.json').lines
  .filter(row=>row[1]==='Operational').map(([volts,,,path])=>({path,volts}));
const samples=JSON.parse(execFileSync('php',[],{cwd,input:String.raw`<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection('spatial');
$areas=$db->select("SELECT a->'properties'->>'name' AS name,ST_AsGeoJSON(ST_PointOnSurface(ST_MakeValid(ST_GeomFromGeoJSON(a->'geometry')))) AS p FROM jsonb_array_elements(?::jsonb->'features') a",[file_get_contents(public_path('map-data/north/districts.json'))]);
$out=[];
foreach($areas as $a){
  [$x,$y]=json_decode($a->p,true)['coordinates'];
  $r=App\Spatial::inspect($x,$y);
  if(!$r)throw new RuntimeException('Enable local PostGIS first');
  $out[]=[$x,$y,$r['historical']['metres']];
}
echo json_encode($out);
`}));
assert.equal(samples.length,41);
const errors=samples.map(([x,y,m])=>Math.abs(context.closestReference(network,x,y).metres-m));
console.log('Interior samples',errors.length,'mean absolute difference (m)',errors.reduce((a,b)=>a+b)/errors.length,'max (m)',Math.max(...errors));
assert.equal(context.closestReference([{path:[[32,2],[33,2]],volts:11000}],32.5,2).volts,11000);
assert.ok(Math.max(...errors)<10);
