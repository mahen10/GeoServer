<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Visualisasi: {{ $peta->nama_peta }}</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        body { margin: 0; padding: 0; font-family: 'Segoe UI', sans-serif; }
        #map { height: 100vh; width: 100vw; }

        .back-panel { 
            position: absolute; top: 10px; left: 50px; z-index: 1000; 
            background: white; padding: 15px; border-radius: 8px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.2); 
        }
        .back-panel h2 { margin: 0 0 5px 0; font-size: 18px; color: #2c3e50; }
        .back-panel a { text-decoration: none; color: #3498db; font-weight: bold; font-size: 14px; }

        /* ── Popup Styling ── */
        .leaflet-popup-content-wrapper {
    border-radius: 10px !important;
    padding: 0 !important;
    overflow: hidden;
    box-shadow: 0 4px 20px rgba(0,0,0,0.25) !important;
    min-width: 420px !important;   /* ← lebar minimum popup */
}
.popup-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.popup-table td { padding: 8px 14px; border-bottom: 1px solid #f0f0f0; vertical-align: top; line-height: 1.5; }
.popup-table td.key {
    font-weight: 600;
    color: #555;
    background: #f8f9fa;
    width: 45%;           /* ← kolom key lebih lebar */
    min-width: 150px;     /* ← tidak terpotong */
    white-space: nowrap;
}
.popup-body { max-height: 380px; overflow-y: auto; overflow-x: hidden; }  /* ← lebih tinggi */
        .leaflet-popup-content {
            margin: 0 !important;
            width: 100% !important;
        }
        .leaflet-popup-tip-container { margin-top: -1px; }

        .popup-header {
            background: linear-gradient(135deg, #2c3e50, #3498db);
            color: white;
            padding: 9px 13px;
            font-size: 13px;
            font-weight: bold;
            display: flex;
            align-items: center;
            gap: 6px;
            letter-spacing: 0.3px;
        }

        .popup-body {
            max-height: 260px;
            overflow-y: auto;
            overflow-x: hidden;
        }
        .popup-body::-webkit-scrollbar { width: 4px; }
        .popup-body::-webkit-scrollbar-thumb { background: #ccc; border-radius: 4px; }

        .popup-grup-header {
            background: #e8f4fd;
            color: #1a6fa0;
            font-size: 11px;
            font-weight: 700;
            padding: 4px 10px;
            border-top: 1px solid #d0e8f7;
            letter-spacing: 0.4px;
        }

        .popup-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }
        .popup-table tr:last-child td { border-bottom: none; }
        .popup-table td {
            padding: 5px 10px;
            border-bottom: 1px solid #f0f0f0;
            vertical-align: top;
            line-height: 1.4;
        }
        .popup-table td.key {
            font-weight: 600;
            color: #555;
            background: #f8f9fa;
            width: 40%;
            white-space: nowrap;
        }
        .popup-table td.val {
            color: #222;
            word-break: break-word;
        }

        .popup-empty, .popup-loading, .popup-error {
            padding: 14px 12px;
            font-size: 12px;
            text-align: center;
        }
        .popup-empty  { color: #999; }
        .popup-loading{ color: #888; }
        .popup-error  { color: #e74c3c; }

        .popup-fitur-label {
            background: #eaf3fb;
            color: #2980b9;
            font-size: 11px;
            font-weight: bold;
            padding: 4px 10px;
            border-top: 1px solid #d6eaf8;
        }
    </style>
</head>
<body>

    <div class="back-panel">
        <h2>{{ $peta->nama_peta }}</h2>
        <a href="{{ route('upload.index') }}">⬅️ Kembali ke Dashboard</a>
    </div>

    <div id="map"></div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>

    // ── 1. Inisiasi Peta ──
    var map = L.map('map').setView([0, 118], 5);

    // ── 2. Basemap ──
    var osm = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap contributors'
    }).addTo(map);

    var satellite = L.tileLayer('https://mt1.google.com/vt/lyrs=s&x={x}&y={y}&z={z}', {
        attribution: '© Google Satellite'
    });

    // ── 3. Layer WMS ──
    var namaLayer = 'webgis_project:{{ $peta->nama_tabel_postgis }}';

    var layerUtama = L.tileLayer.wms("http://localhost:8080/geoserver/webgis_project/wms", {
        layers: namaLayer,
        format: 'image/png',
        transparent: true,
        version: '1.1.0',
        zIndex: 1000
    }).addTo(map);

    // ── 4. Auto Zoom ke Bbox Layer ──
    fetch("/proxy/geoserver?SERVICE=WMS&VERSION=1.1.0&REQUEST=GetCapabilities")
        .then(function(r) { return r.text(); })
        .then(function(text) {
            var xml    = new DOMParser().parseFromString(text, "text/xml");
            var layers = xml.querySelectorAll("Layer > Name");

            layers.forEach(function(nameEl) {
                if (nameEl.textContent.trim() !== namaLayer) return;

                var layerEl = nameEl.parentElement;
                var bbox    = layerEl.querySelector("LatLonBoundingBox")
                           || layerEl.querySelector("EX_GeographicBoundingBox");
                if (!bbox) return;

                var minx, miny, maxx, maxy;
                if (bbox.tagName === "LatLonBoundingBox") {
                    minx = parseFloat(bbox.getAttribute("minx"));
                    miny = parseFloat(bbox.getAttribute("miny"));
                    maxx = parseFloat(bbox.getAttribute("maxx"));
                    maxy = parseFloat(bbox.getAttribute("maxy"));
                } else {
                    minx = parseFloat(bbox.querySelector("westBoundLongitude").textContent);
                    miny = parseFloat(bbox.querySelector("southBoundLatitude").textContent);
                    maxx = parseFloat(bbox.querySelector("eastBoundLongitude").textContent);
                    maxy = parseFloat(bbox.querySelector("northBoundLatitude").textContent);
                }
                map.fitBounds([[miny, minx], [maxy, maxx]]);
            });
        })
        .catch(function(err) {
            console.warn("Gagal ambil bbox:", err);
        });

    // ── 5. Layer Control ──
    L.control.layers(
        { "OpenStreetMap": osm, "Satelit": satellite },
        {},
        { collapsed: false }
    ).addTo(map);

    map.on('baselayerchange', function() { layerUtama.bringToFront(); });


    // ════════════════════════════════════════════════════
    //  POPUP METADATA — GetFeatureInfo via Proxy Laravel
    // ════════════════════════════════════════════════════

    // Label ramah pengguna untuk nama kolom teknis
    var labelKolom = {
        'namobjek'   : 'Nama Objek',
        'namobj'     : 'Nama Wilayah',
        'fcode'      : 'Kode Fitur',
        'remark'     : 'Keterangan',
        'metadata'   : 'Metadata',
        'srs_id'     : 'Sistem Referensi',
        'kdbbps'     : 'Kode Batas BPS',
        'kdcbps'     : 'Kode Kecamatan BPS',
        'kdcpum'     : 'Kode Kecamatan',
        'kdebps'     : 'Kode Desa BPS',
        'kdepum'     : 'Kode Desa',
        'kdpbps'     : 'Kode Kabupaten BPS',
        'kdppum'     : 'Kode Kabupaten',
        'kdpkab'     : 'Kode Kab. (PKab)',
        'wadmkc'     : 'Kecamatan',
        'wadmkd'     : 'Desa / Kelurahan',
        'wadmkk'     : 'Kabupaten / Kota',
        'wadmpr'     : 'Provinsi',
        'wiadkc'     : 'Kode Wil. Kecamatan',
        'wiadkk'     : 'Kode Wil. Kota',
        'wiadpr'     : 'Kode Wil. Provinsi',
        'wiadkd'     : 'Kode Wil. Desa',
        'luaswh'     : 'Luas Wilayah (m²)',
        'shape_leng' : 'Panjang Batas',
        'shape_area' : 'Luas Area',
        'tipadm'     : 'Tipe Administrasi',
        'uupp'       : 'Sumber Data',
    };

    // Pengelompokan kolom
    var grupKolom = {
        '🏘️ Identitas Wilayah'  : ['namobj','namobjek','wadmkd','wadmkc','wadmkk','wadmpr'],
        '🔢 Kode Administrasi'  : ['fcode','kdppum','kdpkab','kdcpum','kdepum','kdpbps','kdcbps','kdebps','kdbbps'],
        '📐 Ukuran & Referensi' : ['tipadm','luaswh','shape_leng','shape_area','srs_id'],
        'ℹ️ Informasi Lain'     : ['remark','metadata','uupp','wiadkc','wiadkk','wiadpr','wiadkd'],
    };

    // Kolom yang disembunyikan
    var skipKolom = ['geom','geometry','the_geom','wkb_geometry','ogc_fid','gid'];

    // Konversi nama kolom teknis → label
    function getLabel(key) {
        return labelKolom[key.toLowerCase()] ||
               key.replace(/_/g, ' ').replace(/\b\w/g, function(c){ return c.toUpperCase(); });
    }

    // Bangun HTML popup dari fitur GeoJSON
    function buildPopupHTML(features) {
        if (!features || features.length === 0) {
            return '<div class="popup-empty">⚠️ Tidak ada data di titik ini.</div>';
        }

        var html = '';

        features.forEach(function(feature, idx) {
            var props = feature.properties;

            if (features.length > 1) {
                html += '<div class="popup-fitur-label">▸ Fitur #' + (idx + 1) + '</div>';
            }

            var sudahRender = [];

            // Render per grup
            for (var namaGrup in grupKolom) {
                var kolomGrup = grupKolom[namaGrup];
                var adaIsi = kolomGrup.filter(function(k) {
                    return props.hasOwnProperty(k) && props[k] !== null && props[k] !== '';
                });
                if (adaIsi.length === 0) continue;

                html += '<div class="popup-grup-header">' + namaGrup + '</div>';
                html += '<table class="popup-table">';

                adaIsi.forEach(function(key) {
                    var val = props[key];
                    if (typeof val === 'number' && !Number.isInteger(val)) {
                        val = val.toLocaleString('id-ID', { maximumFractionDigits: 4 });
                    }
                    html += '<tr>'
                         +  '<td class="key">' + getLabel(key) + '</td>'
                         +  '<td class="val">' + val + '</td>'
                         +  '</tr>';
                    sudahRender.push(key);
                });

                html += '</table>';
            }

            // Sisa kolom yang belum di-render
            var sisaKey = Object.keys(props).filter(function(k) {
                return skipKolom.indexOf(k.toLowerCase()) === -1 && sudahRender.indexOf(k) === -1;
            });

            if (sisaKey.length > 0) {
                html += '<div class="popup-grup-header">📋 Data Lainnya</div>';
                html += '<table class="popup-table">';
                sisaKey.forEach(function(key) {
                    var val = props[key];
                    if (val === null || val === '' || val === undefined) {
                        val = '<span style="color:#bbb">—</span>';
                    }
                    html += '<tr>'
                         +  '<td class="key">' + getLabel(key) + '</td>'
                         +  '<td class="val">' + val + '</td>'
                         +  '</tr>';
                });
                html += '</table>';
            }

            if (idx < features.length - 1) {
                html += '<div style="height:4px; background:#eaf3fb;"></div>';
            }
        });

        return html;
    }

    // Rakit URL GetFeatureInfo → lewat proxy Laravel
    function getFeatureInfoUrl(map, layer, latlng) {
        var point  = map.latLngToContainerPoint(latlng, map.getZoom()),
            size   = map.getSize(),
            bounds = map.getBounds(),
            sw     = bounds.getSouthWest(),
            ne     = bounds.getNorthEast();

        var params = new URLSearchParams({
            request      : 'GetFeatureInfo',
            service      : 'WMS',
            srs          : 'EPSG:4326',
            styles       : '',
            version      : '1.1.1',
            format       : 'image/png',
            bbox         : sw.lng+','+sw.lat+','+ne.lng+','+ne.lat,
            height       : size.y,
            width        : size.x,
            layers       : layer.options.layers,
            query_layers : layer.options.layers,
            info_format  : 'application/json',
            feature_count: 5,
            x            : Math.round(point.x),
            y            : Math.round(point.y)
        });

        return '/proxy/geoserver?' + params.toString();
    }

    // Event klik peta → tampilkan popup
    map.on('click', function(e) {
        var url = getFeatureInfoUrl(map, layerUtama, e.latlng);
        if (!url) return;

var popup = L.popup({ maxWidth: 520, minWidth: 420, autoPan: true, autoPanPadding: [40, 40] })
            .setLatLng(e.latlng)
            .setContent(
                '<div class="popup-header">📍 Informasi Wilayah</div>'
              + '<div class="popup-loading">⏳ Memuat data...</div>'
            )
            .openOn(map);

        fetch(url)
            .then(function(response) {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.json();
            })
            .then(function(data) {
                var bodyHTML = buildPopupHTML(data.features || []);
                popup.setContent(
                    '<div class="popup-header">📍 Informasi Wilayah</div>'
                  + '<div class="popup-body">' + bodyHTML + '</div>'
                );
            })
            .catch(function(err) {
                popup.setContent(
                    '<div class="popup-header">📍 Informasi Wilayah</div>'
                  + '<div class="popup-error">❌ Gagal memuat data.<br>'
                  + '<span style="color:#aaa; font-size:11px;">' + err.message + '</span></div>'
                );
                console.error('GetFeatureInfo error:', err);
            });
    });

    </script>
</body>
</html>