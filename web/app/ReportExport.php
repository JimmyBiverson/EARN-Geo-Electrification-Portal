<?php

namespace App;

use Illuminate\Http\Response;
use Symfony\Component\Process\Process;
use ZipArchive;

final class ReportExport
{
    public static function vector(string $format, array $features): Response
    {
        abort_unless(in_array($format, ['gpkg', 'shp', 'gdb'], true), 404);
        abort_if(! $features, 422, 'No point features in this selection.');
        if ($format === 'shp') {
            foreach ($features as $feature) {
                foreach ($feature['properties'] as $value) {
                    abort_if(is_string($value) && strlen($value) > 254, 422, 'A value exceeds the shapefile field limit. Choose GeoPackage.');
                }
            }
        }
        $process = new Process([config('survey.gis_python'), base_path('resources/gis/export.py'), $format], base_path());
        $process->setInput(json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_THROW_ON_ERROR));
        $process->setTimeout(90);
        $process->run();
        abort_unless($process->isSuccessful() && $process->getOutput() !== '', 503, 'GIS export unavailable. Check the server GDAL installation.');
        $zip = $format !== 'gpkg';

        return response($process->getOutput(), 200, [
            'Content-Type' => $zip ? 'application/zip' : 'application/geopackage+sqlite3',
            'Content-Disposition' => 'attachment; filename="earn-reports.'.$format.($zip ? '.zip' : '').'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function kmz(string $kml): Response
    {
        $file = tempnam(sys_get_temp_dir(), 'earn');
        try {
            $archive = new ZipArchive;
            abort_unless($archive->open($file, ZipArchive::OVERWRITE) === true, 503);
            $archive->addFromString('doc.kml', $kml);
            abort_unless($archive->close(), 503);

            return response(file_get_contents($file), 200, [
                'Content-Type' => 'application/vnd.google-earth.kmz',
                'Content-Disposition' => 'attachment; filename="earn-reports.kmz"',
                'Cache-Control' => 'private, no-store',
            ]);
        } finally {
            unlink($file);
        }
    }
}
