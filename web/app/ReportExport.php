<?php

namespace App;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\Process;
use ZipArchive;

final class ReportExport
{
    public static function vector(string $format, array $features, string $layer = 'reports'): Response
    {
        abort_unless(in_array($format, ['gpkg', 'shp', 'gdb'], true), 404);
        abort_if(! $features, 422, 'No features in this selection.');
        if ($format === 'shp') {
            foreach ($features as $feature) {
                foreach ($feature['properties'] as $value) {
                    abort_if(is_string($value) && strlen($value) > 254, 422, 'A value exceeds the shapefile field limit. Choose GeoPackage.');
                }
            }
        }
        $process = new Process([config('survey.gis_python'), base_path('resources/gis/export.py'), $format, $layer], base_path());
        $process->setInput(json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_THROW_ON_ERROR));
        $process->setTimeout(90);
        $process->run();
        abort_unless($process->isSuccessful() && $process->getOutput() !== '', 503, 'GIS export unavailable. Check the server GDAL installation.');
        $zip = $format !== 'gpkg';

        return response($process->getOutput(), 200, [
            'Content-Type' => $zip ? 'application/zip' : 'application/geopackage+sqlite3',
            'Content-Disposition' => 'attachment; filename="earn-'.$layer.'.'.$format.($zip ? '.zip' : '').'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function layer(string $format, string $layer, array $features): Response
    {
        $headers = ['Content-Disposition' => 'attachment; filename="earn-'.$layer.'.'.$format.'"'];
        if (in_array($format, ['gpkg', 'gdb', 'shp'], true)) {
            return self::vector($format, $features, $layer);
        }
        if ($format === 'geojson') {
            return response(json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_THROW_ON_ERROR), 200,
                $headers + ['Content-Type' => 'application/geo+json']);
        }
        if ($format === 'csv') {
            return response()->stream(function () use ($features): void {
                $file = fopen('php://output', 'w');
                fputcsv($file, ['properties_json', 'geometry_geojson', 'epsg'], ',', '"', '');
                foreach ($features as $feature) {
                    fputcsv($file, [json_encode($feature['properties'], JSON_THROW_ON_ERROR),
                        json_encode($feature['geometry'], JSON_THROW_ON_ERROR), 4326], ',', '"', '');
                }
                fclose($file);
            }, 200, $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $kml = '<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document>';
        foreach ($features as $feature) {
            $properties = $feature['properties'];
            $name = self::xml((string) ($properties['name'] ?? $properties['id'] ?? $layer));
            $geometry = $feature['geometry'];
            $kml .= "<Placemark><name>$name</name><ExtendedData>";
            foreach ($properties as $key => $value) {
                if ($value !== null && is_scalar($value)) {
                    $kml .= '<Data name="'.self::xml((string) $key).'"><value>'.self::xml((string) $value).'</value></Data>';
                }
            }
            $kml .= '</ExtendedData>'.self::kmlGeometry($geometry['type'], $geometry['coordinates']).'</Placemark>';
        }
        $kml .= '</Document></kml>';

        return $format === 'kmz' ? self::kmz($kml, $layer) : response($kml, 200,
            $headers + ['Content-Type' => 'application/vnd.google-earth.kml+xml']);
    }

    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_DISALLOWED | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function kmlGeometry(string $type, array $coordinates): string
    {
        $position = static fn (array $point): string => implode(',', $point);
        $ring = static fn (array $points): string => '<LinearRing><coordinates>'.implode(' ', array_map($position, $points)).'</coordinates></LinearRing>';
        if (str_starts_with($type, 'Multi')) {
            return '<MultiGeometry>'.implode('', array_map(
                fn (array $part) => self::kmlGeometry(substr($type, 5), $part), $coordinates,
            )).'</MultiGeometry>';
        }
        if ($type === 'Polygon') {
            $xml = '<Polygon><outerBoundaryIs>'.$ring($coordinates[0]).'</outerBoundaryIs>';
            foreach (array_slice($coordinates, 1) as $hole) {
                $xml .= '<innerBoundaryIs>'.$ring($hole).'</innerBoundaryIs>';
            }

            return $xml.'</Polygon>';
        }

        abort_unless(in_array($type, ['Point', 'LineString'], true), 422);
        $text = $type === 'Point' ? $position($coordinates) : implode(' ', array_map($position, $coordinates));

        return "<$type><coordinates>$text</coordinates></$type>";
    }

    public static function kmz(string $kml, string $layer = 'reports'): Response
    {
        $file = tempnam(sys_get_temp_dir(), 'earn');
        try {
            $archive = new ZipArchive;
            abort_unless($archive->open($file, ZipArchive::OVERWRITE) === true, 503);
            $archive->addFromString('doc.kml', $kml);
            abort_unless($archive->close(), 503);

            return response(file_get_contents($file), 200, [
                'Content-Type' => 'application/vnd.google-earth.kmz',
                'Content-Disposition' => 'attachment; filename="earn-'.$layer.'.kmz"',
                'Cache-Control' => 'private, no-store',
            ]);
        } finally {
            unlink($file);
        }
    }
}
