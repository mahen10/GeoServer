<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Peta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class PetaController extends Controller
{
    // Menampilkan halaman upload sekaligus daftar peta
    public function index()
    {
        $petas = Peta::orderBy('created_at', 'desc')->get();
        return view('upload', compact('petas'));
    }

    // Menampilkan halaman peta spesifik berdasarkan ID
    public function show($id)
    {
        // Ambil data peta yang sedang diklik
        $peta = Peta::findOrFail($id);
        
        // Ambil semua daftar peta dan kelompokkan berdasarkan kategori untuk Overlay
        $semuaPeta = Peta::all()->groupBy('kategori');
        
        return view('lihat_peta', compact('peta', 'semuaPeta'));
    }

    public function store(Request $request)
    {
        // 1. Validasi input (Pastikan kategori ikut divalidasi)
        $request->validate([
            'nama_peta' => 'required',
            'kategori'  => 'required',
            'file_zip'  => 'required|file'
        ]);

        $file = $request->file('file_zip');
        $extension = strtolower($file->getClientOriginalExtension());

        if (!in_array($extension, ['zip', 'rar'])) {
            return back()->with('error', 'Format file wajib berupa .zip atau .rar');
        }

        // 2. Simpan file
        $filename = time() . '_' . $file->getClientOriginalName();
        $compressedPath = $file->storeAs('uploads/compressed', $filename);
        $fullCompressedPath = Storage::path($compressedPath);

        $extractFolder = Storage::path('uploads/extracted/' . time());
        File::makeDirectory($extractFolder, 0755, true, true);

        // 3. Logika Ekstrak
        if ($extension === 'zip') {
            $zip = new ZipArchive;
            if ($zip->open($fullCompressedPath) === TRUE) {
                $zip->extractTo($extractFolder);
                $zip->close();
            } else {
                return back()->with('error', 'Gagal mengekstrak file ZIP.');
            }
        } elseif ($extension === 'rar') {
            $command = "unrar x -y " . escapeshellarg($fullCompressedPath) . " " . escapeshellarg($extractFolder . "/");
            shell_exec($command);
            if (count(File::allFiles($extractFolder)) === 0) {
                 return back()->with('error', 'Gagal mengekstrak RAR. File mungkin korup atau unrar belum terinstall.');
            }
        }

        // 4. Cari File SHP
        $allExtractedFiles = File::allFiles($extractFolder);
        $shpFile = null;
        foreach ($allExtractedFiles as $fileItem) {
            if (strtolower($fileItem->getExtension()) === 'shp') {
                $shpFile = $fileItem->getPathname();
                break; 
            }
        }

        if (!$shpFile) {
            return back()->with('error', 'Tidak ditemukan file .shp di dalam file zip tersebut.');
        }

        // 5. Proses PostGIS
        $tableName = 'tabel_peta_' . time();
        $sqlFile = $extractFolder . '/output.sql';
        
        $commandShp = "shp2pgsql -I -s 4326 -t 2D " . escapeshellarg($shpFile) . " public." . escapeshellarg($tableName) . " > " . escapeshellarg($sqlFile);
        shell_exec($commandShp);

        if (file_exists($sqlFile)) {
            $sqlContent = file_get_contents($sqlFile);
            DB::unprepared($sqlContent);
        } else {
            return back()->with('error', 'Alat shp2pgsql gagal menghasilkan SQL.');
        }

        // 6. Simpan Metadata ke Database Laravel
        Peta::create([
            'nama_peta'          => $request->nama_peta,
            'kategori'           => $request->kategori, // Menyimpan kategori yang dipilih
            'nama_file_zip'      => $filename,
            'nama_tabel_postgis' => $tableName
        ]);

        // 7. OTOMATISASI GEOSERVER (Sekarang mengirim 3 argumen)
        $isPublished = $this->publishToGeoServer($tableName, $request->nama_peta, $request->kategori);

        File::deleteDirectory($extractFolder);

        if ($isPublished) {
            return back()->with('success', 'Hore! Peta berhasil diupload dan otomatis tayang dengan Style ' . $request->kategori . '!');
        } else {
            return back()->with('success', 'Data masuk ke DB, tapi gagal auto-publish ke GeoServer.');
        }
    }

    public function destroy($id)
    {
        $peta = Peta::findOrFail($id);
        $tableName = $peta->nama_tabel_postgis;

        try {
            // A. Hapus Layer di GeoServer secara otomatis
            $this->deleteFromGeoServer($tableName);

            // B. Hapus Tabel Fisik di PostGIS
            DB::statement("DROP TABLE IF EXISTS public." . $tableName);

            // C. Hapus File ZIP di Storage
            Storage::delete('uploads/compressed/' . $peta->nama_file_zip);

            // D. Hapus Record di Database Laravel
            $peta->delete();

            return back()->with('success', 'Peta berhasil dihapus dari sistem, PostGIS, dan GeoServer!');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus: ' . $e->getMessage());
        }
    }

    private function publishToGeoServer($tableName, $petaTitle, $kategori)
    {
        $geoserverUrl = "http://localhost:8080/geoserver/rest";
        $workspace = "webgis_project";
        $store = "koneksi_geo_db";
        
        // Logika pemilihan style berdasarkan kategori untuk WMS
        $defaultStyle = 'polygon'; 
        if ($kategori == 'Jalan') {
            $defaultStyle = 'line';
        } elseif ($kategori == 'Pemukiman') {
            $defaultStyle = 'polygon';
        }

        // 1. Buat FeatureType (Registrasi Tabel)
        $xmlFeatureType = "<featureType>
                            <name>{$tableName}</name>
                            <title>{$petaTitle}</title>
                            <srs>EPSG:4326</srs>
                            <projectionPolicy>FORCE_DECLARED</projectionPolicy>
                            <enabled>true</enabled>
                        </featureType>";

        // 2. Atur Layer (Default Style)
        $xmlLayer = "<layer>
                        <defaultStyle>
                            <name>{$defaultStyle}</name>
                        </defaultStyle>
                    </layer>";

        // A. Kirim FeatureType (POST)
        $urlFT = "{$geoserverUrl}/workspaces/{$workspace}/datastores/{$store}/featuretypes";
        $this->sendCurl($urlFT, $xmlFeatureType, "POST");

        // B. Update Layer untuk Style (PUT)
        $urlLayer = "{$geoserverUrl}/layers/{$workspace}:{$tableName}";
        $status = $this->sendCurl($urlLayer, $xmlLayer, "PUT");

        return ($status == 200 || $status == 201);
    }

    private function deleteFromGeoServer($tableName)
    {
        $geoserverUrl = "http://localhost:8080/geoserver/rest";
        $workspace = "webgis_project";
        $store = "koneksi_geo_db";
        $auth = "admin:geoserver";

        // Hapus Layer
        $urlLayer = "{$geoserverUrl}/layers/{$workspace}:{$tableName}";
        $ch = curl_init($urlLayer);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");
        curl_setopt($ch, CURLOPT_USERPWD, $auth);
        curl_exec($ch);
        curl_close($ch);

        // Hapus FeatureType
        $urlFT = "{$geoserverUrl}/workspaces/{$workspace}/datastores/{$store}/featuretypes/{$tableName}";
        $ch = curl_init($urlFT);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");
        curl_setopt($ch, CURLOPT_USERPWD, $auth);
        $result = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ($statusCode == 200);
    }

    private function sendCurl($url, $data, $method = "POST") 
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        curl_setopt($ch, CURLOPT_USERPWD, "admin:geoserver");
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: text/xml'));
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code;
    }
}