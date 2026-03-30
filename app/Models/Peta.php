<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Peta extends Model
{
    use HasFactory;

    // Tambahkan baris ini agar Laravel mengizinkan penyimpanan data
    protected $fillable = [
        'nama_peta',
        'nama_file_zip',
        'nama_tabel_postgis'
    ];
}