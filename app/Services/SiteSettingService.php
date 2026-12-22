<?php

namespace App\Services;

use App\Models\Member;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Mengelola seluruh konfigurasi publik dan kebijakan layanan ATLAS
 * di atas tabel `settings` + cache `system_settings`.
 */
class SiteSettingService
{
    public const JSON_KEYS = [
        'site_service_hours',
        'site_how_to_borrow',
        'site_faqs',
        'site_guides',
        'site_social_links',
    ];

    /** Platform media sosial yang bisa diisi admin, sesuai urutan tampil di Beranda. */
    public const SOCIAL_PLATFORMS = [
        'instagram' => ['hosts' => ['instagram.com'], 'base' => 'https://www.instagram.com/', 'at' => false],
        'tiktok' => ['hosts' => ['tiktok.com'], 'base' => 'https://www.tiktok.com/', 'at' => true],
        'facebook' => ['hosts' => ['facebook.com', 'fb.com', 'fb.me'], 'base' => 'https://www.facebook.com/', 'at' => false],
        'youtube' => ['hosts' => ['youtube.com', 'youtu.be'], 'base' => 'https://www.youtube.com/', 'at' => true],
    ];

    public const KEY_META = [
        'site_institution_name' => ['group' => 'general', 'label' => 'Nama Instansi Resmi'],
        'site_institution_short_name' => ['group' => 'general', 'label' => 'Singkatan Nama Instansi'],
        'site_app_title' => ['group' => 'general', 'label' => 'Judul Hero Beranda'],
        'site_app_tagline' => ['group' => 'general', 'label' => 'Tagline Aplikasi'],
        'site_hero_subtitle' => ['group' => 'general', 'label' => 'Deskripsi Hero Beranda'],
        'site_footer_description' => ['group' => 'general', 'label' => 'Deskripsi Footer'],
        'site_copyright_text' => ['group' => 'general', 'label' => 'Teks Hak Cipta Footer'],
        'site_logo_path' => ['group' => 'general', 'label' => 'Logo Website'],

        'site_address' => ['group' => 'general', 'label' => 'Alamat Lengkap Perpustakaan'],
        'site_address_short' => ['group' => 'general', 'label' => 'Alamat Singkat Perpustakaan'],
        'site_phone' => ['group' => 'general', 'label' => 'Nomor Telepon Kantor'],
        'site_email' => ['group' => 'general', 'label' => 'Email Resmi Instansi'],
        'site_whatsapp' => ['group' => 'general', 'label' => 'Nomor WhatsApp Pustakawan'],
        'site_map_query' => ['group' => 'general', 'label' => 'Kata Kunci Peta Google Maps'],
        'site_map_latitude' => ['group' => 'general', 'label' => 'Latitude Lokasi Peta'],
        'site_map_longitude' => ['group' => 'general', 'label' => 'Longitude Lokasi Peta'],
        'site_social_links' => ['group' => 'general', 'label' => 'Tautan Media Sosial'],
        'site_service_hours' => ['group' => 'general', 'label' => 'Jadwal Jam Layanan Publik'],

        'site_announcement_enabled' => ['group' => 'general', 'label' => 'Status Banner Pengumuman'],
        'site_announcement_tone' => ['group' => 'general', 'label' => 'Gaya Banner Pengumuman'],
        'site_announcement_title' => ['group' => 'general', 'label' => 'Judul Banner Pengumuman'],
        'site_announcement_message' => ['group' => 'general', 'label' => 'Isi Banner Pengumuman'],

        'loan_duration_days' => ['group' => 'circulation', 'label' => 'Durasi Peminjaman (Hari)'],
        'max_borrow_qty' => ['group' => 'circulation', 'label' => 'Maksimal Buku Dipinjam'],
        'max_renewals' => ['group' => 'circulation', 'label' => 'Batas Maksimal Perpanjangan'],
        'reservation_pickup_days' => ['group' => 'circulation', 'label' => 'Batas Ambil Reservasi (Hari Kerja)'],
        'pending_verification_days' => ['group' => 'circulation', 'label' => 'Batas Verifikasi Pendaftar (Hari)'],
        'terms_and_conditions' => ['group' => 'general', 'label' => 'Syarat & Ketentuan Peminjaman'],

        'site_how_to_borrow' => ['group' => 'general', 'label' => 'Langkah Cara Meminjam Buku'],
        'site_faqs' => ['group' => 'general', 'label' => 'Daftar FAQ'],
        'site_guides' => ['group' => 'general', 'label' => 'Konten Halaman Panduan'],
    ];

    public function defaults(): array
    {
        return [
            'institution' => [
                'institution_name' => 'Dinas Arsip dan Perpustakaan Daerah Kabupaten Buleleng',
                'institution_short_name' => 'DAPD Kabupaten Buleleng',
                'app_title' => "Aplikasi Terpadu\nLayanan Arsip dan Sirkulasi",
                'app_tagline' => 'Aplikasi Terpadu Layanan Arsip & Sirkulasi',
                'hero_subtitle' => 'Cari buku di koleksi Perpustakaan Daerah Kabupaten Buleleng, lihat stok yang ada di rak, lalu reservasi dari rumah dan ambil di loket sirkulasi.',
                'footer_description' => 'Lewat ATLAS, warga Buleleng bisa mencari koleksi di katalog, mendaftar sebagai anggota, dan memantau reservasi serta pinjaman buku Perpustakaan Daerah.',
                'copyright_text' => '© 2026 Dinas Komunikasi, Informatika, Persandian, dan Statistik Kabupaten Buleleng - Seluruh hak cipta dilindungi',
                'logo_url' => null,
            ],
            'contact' => [
                'address' => 'Jl. Wrekudara No.1, Singaraja, Kabupaten Buleleng, Bali',
                'address_short' => 'Jl. Wrekudara No.1 Singaraja',
                'phone' => '(0362) 24754',
                'email' => 'dap@bulelengkab.go.id',
                'whatsapp' => '0857-5334-1689',
                'map_query' => 'Dinas Arsip dan Perpustakaan Kabupaten Buleleng, Jl. Wrekudara No.1 Singaraja',
                'map_latitude' => '',
                'map_longitude' => '',
                'service_hours' => [
                    ['day' => 'Senin-Kamis', 'hours' => '08.00-15.00 WITA', 'closed' => false],
                    ['day' => 'Jumat', 'hours' => '08.00-12.00 WITA', 'closed' => false],
                    ['day' => 'Sabtu, Minggu & Hari Libur', 'hours' => 'Tutup', 'closed' => true],
                ],
            ],
            'social' => [
                'instagram' => '',
                'tiktok' => '',
                'facebook' => '',
                'youtube' => '',
            ],
            'announcement' => [
                'enabled' => false,
                'tone' => 'info',
                'title' => '',
                'message' => '',
            ],
            'policy' => [
                'loan_duration_days' => 7,
                'max_borrow_qty' => 3,
                'max_renewals' => 1,
                'reservation_pickup_days' => 3,
                'pending_verification_days' => 14,
                'terms_and_conditions' => 'Syarat & Ketentuan Peminjaman Perpustakaan Daerah Kabupaten Buleleng: 1. Peminjam wajib terdaftar sebagai anggota aktif. 2. Batas maksimal peminjaman adalah 3 buku dengan durasi 7 hari. 3. Layanan sirkulasi menerapkan kebijakan bebas denda uang untuk seluruh pemustaka.',
            ],
            'content' => [
                'how_to_borrow' => [
                    [
                        'title' => 'Daftar Anggota',
                        'text' => 'Buat akun dan lengkapi data diri untuk mendapatkan Kartu Tanda Anggota (KTA).',
                    ],
                    [
                        'title' => 'Cari Koleksi',
                        'text' => 'Temukan buku lewat OPAC dan pastikan statusnya "Tersedia".',
                    ],
                    [
                        'title' => 'Reservasi atau Datang',
                        'text' => 'Reservasi secara online, atau bawa KTA langsung ke meja sirkulasi.',
                    ],
                    [
                        'title' => 'Kembalikan Tepat Waktu',
                        'text' => 'Kembalikan sebelum jatuh tempo. Perpanjangan bisa diajukan di meja sirkulasi.',
                    ],
                ],
                'faqs' => [
                    [
                        'q' => 'Siapa saja yang bisa menjadi anggota perpustakaan?',
                        'a' => 'Warga umum, pelajar, dan mahasiswa yang memiliki KTP, KIA, KTM, atau Kartu Pelajar. Daftar secara online, lalu nomor kartu dicocokkan otomatis. Jika pencocokan gagal, datang ke DAPD Buleleng membawa kartu asli.',
                    ],
                    [
                        'q' => 'Apakah pendaftaran anggota dikenakan biaya?',
                        'a' => 'Tidak. Pendaftaran anggota Perpustakaan Daerah Kabupaten Buleleng sepenuhnya gratis.',
                    ],
                    [
                        'q' => 'Berapa lama masa peminjaman buku?',
                        'a' => 'Masa pinjam reguler sesuai kebijakan peminjaman yang berlaku sejak buku diserahkan di loket. Perpanjangan bisa diajukan selama buku tidak sedang direservasi pemustaka lain.',
                    ],
                    [
                        'q' => 'Bagaimana jika buku terlambat dikembalikan?',
                        'a' => 'Tidak ada denda uang. Namun akses peminjaman baru ditangguhkan sementara sampai buku yang terlambat dikembalikan ke meja sirkulasi.',
                    ],
                    [
                        'q' => 'Apakah saya bisa reservasi buku secara online?',
                        'a' => 'Bisa. Masuk sebagai anggota, buka detail buku, lalu tekan Reservasi Buku Ini. Setelah petugas menyiapkan buku, ambil di loket sirkulasi sesuai batas hari kerja yang berlaku.',
                    ],
                    [
                        'q' => 'Apakah saya bisa meminjam buku tanpa kartu fisik?',
                        'a' => 'Bisa. Tunjukkan KTA digital dengan barcode dari menu Profil di ponsel Anda kepada petugas sirkulasi.',
                    ],
                ],
                'guides' => [
                    [
                        'id' => 'daftar-anggota',
                        'title' => 'Mendaftar sebagai anggota dan mendapatkan KTA digital',
                        'summary' => 'Langkah registrasi akun baru, verifikasi kartu identitas, dan unduh KTA digital.',
                        'steps' => [
                            'Klik tombol "Daftar Anggota Baru" di halaman utama atau di halaman Masuk.',
                            'Buat akun dengan Email dan Kata Sandi, atau masuk dengan akun Google.',
                            'Isi formulir data diri, lalu pilih kartu identitas (KTP, KIA, KTM, atau Kartu Pelajar), ketik nomornya, dan unggah foto kartu serta pasfoto.',
                            'Foto kartu hanya dibaca di perangkat Anda untuk mencocokkan nomor, tidak dikirim dan tidak disimpan. Jika nomor cocok, akun langsung aktif.',
                            'Jika pencocokan gagal, Anda tetap bisa mendaftar, tetapi wajib datang ke perpustakaan membawa kartu asli sesuai batas verifikasi yang berlaku. Lewat dari itu, pendaftaran dihapus.',
                            'Setelah akun aktif, KTA digital dengan barcode tampil di halaman Profil dan bisa diunduh sebagai gambar untuk dicetak.',
                        ],
                    ],
                    [
                        'id' => 'cari-katalog',
                        'title' => 'Mencari buku di katalog OPAC',
                        'summary' => 'Cara menemukan buku fisik, naskah kuno, dan melihat ketersediaannya di rak.',
                        'steps' => [
                            'Buka menu OPAC / Katalog dari menu atas atau menu bawah di ponsel.',
                            'Ketik kata kunci pada kolom pencarian: judul buku, nama pengarang, topik, atau nomor ISBN.',
                            'Gunakan filter klasifikasi DDC atau jenis bahan (Monograf, Referensi, Bali Klasik) untuk mempersempit hasil pencarian.',
                            'Perhatikan status ketersediaan: tulisan hijau "Tersedia" berarti buku bisa dipinjam langsung di perpustakaan.',
                            'Catat nomor panggil dan kode rak agar buku mudah ditemukan di lemari koleksi.',
                        ],
                    ],
                    [
                        'id' => 'peminjaman',
                        'title' => 'Ketentuan peminjaman dan pengembalian',
                        'summary' => 'Batas waktu pinjam, kuota eksemplar, dan tata cara pengembalian.',
                        'steps' => [
                            'Setiap anggota aktif berhak meminjam hingga kuota maksimal buku sirkulasi yang berlaku.',
                            'Durasi peminjaman reguler dihitung sejak tanggal transaksi di loket perpustakaan.',
                            'Peminjam dapat mengajukan perpanjangan waktu pinjam sesuai kuota perpanjangan selama buku tidak sedang direservasi pemustaka lain.',
                            'Perpustakaan menerapkan kebijakan bebas denda uang untuk seluruh pemustaka. Pemustaka dihimbau tertib mengembalikan buku tepat waktu agar koleksi dapat dimanfaatkan pemustaka lain.',
                            'Pengembalian buku dapat dilakukan di Meja Sirkulasi selama jam operasional.',
                        ],
                    ],
                    [
                        'id' => 'ruang-baca',
                        'title' => 'Ruang baca dan presensi kunjungan',
                        'summary' => 'Pemanfaatan ruang baca umum, ruang anak, dan koleksi Gedong Kirtya.',
                        'steps' => [
                            'Pengunjung perpustakaan wajib mengisi presensi di meja buku tamu saat masuk. Anggota cukup menunjukkan barcode KTA kepada petugas.',
                            'Koleksi referensi, kamus, skripsi, dan manuskrip lontar hanya dapat dibaca di dalam ruangan dan tidak diperkenankan dibawa pulang.',
                            'Titipkan tas ransel, jaket, dan barang bawaan berukuran besar di loker penitipan yang telah disediakan petugas.',
                            'Jaga ketenangan, kebersihan, serta keutuhan buku selama berada di area ruang baca.',
                        ],
                    ],
                ],
            ],
        ];
    }

    public function getSettings(): array
    {
        $defaults = $this->defaults();

        return [
            'institution' => [
                'institution_name' => $this->readString('site_institution_name', $defaults['institution']['institution_name']),
                'institution_short_name' => $this->readString('site_institution_short_name', $defaults['institution']['institution_short_name']),
                'app_title' => $this->readString('site_app_title', $defaults['institution']['app_title']),
                'app_tagline' => $this->readString('site_app_tagline', $defaults['institution']['app_tagline']),
                'hero_subtitle' => $this->readString('site_hero_subtitle', $defaults['institution']['hero_subtitle']),
                'footer_description' => $this->readString('site_footer_description', $defaults['institution']['footer_description']),
                'copyright_text' => $this->readString('site_copyright_text', $defaults['institution']['copyright_text']),
                'logo_url' => $this->logoUrl(),
            ],
            'contact' => [
                'address' => $this->readString('site_address', $defaults['contact']['address']),
                'address_short' => $this->readString('site_address_short', $defaults['contact']['address_short']),
                'phone' => $this->readString('site_phone', $defaults['contact']['phone']),
                'email' => $this->readString('site_email', $defaults['contact']['email']),
                'whatsapp' => $this->readString('site_whatsapp', $defaults['contact']['whatsapp']),
                'map_query' => $this->readString('site_map_query', $defaults['contact']['map_query']),
                'map_latitude' => trim((string) (get_setting('site_map_latitude', '') ?? '')),
                'map_longitude' => trim((string) (get_setting('site_map_longitude', '') ?? '')),
                'service_hours' => $this->readJsonArray('site_service_hours', $defaults['contact']['service_hours']),
            ],
            'social' => $this->readSocialLinks(),
            'announcement' => [
                'enabled' => filter_var(get_setting('site_announcement_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'tone' => in_array(get_setting('site_announcement_tone', 'info'), ['info', 'warning'], true)
                    ? get_setting('site_announcement_tone', 'info')
                    : 'info',
                'title' => (string) (get_setting('site_announcement_title', '') ?? ''),
                'message' => (string) (get_setting('site_announcement_message', '') ?? ''),
            ],
            'policy' => [
                'loan_duration_days' => min(max((int) get_setting('loan_duration_days', 7), 1), 30),
                'max_borrow_qty' => min(max((int) get_setting('max_borrow_qty', 3), 1), 20),
                'max_renewals' => min(max((int) get_setting('max_renewals', 1), 0), 5),
                'reservation_pickup_days' => min(max((int) get_setting('reservation_pickup_days', 3), 1), 14),
                'pending_verification_days' => Member::counterVerificationDays(),
                'terms_and_conditions' => $this->readString('terms_and_conditions', $defaults['policy']['terms_and_conditions']),
            ],
            'content' => [
                'how_to_borrow' => $this->readJsonArray('site_how_to_borrow', $defaults['content']['how_to_borrow']),
                'faqs' => $this->readJsonArray('site_faqs', $defaults['content']['faqs']),
                'guides' => $this->readJsonArray('site_guides', $defaults['content']['guides']),
            ],
        ];
    }

    public function updateSettings(array $payload): array
    {
        $current = $this->getSettings();
        $updates = [];

        if (isset($payload['institution']) && is_array($payload['institution'])) {
            $inst = $payload['institution'];
            $updates['site_institution_name'] = $this->requireText($inst['institution_name'] ?? $current['institution']['institution_name'], 'institution.institution_name', 3, 200);
            $updates['site_institution_short_name'] = $this->requireText($inst['institution_short_name'] ?? $current['institution']['institution_short_name'], 'institution.institution_short_name', 2, 120);
            $updates['site_app_title'] = $this->requireText($inst['app_title'] ?? $current['institution']['app_title'], 'institution.app_title', 3, 200);
            $updates['site_app_tagline'] = $this->requireText($inst['app_tagline'] ?? $current['institution']['app_tagline'], 'institution.app_tagline', 3, 200);
            $updates['site_hero_subtitle'] = $this->requireText($inst['hero_subtitle'] ?? $current['institution']['hero_subtitle'], 'institution.hero_subtitle', 5, 500);
            $updates['site_footer_description'] = $this->requireText($inst['footer_description'] ?? $current['institution']['footer_description'], 'institution.footer_description', 5, 500);
            $updates['site_copyright_text'] = $this->requireText($inst['copyright_text'] ?? $current['institution']['copyright_text'], 'institution.copyright_text', 5, 300);
        }

        if (isset($payload['contact']) && is_array($payload['contact'])) {
            $contact = $payload['contact'];
            $updates['site_address'] = $this->requireText($contact['address'] ?? $current['contact']['address'], 'contact.address', 5, 300);
            $updates['site_address_short'] = $this->requireText($contact['address_short'] ?? $current['contact']['address_short'], 'contact.address_short', 3, 180);
            $updates['site_phone'] = $this->requireText($contact['phone'] ?? $current['contact']['phone'], 'contact.phone', 3, 60);
            $email = trim((string) ($contact['email'] ?? $current['contact']['email']));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['contact.email' => ['Format email kontak resmi tidak valid.']]);
            }
            $updates['site_email'] = $email;
            $updates['site_whatsapp'] = $this->requireText($contact['whatsapp'] ?? $current['contact']['whatsapp'], 'contact.whatsapp', 6, 40);
            $updates['site_map_query'] = $this->requireText($contact['map_query'] ?? $current['contact']['map_query'], 'contact.map_query', 3, 300);
            [$lat, $lng] = $this->normalizeCoordinates(
                $contact['map_latitude'] ?? $current['contact']['map_latitude'],
                $contact['map_longitude'] ?? $current['contact']['map_longitude'],
            );
            $updates['site_map_latitude'] = $lat;
            $updates['site_map_longitude'] = $lng;

            if (array_key_exists('service_hours', $contact)) {
                $hours = $this->normalizeServiceHours($contact['service_hours']);
                $updates['site_service_hours'] = json_encode($hours, JSON_UNESCAPED_UNICODE);
            }
        }

        if (isset($payload['social']) && is_array($payload['social'])) {
            $links = [];
            foreach (array_keys(self::SOCIAL_PLATFORMS) as $platform) {
                $links[$platform] = $this->normalizeSocialLink($platform, $payload['social'][$platform] ?? '');
            }
            $updates['site_social_links'] = json_encode($links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        if (isset($payload['announcement']) && is_array($payload['announcement'])) {
            $ann = $payload['announcement'];
            $enabled = (bool) ($ann['enabled'] ?? false);
            $tone = in_array($ann['tone'] ?? 'info', ['info', 'warning'], true) ? ($ann['tone'] ?? 'info') : 'info';
            $title = trim((string) ($ann['title'] ?? ''));
            $message = trim((string) ($ann['message'] ?? ''));
            if ($enabled && $message === '') {
                throw ValidationException::withMessages(['announcement.message' => ['Isi pengumuman wajib diisi jika banner diaktifkan.']]);
            }
            $updates['site_announcement_enabled'] = $enabled ? '1' : '0';
            $updates['site_announcement_tone'] = $tone;
            $updates['site_announcement_title'] = mb_substr($title, 0, 150);
            $updates['site_announcement_message'] = mb_substr($message, 0, 600);
        }

        if (isset($payload['policy']) && is_array($payload['policy'])) {
            $policy = $payload['policy'];
            $updates['loan_duration_days'] = (string) $this->requireIntRange($policy['loan_duration_days'] ?? $current['policy']['loan_duration_days'], 1, 30, 'policy.loan_duration_days', 'Durasi peminjaman harus antara 1 sampai 30 hari.');
            $updates['max_borrow_qty'] = (string) $this->requireIntRange($policy['max_borrow_qty'] ?? $current['policy']['max_borrow_qty'], 1, 20, 'policy.max_borrow_qty', 'Maksimal buku dipinjam harus antara 1 sampai 20 buku.');
            $updates['max_renewals'] = (string) $this->requireIntRange($policy['max_renewals'] ?? $current['policy']['max_renewals'], 0, 5, 'policy.max_renewals', 'Batas perpanjangan harus antara 0 sampai 5 kali.');
            $updates['reservation_pickup_days'] = (string) $this->requireIntRange($policy['reservation_pickup_days'] ?? $current['policy']['reservation_pickup_days'], 1, 14, 'policy.reservation_pickup_days', 'Batas ambil reservasi harus antara 1 sampai 14 hari kerja.');
            $updates['pending_verification_days'] = (string) $this->requireIntRange($policy['pending_verification_days'] ?? $current['policy']['pending_verification_days'], 1, 60, 'policy.pending_verification_days', 'Batas verifikasi pendaftar harus antara 1 sampai 60 hari.');
            $updates['terms_and_conditions'] = $this->requireText($policy['terms_and_conditions'] ?? $current['policy']['terms_and_conditions'], 'policy.terms_and_conditions', 5, 2000);
        }

        if (isset($payload['content']) && is_array($payload['content'])) {
            $content = $payload['content'];
            if (array_key_exists('how_to_borrow', $content)) {
                $updates['site_how_to_borrow'] = json_encode($this->normalizeHowToBorrow($content['how_to_borrow']), JSON_UNESCAPED_UNICODE);
            }
            if (array_key_exists('faqs', $content)) {
                $updates['site_faqs'] = json_encode($this->normalizeFaqs($content['faqs']), JSON_UNESCAPED_UNICODE);
            }
            if (array_key_exists('guides', $content)) {
                $updates['site_guides'] = json_encode($this->normalizeGuides($content['guides']), JSON_UNESCAPED_UNICODE);
            }
        }

        foreach ($updates as $key => $value) {
            $meta = self::KEY_META[$key] ?? ['group' => 'general', 'label' => $key];
            Setting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value,
                    'group' => $meta['group'],
                    'label' => $meta['label'],
                ]
            );
        }

        Cache::forget('system_settings');

        return $this->getSettings();
    }

    /** Simpan path logo baru (disk public) dan kembalikan path lama agar pemanggil bisa menghapus filenya. */
    public function setLogoPath(?string $path): ?string
    {
        $old = get_setting('site_logo_path');
        $meta = self::KEY_META['site_logo_path'];
        Setting::updateOrCreate(
            ['key' => 'site_logo_path'],
            ['value' => $path ?? '', 'group' => $meta['group'], 'label' => $meta['label']]
        );
        Cache::forget('system_settings');

        return is_string($old) && trim($old) !== '' ? $old : null;
    }

    protected function logoUrl(): ?string
    {
        $path = trim((string) (get_setting('site_logo_path', '') ?? ''));

        return $path !== '' ? Storage::disk('public')->url($path) : null;
    }

    protected function readSocialLinks(): array
    {
        $decoded = json_decode((string) (get_setting('site_social_links', '') ?? ''), true);
        $links = [];
        foreach (array_keys(self::SOCIAL_PLATFORMS) as $platform) {
            $value = is_array($decoded) ? ($decoded[$platform] ?? '') : '';
            $links[$platform] = is_string($value) ? $value : '';
        }

        return $links;
    }

    /**
     * Terima tautan lengkap (https://instagram.com/dapd) atau nama akun saja (@dapd).
     * Kosong berarti platform itu tidak ditampilkan di Beranda.
     */
    protected function normalizeSocialLink(string $platform, mixed $raw): string
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return '';
        }
        $config = self::SOCIAL_PLATFORMS[$platform];
        $label = ucfirst($platform === 'tiktok' ? 'TikTok' : ($platform === 'youtube' ? 'YouTube' : $platform));
        $field = "social.{$platform}";

        // Nama akun saja: susun tautan profilnya
        if (preg_match('/^@?[A-Za-z0-9._-]{1,100}$/', $value) && ! str_contains(ltrim($value, '@'), '.com')) {
            $handle = ltrim($value, '@');

            return $config['base'] . ($config['at'] ? '@' : '') . $handle;
        }

        if (! preg_match('#^https?://#i', $value)) {
            $value = 'https://' . $value;
        }
        $host = strtolower((string) parse_url($value, PHP_URL_HOST));
        $host = preg_replace('/^(www\.|m\.|web\.)/', '', $host);
        if (! filter_var($value, FILTER_VALIDATE_URL) || ! in_array($host, $config['hosts'], true)) {
            throw ValidationException::withMessages([
                $field => ["Tautan {$label} tidak valid. Isi alamat profil {$label} atau nama akunnya saja."],
            ]);
        }

        return mb_substr($value, 0, 300);
    }

    /** Latitude & longitude boleh kosong keduanya (peta memakai kata kunci), tetapi tidak boleh hanya salah satu. */
    protected function normalizeCoordinates(mixed $latRaw, mixed $lngRaw): array
    {
        $lat = str_replace(',', '.', trim((string) $latRaw));
        $lng = str_replace(',', '.', trim((string) $lngRaw));
        if ($lat === '' && $lng === '') {
            return ['', ''];
        }
        if ($lat === '' || $lng === '') {
            throw ValidationException::withMessages([
                ($lat === '' ? 'contact.map_latitude' : 'contact.map_longitude') => ['Latitude dan longitude harus diisi berpasangan.'],
            ]);
        }
        if (! is_numeric($lat) || (float) $lat < -90 || (float) $lat > 90) {
            throw ValidationException::withMessages(['contact.map_latitude' => ['Latitude harus angka antara -90 sampai 90, contoh: -8.1120.']]);
        }
        if (! is_numeric($lng) || (float) $lng < -180 || (float) $lng > 180) {
            throw ValidationException::withMessages(['contact.map_longitude' => ['Longitude harus angka antara -180 sampai 180, contoh: 115.0880.']]);
        }

        return [$lat, $lng];
    }

    protected function readString(string $key, string $fallback): string
    {
        $value = get_setting($key);
        if ($value === null) {
            return $fallback;
        }
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? (string) $value : $fallback;
    }

    protected function readJsonArray(string $key, array $fallback): array
    {
        $raw = get_setting($key);
        if (! is_string($raw) || trim($raw) === '') {
            return $fallback;
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) && ! empty($decoded) ? $decoded : $fallback;
    }

    protected function requireText(mixed $value, string $field, int $min, int $max): string
    {
        $text = trim((string) $value);
        if (mb_strlen($text) < $min || mb_strlen($text) > $max) {
            throw ValidationException::withMessages([
                $field => ["Teks harus antara {$min} sampai {$max} karakter."],
            ]);
        }

        return $text;
    }

    protected function requireIntRange(mixed $value, int $min, int $max, string $field, string $message): int
    {
        if (! is_numeric($value)) {
            throw ValidationException::withMessages([$field => [$message]]);
        }
        $int = (int) $value;
        if ($int < $min || $int > $max) {
            throw ValidationException::withMessages([$field => [$message]]);
        }

        return $int;
    }

    protected function normalizeServiceHours(mixed $raw): array
    {
        if (! is_array($raw) || count($raw) === 0) {
            throw ValidationException::withMessages(['contact.service_hours' => ['Minimal harus ada satu baris jam layanan.']]);
        }
        $rows = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $day = trim((string) ($item['day'] ?? ''));
            $hours = trim((string) ($item['hours'] ?? ''));
            $closed = (bool) ($item['closed'] ?? false);
            if ($day === '' || ($hours === '' && ! $closed)) {
                throw ValidationException::withMessages(['contact.service_hours' => ['Hari dan jam layanan tidak boleh kosong.']]);
            }
            $rows[] = [
                'day' => mb_substr($day, 0, 80),
                'hours' => $closed && $hours === '' ? 'Tutup' : mb_substr($hours, 0, 80),
                'closed' => $closed,
            ];
        }
        if (empty($rows)) {
            throw ValidationException::withMessages(['contact.service_hours' => ['Minimal harus ada satu baris jam layanan yang valid.']]);
        }

        return $rows;
    }

    protected function normalizeHowToBorrow(mixed $raw): array
    {
        if (! is_array($raw) || count($raw) === 0) {
            throw ValidationException::withMessages(['content.how_to_borrow' => ['Minimal harus ada satu langkah cara meminjam buku.']]);
        }
        $steps = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $title = trim((string) ($item['title'] ?? ''));
            $text = trim((string) ($item['text'] ?? ''));
            if ($title === '' || $text === '') {
                throw ValidationException::withMessages(['content.how_to_borrow' => ['Judul dan isi setiap langkah cara meminjam wajib diisi.']]);
            }
            $steps[] = [
                'title' => mb_substr($title, 0, 100),
                'text' => mb_substr($text, 0, 300),
            ];
        }

        return $steps;
    }

    protected function normalizeFaqs(mixed $raw): array
    {
        if (! is_array($raw) || count($raw) === 0) {
            throw ValidationException::withMessages(['content.faqs' => ['Minimal harus ada satu item FAQ.']]);
        }
        $faqs = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $q = trim((string) ($item['q'] ?? ''));
            $a = trim((string) ($item['a'] ?? ''));
            if ($q === '' || $a === '') {
                throw ValidationException::withMessages(['content.faqs' => ['Pertanyaan dan jawaban FAQ wajib diisi.']]);
            }
            $faqs[] = [
                'q' => mb_substr($q, 0, 250),
                'a' => mb_substr($a, 0, 1000),
            ];
        }

        return $faqs;
    }

    protected function normalizeGuides(mixed $raw): array
    {
        if (! is_array($raw) || count($raw) === 0) {
            throw ValidationException::withMessages(['content.guides' => ['Minimal harus ada satu bab panduan layanan.']]);
        }
        $guides = [];
        foreach ($raw as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $id = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim((string) ($item['id'] ?? ''))));
            if ($id === '') {
                $id = 'panduan-' . ($idx + 1);
            }
            $title = trim((string) ($item['title'] ?? ''));
            $summary = trim((string) ($item['summary'] ?? ''));
            $stepsRaw = $item['steps'] ?? [];
            $steps = array_values(array_filter(array_map(fn ($s) => trim((string) $s), is_array($stepsRaw) ? $stepsRaw : []), fn ($s) => $s !== ''));
            if ($title === '' || empty($steps)) {
                throw ValidationException::withMessages(['content.guides' => ['Setiap bab panduan wajib memiliki judul dan minimal satu langkah.']]);
            }
            $guides[] = [
                'id' => mb_substr($id, 0, 60),
                'title' => mb_substr($title, 0, 160),
                'summary' => mb_substr($summary, 0, 300),
                'steps' => array_map(fn ($s) => mb_substr($s, 0, 600), $steps),
            ];
        }

        return $guides;
    }
}
