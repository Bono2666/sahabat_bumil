# Server: artikel Sahabat Bumil

Artikel aplikasi disimpan di MySQL pada server API (`sahabataqiqah.co.id`), bukan
lagi di Firestore. Folder ini berisi salinan kode yang terpasang di server, dengan
susunan folder yang sama seperti di hosting (`~` = home akun hosting).

| Di repo | Di server | Fungsi |
|---|---|---|
| `private/articles.php` | `~/sahabat_bumil_private/articles.php` | Sesi admin, CSRF, pembersih HTML, simpan gambar |
| `private/articles_schema.sql` | `~/sahabat_bumil_private/articles_schema.sql` | Tabel `articles` |
| `public_html/sahabat_bumil/api/get_articles.php` | `~/public_html/sahabat_bumil/api/` | Endpoint publik untuk aplikasi |
| `public_html/sahabat_bumil/admin/` | `~/public_html/sahabat_bumil/admin/` | Web admin artikel |
| `tools/import_firestore_articles.php` | (sekali jalan) | Impor koleksi `article` dari Firestore |
| `private/products.php` | `~/sahabat_bumil_private/products.php` | Paket/produk aqiqah dan sinkron dari website |
| `public_html/sahabat_bumil/api/get_packages.php` dll. | `~/public_html/sahabat_bumil/api/` | Endpoint produk (hanya yang tampil) |
| `public_html/sahabat_bumil/api/get_hero.php` | `~/public_html/sahabat_bumil/api/` | Hero halaman Aqiqah (foto + judul dari beranda website) |
| `private/testimoni.php` | `~/sahabat_bumil_private/testimoni.php` | Testimoni (tabel `testimoni`) untuk admin |
| `public_html/sahabat_bumil/api/get_testimoni.php` | `~/public_html/sahabat_bumil/api/` | Testimoni yang tampil (`active = 1`) |
| `private/promo.php` | `~/sahabat_bumil_private/promo.php` | "Promo hari ini": 3 paket promo acak dari aqiqahon |
| `public_html/sahabat_bumil/api/get_promo.php` | `~/public_html/sahabat_bumil/api/` | Promo hari ini (cadangan: tabel `promo`) |
| `tools/products_migrate.php` | (sekali jalan) | Kolom baru + pemetaan paket ke halaman website |

`articles.php` memakai `auth.php` dan `config.php` yang sudah ada di
`~/sahabat_bumil_private/`. Kedua berkas itu berisi kredensial, jadi **tidak**
disimpan di repo.

## Web admin

- Alamat: https://sahabataqiqah.co.id/sahabat_bumil/admin/
- Login dengan kode WhatsApp lewat `send_otp.php` / `verify_otp.php` milik aplikasi.
  Token aplikasi yang didapat ditukar menjadi sesi admin (`login.php`), lalu
  langsung dicabut. Perangkat Fonnte harus tersambung agar kode terkirim.
- Hanya akun dengan `profile.midwife = 1` yang boleh masuk. Akses dicek ulang di
  setiap halaman, jadi mengosongkan kolom itu langsung mencabut akses.
- Sesi tetap login 30 hari sejak kunjungan terakhir (diperpanjang setiap kali
  dibuka), dan paling lama 90 hari sebelum harus memasukkan kode WhatsApp lagi.
  Disimpan di `~/sahabat_bumil_private/sessions` (0700). Cookie `SameSite=Lax`
  supaya tautan dari Kalender atau WhatsApp langsung terbuka dalam keadaan login;
  semua formulir tetap memakai token CSRF.
- **Tinjau draf website** (`review.php`, logika di `private/wp_review.php`):
  halaman utama menampilkan draf kategori Tips Ibu Hamil yang menunggu tinjauan.
  Halaman ini memuat WordPress di server yang sama (dengan `DONOTCACHEPAGE`), jadi
  bisa mengubah judul, isi, pekan, ringkasan, dan gambar, lalu **Setujui &
  Terbitkan** (tayang di website dan aplikasi sekaligus), **Tolak** (ke Tong
  Sampah WordPress), atau **Simpan & minta gambar baru** (Mac membuatnya ulang
  dalam 30 menit). Artikel aplikasi yang berasal dari website dibuka di halaman
  ini juga, karena perubahan di `edit.php` akan tertimpa saat sinkron berikutnya.
- Tampilan mengikuti aplikasi: font Ubuntu, warna tema `lib/main.dart`, logo dan ikon
  dari `images/`. Pratinjau di `edit.php`/`review.php` (`sb_admin_preview()`) meniru
  `lib/pages/viewarticle.dart` pada layar 360 dp. Di aplikasi `<h3>` adalah **teks
  Arab** (rata kanan, huruf Utsmani), jadi editor memakai tombol "Arab" untuk itu dan
  H2/H4 untuk subjudul.
- Isi artikel dibersihkan saat disimpan: hanya `b/strong, i/em, u, br, p, h1–h4,
  ul/ol/li, blockquote` dan `a href` (http/https/mailto/tel) yang dipertahankan.
- Gambar: JPG/PNG/WEBP maks. 5 MB, diperkecil ke lebar 1200 px. PNG disimpan
  sebagai WEBP (sekitar 10x lebih kecil, transparansi tetap). Gambar hasil unggahan
  admin (`article_YYYYMMDD_*.ext`) dihapus otomatis jika diganti atau artikelnya
  dihapus. Gambar artikel lama tidak pernah disentuh.

## Produk aqiqah

Paket dan produk di halaman Aqiqah aplikasi ada di tabel `packages` dan
`products` (database yang sama). Logikanya di `private/products.php`, halamannya
di tab **Produk** web admin (`produk.php`, `produk_edit.php`, `paket_edit.php`,
`promo_edit.php`, `sinkron.php`).

- **Acuan: website.** Setiap paket bisa terhubung ke satu halaman paket di
  sahabataqiqah.co.id (`packages.source`, misalnya `laki-laki`). Kotak harga
  Elementor ("Price Table") di halaman itu adalah sumbernya: judul → nama, harga
  (`3,1.Juta` → 3.100.000), sub judul + daftar isi + catatan bonus → deskripsi, dan
  alamat halaman → `link` (dikirim di pesan WhatsApp). Nama kembar di satu halaman
  dibedakan otomatis ("Tipe A Betina", "Nasi Kuning - Paket A").
- **Sinkronkan dari website** (`sinkron.php`) menampilkan dulu produk baru, yang
  berubah, dan yang sudah tidak ada, lalu diterapkan dalam satu transaksi. Produk
  dikenali dari id widget Elementor (`products.source = halaman#id`); jika widget
  dibuat ulang, dicocokkan lewat nama. Promo yang teks harganya "Mulai dari Rp …"
  ikut diperbarui.
- **Foto** mengikuti foto kartu paket di beranda website ("Menu Masakan Lainnya":
  container berlatar foto dengan satu tautan ke halaman paket). Foto disalin ke
  `sahabat_bumil/products/site_<id lampiran>.webp` dan dipakai semua produk paket
  itu serta produk baru, kecuali produk yang gambarnya diunggah dari admin (`up_*`).
- **Hero halaman Aqiqah** di aplikasi mengikuti hero beranda website (bagian
  pertama halaman depan: slideshow foto latar + judul). Sinkron menyalin fotonya ke
  `sahabat_bumil/banner/hero_<id lampiran>.webp` dan menyimpan foto + judul di
  `sb_settings` (`hero`); aplikasi membacanya dari `api/get_hero.php`. Selama hero
  belum disinkronkan, aplikasi menampilkan foto banner lama (`get_banner.php`).
- Dari website: nama, harga, deskripsi, tautan, urutan, foto. Dari admin: gambar
  unggahan sendiri, label (pita oranye), tampil/sembunyi, ikon paket, gambar bawaan produk baru, urutan
  paket, Rekomendasi, nomor WhatsApp pemesanan (`setup`).
- Produk **tidak pernah dihapus** oleh sinkron: yang hilang dari website diberi
  `on_site = 0`. `history` punya foreign key `ON DELETE CASCADE` ke `products`,
  jadi menghapus produk akan menghapus riwayat pesanan. Hapus manual hanya untuk
  produk buatan admin yang belum pernah dipesan.
- Aplikasi hanya melihat produk `active = 1 AND on_site = 1` di paket
  `active = 1`, urut `sort` (`get_packages`, `get_prods_package`,
  `get_top_products`, `get_recomended*`, `get_products`). `get_prod_single` tetap
  mengembalikan produk tersembunyi agar riwayat dan favorit lama tetap terbuka.
- Migrasi awal: `tools/products_migrate.php` (`--dry-run` untuk melihat saja).
  Dijalankan 29 Des 2026: backup `products_bak_20261229`, `packages_bak_20261229`,
  `promo_bak_20261229`; 60 produk lama disembunyikan, 16 paket dipetakan ke
  halaman website (6 paket baru), 97 produk dari website.
- Paket Qurban (`qurban-*`) sengaja tidak dihubungkan; bisa ditambah dari
  "+ Paket baru" dengan mengisi halaman websitenya.

## Testimoni

- Tabel `testimoni` (latin1). Admin: tab **Testimoni** (`testimoni.php`,
  `testimoni_edit.php`): tambah, ubah, sembunyikan (`active = 0`), hapus, foto
  (`up_testi_*` di `sahabat_bumil/testimoni/`, maks. lebar 1000 px).
- Aplikasi menampilkan nama, keterangan, dan isi sebagai HTML, jadi disimpan
  ter-escape, baris baru sebagai `<br>`, dan karakter di luar latin1 (emoji)
  sebagai entitas angka (`&#x1F44D;`). Baris lama menulis emoji tanpa `;`;
  `sb_testi_text()` menanganinya.
- `tools/testimoni_migrate.php` (sudah dijalankan 29 Des 2026, cadangan
  `testimoni_bak_20261229`): kolom `active`, `name` 60, `description` 80.
- Aplikasi tidak lagi menampilkan tanggal testimoni; kolom `time` hanya untuk
  urutan (terbaru di atas).
- `tools/testimoni_import_site.php` (sudah dijalankan 29 Des 2026): 4 ulasan
  Google dari halaman Testimoni website.

## Promo hari ini

- `api/get_promo.php` memberi 3 paket acak (dari 3 paket aplikasi berbeda),
  diambil dari **aqiqahon** (Django, database `sahaba89_aqiqahon`, tabel
  `apps_package` + `apps_category`): `promo = 1`, paket dan kategori aktif,
  dan harga terendahnya ≥ batas promo terendah di `apps_promo`
  (`promo_limit > 0`, saat ini Rp 2.000.000; seperti aturan hadiah aqiqahon).
  Harga dari aqiqahon (harga terendah jantan/betina; "Mulai dari" bila
  keduanya beda).
- Acakannya per hari (zona Asia/Jakarta): seed dari tanggal, jadi semua
  pengguna melihat 3 paket yang sama sepanjang hari, lalu berganti pukul
  00.00 WIB. Bila `apps_promo` tidak punya batas, tidak ada promo yang tampil.
- Dicocokkan ke katalog aplikasi lewat nama (`sb_promo_match_product()`):
  kategori aqiqahon = paket aplikasi, paket aqiqahon = produk ("Berkah" ~
  "Paket Berkah", "VIP Laki-Laki" ~ "Paket VIP", "Nasi Box A" ~ "Nasi Putih -
  Paket A" lewat huruf + harga). Yang tidak ada produknya di aplikasi (Qurban,
  kambing Mentah, ...) dilewati. Kartu membuka produknya.
- Foto: foto produk dipotong ke bentuk kartu 400×262 (`promo/card_*.jpg`,
  dibuat sekali), karena aplikasi menampilkannya dengan tinggi tetap.
- User database aplikasi hanya punya `SELECT` di `sahaba89_aqiqahon`
  (diberikan 29 Des 2026 lewat `uapi Mysql set_privileges_on_database`). Bila
  aqiqahon tidak terbaca, endpoint kembali ke tabel `promo` yang lama.

## Endpoint aplikasi

`GET /sahabat_bumil/api/get_articles.php` mengembalikan artikel berstatus tayang,
terbaru dulu: `[{id, title, image, content, week, share, updated_at}]`.
`?id=N` mengembalikan satu artikel. Respons di-cache 5 menit
(`Cache-Control: max-age=300`).

## Memasang perubahan

PHP di hosting tidak bisa menjalankan `exec`, jadi berkas diunggah lewat SSH:

```sh
ssh aqiqahon 'cat > ~/public_html/sahabat_bumil/admin/edit.php' < backend/public_html/sahabat_bumil/admin/edit.php
ssh aqiqahon 'php -l ~/public_html/sahabat_bumil/admin/edit.php'
```

Setelah mengubah CSS/JS, naikkan angka `?v=` di `sb_admin_page_start()` /
`sb_admin_page_end()` agar browser memuat versi baru.

## Impor dari Firestore (sudah dijalankan 27 Des 2026, 54 artikel)

Isi artikel lama disimpan apa adanya; `legacy_id` menyimpan ID dokumen Firestore,
jadi menjalankan ulang tidak menggandakan data.

```sh
curl -s "https://firestore.googleapis.com/v1/projects/<project>/databases/(default)/documents/article?pageSize=300&key=<api key>" > articles.json
ssh aqiqahon 'cat > /tmp/imp.php' < backend/tools/import_firestore_articles.php
ssh aqiqahon 'php /tmp/imp.php; rm /tmp/imp.php' < articles.json
```

## WordPress bridge (artikel terjadwal)

- `wordpress/plugins/sahabat-bumil-articles/` → `~/public_html/wp-content/plugins/` (mu-plugins is write-locked by the host; the Novamira sandbox is in safe mode).
  - Novamira abilities: `sahabat-bumil/list-articles`, `sahabat-bumil/create-draft`, `sahabat-bumil/set-draft-image`.
  - Posts in category Tips Ibu Hamil (id 88) that are published with a featured image are copied into `articles` (`wp_post_id`), and hidden again when unpublished or trashed. `share` is the post permalink.
  - Week field `sb_week` via ACF on the post edit screen.
- `tools/migrate_wp_post_id.php` adds `articles.wp_post_id` (backs up to `articles_bak_20261228` first).
- `wordpress/article-routine-prompt.md`: the scheduled drafting task (Mon & Thu 05:00 WIB). It stores an `image_prompt` scene on each draft.
- Featured images (checked every 30 minutes on the admin's Mac, because the Dreamina sign-in lives in its Keychain):
  - `tools/article_images.py` finds Tips Ibu Hamil drafts without a featured image, or with a "new image" request from the web admin (`_sb_image_regen`) (`tools/wp_article_images.php` over SSH), generates one 16:9 photo with Dreamina (Seedream 5.5) on the "Sahabat Bumil - Gambar Artikel" canvas, adds the house style (photorealistic, no face shown) and the fixed modesty rules (wide syar'i khimar covering the chest, loose abaya, no text), converts it to JPEG and sets it as the featured image.
  - Install or update: `tools/macos/install_article_images.sh` (copies the scripts to `~/Library/Application Support/SahabatBumil/` and loads the launchd agent). Log: `~/Library/Logs/SahabatBumil/article-images.log`. Run now: `launchctl kickstart gui/$(id -u)/id.co.sahabataqiqah.article-images`.
  - Regenerate one draft's image: `python3 ~/Library/Application\ Support/SahabatBumil/article_images.py --post <id> [--scene "..."]`.
  - While the Mac is asleep or off nothing runs; it catches up at the next check after it wakes. A submitted generation is resumed, not resubmitted. After two failed generations a draft is skipped.
- The host forbids `eval`, so Novamira's execute-php ability does not work here; code goes in as files.
