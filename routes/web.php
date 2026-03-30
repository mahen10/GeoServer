<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PetaController;
use Illuminate\Support\Facades\Http;

// Rute untuk menampilkan form HTML
Route::get('/upload', [PetaController::class, 'index']);

// Rute untuk memproses file saat tombol upload diklik
Route::post('/upload', [PetaController::class, 'store'])->name('upload.store');

Route::get('/lihat_peta', function () {
    return view('lihat_peta');
});


Route::get('/upload', [PetaController::class, 'index'])->name('upload.index');
Route::post('/upload', [PetaController::class, 'store'])->name('upload.store');

// Rute dinamis: menerima {id} peta yang mau dilihat
Route::get('/lihat-peta/{id}', [PetaController::class, 'show'])->name('peta.show');

Route::delete('/peta/{id}', [PetaController::class, 'destroy'])->name('peta.destroy');

// Proxy GetFeatureInfo ke GeoServer
Route::get('/proxy/geoserver', function (Illuminate\Http\Request $request) {
    $params = $request->all();
    
    $geoserverUrl = 'http://localhost:8080/geoserver/webgis_project/wms';
    
    $queryString = http_build_query($params);
    $fullUrl = $geoserverUrl . '?' . $queryString;
    
    $response = Http::timeout(10)->get($fullUrl);
    
    return response($response->body(), $response->status())
           ->header('Content-Type', $response->header('Content-Type'))
           ->header('Access-Control-Allow-Origin', '*');
})->name('proxy.geoserver');