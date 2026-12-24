<?php

/*
| C12a: pencocokan wajah di server (absen ustadz -> santri, HR -> karyawan).
|
| FACE_LEGACY_EMBEDDING=true  (bawaan, masa peralihan)
|     Daftar santri / karyawan hari ini masih mengirim data wajah ke aplikasi LAMA (yang mencocokkan di HP),
|     dan tombol tandai lama (/mark) masih diterima. Aplikasi baru mengirim header "X-Face-Match: server"
|     sehingga tidak pernah menerima data wajah.
| FACE_LEGACY_EMBEDDING=false (setelah semua HP memakai aplikasi baru)
|     Data wajah tidak pernah dikirim lagi; tandai lama ditolak ("perbarui aplikasi"); hanya /mark-face.
*/
return [
    'legacy_embedding' => filter_var(env('FACE_LEGACY_EMBEDDING', true), FILTER_VALIDATE_BOOLEAN),

    // Sama dengan aplikasi HP (HrEmployeeFaceMatcher / SantriFaceMatcher): jarak L2 setelah normalisasi, cocok bila <= 0.85
    'threshold' => (float) env('FACE_MATCH_THRESHOLD', 0.85),
];
