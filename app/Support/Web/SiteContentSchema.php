<?php

namespace App\Support\Web;

/**
 * B2: susunan isi website (yang bisa diubah superadmin di menu Website > Konten Website) + isi bawaan.
 * Jenis isian: text, textarea, html (editor teks kaya), list (daftar teks), items (daftar judul + isi),
 * faq (daftar tanya + jawab), image (unggah gambar), url.
 */
class SiteContentSchema
{
    public static function bagian(): array
    {
        return [
            'beranda' => ['Beranda', 'fa-home', [
                'hero_badge'    => ['text', 'Label kecil di atas judul', 160],
                'hero_title'    => ['text', 'Judul utama', 160],
                'hero_subtitle' => ['textarea', 'Kalimat penjelas', 400],
                'hero_points'   => ['list', 'Poin singkat di bawah tombol (maks. 6)', 60, 6],
                'strip'         => ['items', 'Pita keunggulan (4 kotak)', 4],
                'alasan_title'  => ['text', 'Judul bagian "Kenapa kami"', 160],
                'alasan'        => ['items', 'Alasan memilih (maks. 6)', 6],
                'langkah_title' => ['text', 'Judul bagian langkah', 160],
                'langkah'       => ['items', 'Langkah mulai (3 langkah)', 4],
                'cta_title'     => ['text', 'Judul ajakan di bawah', 160],
                'cta_subtitle'  => ['textarea', 'Kalimat ajakan', 300],
            ]],
            'produk_perusahaan' => ['Produk: Perusahaan', 'fa-briefcase', self::produkFields()],
            'produk_sekolah'    => ['Produk: Sekolah', 'fa-school', self::produkFields()],
            'produk_pesantren'  => ['Produk: Pesantren', 'fa-mosque', self::produkFields()],
            'produk_perangkat'  => ['Produk: Perangkat & Kartu', 'fa-microchip', self::produkFields()],
            'harga' => ['Harga', 'fa-tags', [
                'title'    => ['text', 'Judul halaman harga', 160],
                'subtitle' => ['textarea', 'Kalimat penjelas', 300],
                'catatan'  => ['textarea', 'Catatan di bawah tabel harga', 400],
            ]],
            'tentang' => ['Tentang Kami', 'fa-info-circle', [
                'nama_usaha' => ['text', 'Nama usaha / perusahaan', 120],
                'kota'       => ['text', 'Kota', 80],
                'title'      => ['text', 'Judul halaman', 160],
                'intro'      => ['textarea', 'Ringkasan (tampil di beranda & atas halaman)', 500],
                'body'       => ['html', 'Cerita lengkap'],
                'gambar'     => ['image', 'Foto tim / kantor (opsional)'],
                'nilai'      => ['items', 'Nilai & komitmen (maks. 6)', 6],
            ]],
            'faq' => ['FAQ', 'fa-question-circle', [
                'title' => ['text', 'Judul halaman FAQ', 160],
                'items' => ['faq', 'Pertanyaan & jawaban (maks. 30)', 30],
            ]],
            'kontak' => ['Kontak', 'fa-address-book', [
                'title'          => ['text', 'Judul halaman kontak', 160],
                'subtitle'       => ['textarea', 'Kalimat penjelas', 300],
                'alamat'         => ['textarea', 'Alamat', 300],
                'email'          => ['text', 'Email (kosong = email support di Pengaturan Sistem)', 150],
                'telepon'        => ['text', 'Telepon', 30],
                'whatsapp'       => ['text', 'WhatsApp (kosong = WhatsApp support di Pengaturan Sistem)', 20],
                'pesan_whatsapp' => ['text', 'Isi awal pesan WhatsApp', 200],
                'jam_layanan'    => ['text', 'Jam layanan', 120],
                'maps_url'       => ['url', 'Tautan Google Maps (opsional)'],
                'terima_kasih'   => ['textarea', 'Pesan setelah formulir dikirim', 300],
                'email_notifikasi' => ['text', 'Email penerima notifikasi pesan masuk (kosong = email support)', 150],
            ]],
            'seo' => ['SEO & Media Sosial', 'fa-search', [
                'title'       => ['text', 'Judul situs di Google', 70],
                'description' => ['textarea', 'Deskripsi di Google (maks. 160 huruf)', 160],
                'keywords'    => ['text', 'Kata kunci (pisahkan koma)', 250],
                'og_image'    => ['image', 'Gambar saat dibagikan ke WhatsApp / Facebook (1200 x 630)'],
                'ga_id'       => ['text', 'ID Google Analytics (opsional, mis. G-XXXX)', 30],
            ]],
        ];
    }

    private static function produkFields(): array
    {
        return [
            'title'    => ['text', 'Judul', 160],
            'subtitle' => ['textarea', 'Kalimat penjelas', 400],
            'peran'    => ['list', 'Siapa yang memakai (maks. 6)', 60, 6],
            'fitur'    => ['items', 'Fitur (maks. 12)', 12],
            'gambar'   => ['image', 'Gambar / tangkapan layar (opsional)'],
            'body'     => ['html', 'Penjelasan tambahan (opsional)'],
        ];
    }

    /** Isi bawaan: dipakai migrasi dan bila superadmin mengosongkan isian. */
    public static function bawaan(): array
    {
        $i = fn (string $j, string $k) => ['judul' => $j, 'isi' => $k];

        return [
            'beranda' => [
                'hero_badge'    => 'Perusahaan · Sekolah · Pesantren',
                'hero_title'    => 'Absensi yang beres sendiri, laporan siap tanpa rekap manual.',
                'hero_subtitle' => 'Catat kehadiran karyawan, siswa, dan santri lewat selfie & lokasi, kartu RFID, atau QR. Izin, jadwal, dan laporan langsung tersusun di aplikasi dan web, dan orang tua tahu kapan anaknya tiba di sekolah.',
                'hero_points'   => ['Selfie + GPS', 'Kartu RFID', 'Kiosk QR', 'Notifikasi wali murid', 'Izin online'],
                'strip' => [
                    $i('Aplikasi Android', 'Untuk karyawan, guru, wali murid, dan santri'),
                    $i('Dashboard web', 'Untuk HR, admin sekolah, dan pengurus pondok'),
                    $i('Alat RFID & QR', 'Absen cepat di gerbang dan kegiatan'),
                    $i('Notifikasi real-time', 'Tiba, pulang, izin, dan pengumuman'),
                ],
                'alasan_title' => 'Kenapa lembaga memilih kami',
                'alasan' => [
                    $i('Data kehadiran yang bisa dipercaya', 'Absen dibatasi lokasi, foto, kartu, atau QR, sehingga titip absen jauh berkurang.'),
                    $i('Rekap otomatis', 'Laporan harian, bulanan, dan Excel siap kapan saja tanpa menyalin data.'),
                    $i('Satu sistem untuk semua peran', 'Karyawan, HR, guru, wali murid, ustadz, dan santri memakai aplikasi yang sama sesuai perannya.'),
                    $i('Tetap jalan saat internet putus', 'Alat RFID menyimpan tap dan mengirimnya saat sinyal kembali.'),
                    $i('Data lembaga terpisah & aman', 'Setiap lembaga hanya melihat datanya sendiri; data pribadi seperti NIK disamarkan.'),
                    $i('Didampingi tim kami', 'Bantuan pemasangan, impor data, dan tiket dukungan langsung dari aplikasi.'),
                ],
                'langkah_title' => 'Mulai dalam tiga langkah',
                'langkah' => [
                    $i('Daftarkan lembaga', 'Hubungi kami atau mulai masa coba. Admin langsung bisa masuk ke dashboard web.'),
                    $i('Masukkan data', 'Karyawan, siswa, atau santri bisa diimpor dari Excel. Atur jam masuk, lokasi, dan alat.'),
                    $i('Pakai aplikasinya', 'Semua pengguna mengunduh aplikasi di Google Play dan masuk dengan akunnya.'),
                ],
                'cta_title'    => 'Mulai rapikan absensi lembaga Anda',
                'cta_subtitle' => 'Unduh aplikasinya, atau hubungi kami untuk demo dan penawaran yang sesuai ukuran lembaga Anda.',
            ],
            'produk_perusahaan' => [
                'title'    => 'Absensi & HR untuk perusahaan',
                'subtitle' => 'Karyawan absen dari HP dengan selfie dan lokasi kantor. HR melihat kehadiran, mengatur shift, dan menyetujui pengajuan dari satu tempat.',
                'peran'    => ['Karyawan', 'HR / admin'],
                'fitur' => [
                    $i('Selfie + lokasi', 'Check in/out hanya di radius kantor, lengkap dengan foto.'),
                    $i('Shift & jadwal', 'Shift, grup shift, jadwal, dan tugas per karyawan.'),
                    $i('Izin, cuti, lembur', 'Diajukan dari HP, disetujui HR, tercatat otomatis di absensi.'),
                    $i('Gaji & pinjaman', 'Payroll bulanan, slip gaji, dan cicilan pinjaman karyawan.'),
                    $i('Laporan harian & bulanan', 'Catatan kerja, KPI, dan rekap kehadiran siap Excel / PDF.'),
                    $i('Kiosk QR & kartu nama', 'Absen scan QR di pintu masuk dan kartu nama digital karyawan.'),
                    $i('Chat tim', 'Komunikasi karyawan dan HR di dalam aplikasi.'),
                    $i('Notifikasi otomatis', 'Pengingat absen, persetujuan, dan pengumuman.'),
                ],
                'gambar' => null, 'body' => null,
            ],
            'produk_sekolah' => [
                'title'    => 'Sekolah yang orang tuanya ikut tenang',
                'subtitle' => 'Siswa tap kartu di gerbang, wali murid langsung dapat notifikasi. Guru mengisi presensi per jam pelajaran dan jurnal, admin memegang seluruh data sekolah.',
                'peran'    => ['Admin & kepala sekolah', 'Guru & wali kelas', 'Wali murid', 'Musyrif asrama'],
                'fitur' => [
                    $i('Absen kartu di gerbang', 'Tiba, pulang, terlambat, dan alpa otomatis sesuai jam sekolah.'),
                    $i('Aplikasi wali murid', 'Notifikasi kehadiran, izin sakit online, poin, dan pengumuman.'),
                    $i('Presensi & jurnal mengajar', 'Per jam pelajaran, langsung dari HP guru.'),
                    $i('Poin pelanggaran & prestasi', 'Ambang otomatis dan tindak lanjut wali kelas.'),
                    $i('Kegiatan & asrama', 'Ekskul, ibadah, izin keluar dan pulang santri asrama.'),
                    $i('Laporan & impor Excel', 'Rekap per siswa, kelas, guru; impor siswa dan jadwal dari Excel.'),
                ],
                'gambar' => null, 'body' => null,
            ],
            'produk_pesantren' => [
                'title'    => 'Pesantren dan TPQ',
                'subtitle' => "Kehadiran santri, mutaba'ah, dan perkembangan hafalan tercatat rapi. Ustadz mengisi dari HP, pengurus memantau dari web.",
                'peran'    => ['Pengurus pondok', 'Ustadz / pengajar', 'Santri'],
                'fitur' => [
                    $i('Absensi santri', 'Per kegiatan dan jadwal pondok.'),
                    $i("Mutaba'ah", 'Amalan harian santri tercatat dan bisa dipantau.'),
                    $i("Al-Qur'an & hafalan", 'Catatan setoran dan kartu prestasi ngaji santri.'),
                    $i('Izin santri', 'Pengajuan dan persetujuan izin dari aplikasi.'),
                    $i('Catatan & laporan', 'Catatan pembinaan, laporan harian dan bulanan dengan nilai.'),
                    $i('Jadwal & libur', 'Jadwal kegiatan, hari libur, dan pengaturan jam absen.'),
                ],
                'gambar' => null, 'body' => null,
            ],
            'produk_perangkat' => [
                'title'    => 'Perangkat absen & kartu',
                'subtitle' => 'Selain dari HP, absensi bisa lewat alat RFID atau kiosk QR yang terhubung langsung, ditambah kartu nama dan ID card yang dirancang sendiri.',
                'peran'    => ['Gerbang sekolah', 'Masjid & asrama', 'Pintu kantor'],
                'fitur' => [
                    $i('Alat RFID', 'Tap kartu di gerbang, masjid, atau pos asrama; tetap mencatat saat internet putus.'),
                    $i('Mode gerbang, kegiatan, asrama', 'Satu alat bisa diatur untuk keperluan berbeda dari dashboard.'),
                    $i('Kiosk QR', 'Tablet atau HP sebagai kiosk; karyawan cukup menunjukkan QR.'),
                    $i('Kartu nama & ID card', 'Pilih template, desain sendiri, cetak A4 atau printer ID card.'),
                    $i('Kartu digital di aplikasi', 'Kartu nama dan QR absen selalu ada di HP karyawan.'),
                    $i('Sewa atau beli', 'Alat bisa disewa bersama langganan; dipantau dan dirawat tim kami.'),
                ],
                'gambar' => null, 'body' => null,
            ],
            'harga' => [
                'title'    => 'Paket yang mengikuti ukuran lembaga Anda',
                'subtitle' => 'Harga di bawah sama dengan yang tertera di aplikasi. Bisa mulai dari masa coba.',
                'catatan'  => 'Pembayaran langganan lewat QRIS dan pembayaran online dari menu Langganan di aplikasi. Butuh penawaran khusus untuk lembaga besar atau sewa alat? Hubungi kami.',
            ],
            'tentang' => [
                'nama_usaha' => null,
                'kota'       => null,
                'title'      => 'Tentang kami',
                'intro'      => 'Kami membangun aplikasi ini karena melihat sendiri repotnya rekap absensi manual di kantor, sekolah, dan pondok pesantren. Fokus kami sederhana: data kehadiran yang akurat, mudah dipakai siapa saja, dan didukung tim yang bisa dihubungi.',
                'body'       => '<p>Berawal dari kebutuhan absensi karyawan, aplikasi ini berkembang untuk sekolah dan pesantren: absen kartu di gerbang, aplikasi wali murid, presensi mengajar, hingga mutaba\'ah santri.</p><p>Kami merancang setiap fitur bersama pengguna di lapangan (HR, guru, wali murid, dan ustadz) supaya alurnya sesuai kebiasaan di Indonesia.</p>',
                'gambar'     => null,
                'nilai' => [
                    $i('Dibuat di Indonesia', 'Bahasa, alur izin, dan aturan jam kerja yang sesuai kebiasaan di sini.'),
                    $i('Data lembaga terpisah', 'Setiap lembaga hanya melihat datanya sendiri; data pribadi disamarkan.'),
                    $i('Dukungan langsung', 'Tiket bantuan dari aplikasi dan pusat bantuan untuk cara pakai.'),
                ],
            ],
            'faq' => [
                'title' => 'Pertanyaan yang sering diajukan',
                'items' => [
                    ['tanya' => 'Apakah ada masa coba?', 'jawab' => 'Ada. Lembaga baru bisa mencoba gratis sesuai masa trial yang tertera di halaman harga, tanpa kartu kredit.'],
                    ['tanya' => 'Bagaimana karyawan atau guru absen?', 'jawab' => 'Lewat aplikasi Android dengan selfie dan lokasi, tap kartu RFID di alat, atau scan QR di kiosk, sesuai pengaturan lembaga.'],
                    ['tanya' => 'Apakah wali murid perlu membayar?', 'jawab' => 'Tidak. Aplikasi wali murid gratis; langganan dibayar oleh sekolah.'],
                    ['tanya' => 'Bagaimana kalau internet di sekolah putus?', 'jawab' => 'Alat RFID tetap menyimpan tap dan mengirimkannya otomatis begitu internet kembali.'],
                    ['tanya' => 'Apakah data siswa dan karyawan bisa diimpor dari Excel?', 'jawab' => 'Bisa. Unduh template di dashboard web, isi, lalu unggah. Ada uji coba sebelum data disimpan.'],
                    ['tanya' => 'Apakah data lembaga kami aman?', 'jawab' => 'Setiap lembaga hanya bisa melihat datanya sendiri, akses dibatasi per peran, dan data pribadi seperti NIK disamarkan.'],
                    ['tanya' => 'Bagaimana cara membayar langganan?', 'jawab' => 'Dari menu Langganan di aplikasi atau dashboard, dengan QRIS atau pembayaran online.'],
                ],
            ],
            'kontak' => [
                'title'          => 'Hubungi kami',
                'subtitle'       => 'Tanya harga, minta demo, atau butuh bantuan? Kirim pesan dan tim kami akan membalas secepatnya.',
                'alamat'         => null,
                'email'          => null,
                'telepon'        => null,
                'whatsapp'       => null,
                'pesan_whatsapp' => 'Halo, saya ingin bertanya tentang aplikasi absensi.',
                'jam_layanan'    => 'Senin - Jumat, 08.00 - 17.00 WIB',
                'maps_url'       => null,
                'terima_kasih'   => 'Terima kasih, pesan Anda sudah kami terima. Tim kami akan menghubungi Anda secepatnya.',
                'email_notifikasi' => null,
            ],
            'seo' => [
                'title'       => null,
                'description' => 'Aplikasi absensi karyawan, siswa, dan santri: selfie & GPS, kartu RFID, QR, notifikasi wali murid, izin online, dan laporan otomatis.',
                'keywords'    => 'aplikasi absensi, absensi sekolah, absensi karyawan, absensi RFID, absensi pesantren, notifikasi wali murid',
                'og_image'    => null,
                'ga_id'       => null,
            ],
        ];
    }

    public static function kunci(): array
    {
        return array_keys(self::bagian());
    }
}
