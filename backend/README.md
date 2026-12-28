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
