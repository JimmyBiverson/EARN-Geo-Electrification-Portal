# Northern Uganda map coverage

[Electricity register](web/public/map-data/north/electricity-register.csv) lists the kilometres of reference geometry inside each boundary by voltage and status. PostGIS clips the lines to the administrative polygon and computes spheroidal lengths. Boundary contacts can have zero length. Do not add OSM to ESGWG or assume that all lines in a 2023 status category remain in that status. A missing category means no recorded match. Regenerate with `php resources/gis/coverage.php` inside web after a data update.

The 38 districts and three cities below are the complete reference catalogue. Confirm the EARN target list with MEMD before reporting programme totals.

Place counts assign each named OpenStreetMap point to its first matching polygon, with cities first. The line column counts merged 2023 operational geometries that intersect each polygon. One geometry may cross several areas. A zero means the layer has no matching geometry. It does not establish the absence of electricity.

Sources include [GIZ and Uganda ESGWG distribution lines](https://energydata.info/dataset/distribution-lines-2023) under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/), [OpenStreetMap contributors](https://www.openstreetmap.org/copyright) via [Geofabrik Uganda](https://download.geofabrik.de/africa/uganda.html) and the [administrative reference](https://data.mnwll.tech/data). The distribution features were reprojected, clipped and merged. The original GeoJSON SHA-256 is e3b33dc029ed7ff8548ebe2fa6cacef3f1d12a85447c4ff4c35688eb2af79147.

| District or city | Named points | 2023 operational lines intersecting |
|---|---:|---:|
| Abim | 318 | 104 |
| Adjumani | 369 | 91 |
| Agago | 921 | 158 |
| Alebtong | 605 | 112 |
| Amolatar | 325 | 61 |
| Amudat | 154 | 58 |
| Amuru | 158 | 71 |
| Apac | 391 | 222 |
| Arua | 289 | 279 |
| Arua City | 478 | 186 |
| Dokolo | 517 | 113 |
| Gulu | 84 | 230 |
| Gulu City | 60 | 200 |
| Kaabong | 381 | 53 |
| Karenga | 187 | 211 |
| Kitgum | 622 | 565 |
| Koboko | 414 | 59 |
| Kole | 489 | 164 |
| Kotido | 179 | 78 |
| Kwania | 445 | 165 |
| Lamwo | 391 | 46 |
| Lira | 542 | 532 |
| Lira City | 263 | 349 |
| Madi-Okollo | 391 | 17 |
| Maracha | 447 | 75 |
| Moroto | 167 | 186 |
| Moyo | 203 | 45 |
| Nabilatuk | 61 | 48 |
| Nakapiripirit | 94 | 203 |
| Napak | 253 | 383 |
| Nebbi | 153 | 102 |
| Nwoya | 108 | 14 |
| Obongi | 111 | 0 |
| Omoro | 177 | 242 |
| Otuke | 475 | 129 |
| Oyam | 694 | 161 |
| Pader | 744 | 171 |
| Pakwach | 466 | 58 |
| Terego | 534 | 5 |
| Yumbe | 1342 | 37 |
| Zombo | 867 | 144 |
