<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Berita extends Model
{
    use HasFactory;

    // Tambahkan baris ini untuk mengizinkan kolom-kolom berikut diisi data
    protected $fillable = [
        'judul',
        'slug',
        'konten',
        'gambar',
        'kategori_berita_id',
        'penulis',
        'views'
    ];

    public function kategori()
    {
        return $this->belongsTo(KategoriBerita::class, 'kategori_berita_id');
    }

    /** Kolom lama `beritas.kategori` menimpa relasi bernama sama, jadi relasinya dikembalikan di sini. */
    public function getKategoriAttribute()
    {
        return $this->getRelationValue('kategori');
    }
}
