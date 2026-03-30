<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard WebGIS</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; padding: 40px; background-color: #f4f7f6; }
        .container { max-width: 900px; margin: auto; }
        .card { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); margin-bottom: 30px; }
        
        /* Form Styling */
        label { font-weight: bold; display: block; margin-top: 10px; }
        input[type="text"], input[type="file"], select { 
            width: 100%; padding: 12px; margin: 8px 0 20px 0; 
            border: 1px solid #ccc; border-radius: 6px; box-sizing: border-box; 
        }
        
        button.btn-submit { background-color: #2ecc71; color: white; border: none; padding: 15px; cursor: pointer; font-weight: bold; border-radius: 6px; width: 100%; transition: 0.3s; }
        button.btn-submit:hover { background-color: #27ae60; }
        
        /* Table Styling */
        table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; }
        th, td { padding: 15px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background-color: #34495e; color: white; }
        
        .btn-view { text-decoration: none; background: #3498db; color: white; padding: 8px 15px; border-radius: 4px; font-size: 14px; font-weight: bold; }
        .btn-view:hover { background: #2980b9; }
        
        .btn-delete { background: #e74c3c; color: white; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer; font-size: 14px; }
        .btn-delete:hover { background: #c0392b; }
    </style>
</head>
<body>

<div class="container">
    <div class="card">
        @if(session('success'))
            <div style="background: #d4edda; color: #155724; padding: 15px; margin-bottom: 20px; border-radius: 6px;">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div style="background: #f8d7da; color: #721c24; padding: 15px; margin-bottom: 20px; border-radius: 6px;">{{ session('error') }}</div>
        @endif

        <h2>🗺️ Upload Shapefile Baru</h2>
        <form action="{{ route('upload.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <label>Judul Peta:</label>
            <input type="text" name="nama_peta" placeholder="Contoh: Batas Kecamatan Medan" required>

            <label>Kategori (Menentukan Style di Peta):</label>
            <select name="kategori" required>
                <option value="Wilayah">Wilayah (Administrasi / Area)</option>
                <option value="Jalan">Jaringan Jalan (Garis)</option>
                <option value="Pemukiman">Pemukiman (Area)</option>
                <option value="Lainnya">Lainnya</option>
            </select>

            <label>File ZIP/RAR (Isi: .shp, .shx, .dbf, .prj):</label>
            <input type="file" name="file_zip" accept=".zip,.rar" required>

            <button type="submit" class="btn-submit">Upload & Kirim ke PostGIS</button>
        </form>
    </div>

    <div class="card">
        <h3>📋 Daftar Peta Tersimpan</h3>
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Peta</th>
                    <th>Kategori</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($petas as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td><strong>{{ $item->nama_peta }}</strong></td>
                    <td><span style="background: #eee; padding: 4px 8px; border-radius: 4px; font-size: 12px;">{{ $item->kategori }}</span></td>
                    <td style="display: flex; gap: 8px;">
                        <a href="{{ route('peta.show', $item->id) }}" class="btn-view">👁️ Lihat</a>
                        
                        <form action="{{ route('peta.destroy', $item->id) }}" method="POST" onsubmit="return confirm('Yakin ingin menghapus peta ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-delete">🗑️ Hapus</button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" style="text-align: center;">Belum ada data peta.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

</body>
</html>