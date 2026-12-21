<?php

return [
    'required' => ':attribute wajib diisi.',
    'string' => ':attribute harus berupa teks.',
    'integer' => ':attribute harus bilangan bulat.',
    'boolean' => ':attribute harus berupa ya atau tidak.',
    'email' => 'Email tidak valid.',
    'in' => ':attribute tidak dikenal.',
    'regex' => ':attribute tidak valid.',
    'date_format' => ':attribute tidak valid.',
    'timezone' => 'Zona waktu tidak dikenal.',
    'max' => [
        'string' => ':attribute terlalu panjang (paling banyak :max huruf).',
        'numeric' => ':attribute paling besar :max.',
    ],
    'min' => [
        'string' => ':attribute paling sedikit :min karakter.',
        'numeric' => ':attribute paling kecil :min.',
    ],
    'between' => [
        'numeric' => ':attribute harus antara :min dan :max.',
    ],
    'attributes' => [
        'title' => 'Judul', 'author' => 'Pengarang', 'category' => 'Kategori', 'ddc' => 'No. klasifikasi', 'publisher' => 'Penerbit',
        'year' => 'Tahun', 'isbn' => 'ISBN', 'copies' => 'Jumlah eksemplar', 'shelf' => 'Rak', 'id' => 'Kode',
        'name' => 'Nama', 'type' => 'Jenis anggota', 'phone' => 'Nomor telepon', 'active' => 'Status aktif', 'waConsent' => 'Persetujuan WhatsApp', 'joined' => 'Tanggal bergabung',
        'memberId' => 'Anggota', 'bookId' => 'Buku', 'dueDate' => 'Tanggal jatuh tempo', 'paid' => 'Status bayar', 'status' => 'Status',
        'loanDays' => 'Lama pinjam', 'finePerDay' => 'Denda per hari', 'maxLoans' => 'Batas buku per anggota', 'maxRenew' => 'Batas perpanjangan',
        'holdDays' => 'Lama penahanan pesanan', 'maxReserve' => 'Batas pesanan per anggota', 'timezone' => 'Zona waktu',
        'email' => 'Email', 'password' => 'Kata sandi', 'current' => 'Kata sandi saat ini', 'next' => 'Kata sandi baru', 'role' => 'Peran',
    ],
];
