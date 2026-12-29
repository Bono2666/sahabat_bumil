<?php
// One-off: adds the four Google reviews shown on the website's Testimoni page
// (https://sahabataqiqah.co.id/testimoni-2/, posted there as pictures on
// 2025-09-14) to the app's testimonials. The text is copied word for word from
// those pictures. Run on the server:
//   ssh aqiqahon php -- --dry-run < tools/testimoni_import_site.php
//   ssh aqiqahon php < tools/testimoni_import_site.php
// Copies the table to testimoni_bak_<date>_site first; a review whose name is
// already in the table is skipped, so running it twice adds nothing.
declare(strict_types=1);
require getenv('HOME') . '/sahabat_bumil_private/testimoni.php';

$reviews = [
    [
        'name' => 'RW Family',
        'time' => '2025-09-14 09:48:18',
        'message' => 'alhmandulillah saya telah menunaikan kewajiban saya sebagai orang tua untuk meng Aqiqahkan anak saya , saya ingin berbagi pengalaman kepada ayah bunda yg ingin mencari referensi Tempat Aqiqah, saya mendapat referensi Sahabat Aqiqah Tangerang Dari Google, awalnya saya ragu apakah benar harga Aqiqah Semurah ini, setelah saya hub via WA operatornya sangat ramah dan sangat membantu sekali, meskipun keuangan saya tipis mereka masih mau melayani dan memberikan referensi solusi , dengan harga kurang dari 5 juta saya bisa men Aqiqahkan anak laki-laki saya dengan paket 100 box , paket nasi box datang tepat waktu,driver nya ramah,masakan nya tidak mengecewakan, jadi jangan ragu ayah dan bunda untuk memilih Sahabat Aqiqah sebagai solusi,saya tidak ada endorse , saya hanya mengatakan the real situation apa yg saya alami , sukses selalu Sahabat Aqiqah dan Tetap jaga service yg Sudah bagus ini, salam',
    ],
    [
        'name' => 'Kengia Nuggraha',
        'time' => '2025-09-14 09:48:12',
        'message' => 'Alhamdulillah 3x aqiqah saya pake sahabat aqiqaah tidak pernah kecewa sekali pun sedikit pun, 2x aqiqah anak saya 1x ponakan saya, dan kmrn saya juga rekomendasiin sahabat saya untuk pake jasa sahabat aqiqah ini, alhamdulillahnya dia aqiqahin anaknya juga pake sahabat aqiqah, dan dia pun rekomendasiin untuk kelurganya.. saya pun berencana mau aqiqahin diri sndiri pake sahabat aqiqah, semoga nnti ada rezekynya biar bisa aqiqah aamiin.. mkanannya enak favorit saya tongseng dan lada hitam, packingnya bagus dan hygienis, pelayanannya ramah dan fast respon, pengirimannya ontime, souvenirnya kmrn saya di kasih bnyak.. mksih ya sahabat aqiqah emg the best, harga murah tapi kualitas mewah.. saya pertama kali pake sahabat aqiqah th 2021 dri yg blm buka ruko pemasaran di Balaraja sampe skrg udh ada di Balaraja, seneng deh makin Deket dengan sahabat aqiqah.. terimakasih bnyak sudah mbersamai aqiqah anak" kami 🙏',
    ],
    [
        'name' => 'Yeyes Sulistian',
        'time' => '2025-09-14 09:48:06',
        'message' => 'Puas banget pake jasa Sahabat Aqiqah, mulai dari pelayanannya fast respon, rasa masakannya enak kata yang makan, kemasan boxnya juga bagus keliatan mewah, isinya juga epik mulai dari bumbu sate yang di pisah dan masing masing lauknya di kemas rapih jadi agak tahan lama, dapet bonus boneka domba dan gelas yang bisa di cetak foto dedenya, dan bonus sepeda juga lagi ❤️',
    ],
    [
        'name' => 'Ratnadilla Janeeta22',
        'time' => '2025-09-14 09:48:00',
        'message' => 'Ma sya Allah ,suka ,puas mantab sdh order aqiqah di sahabat aqiqah tangerang.penyajian nya rapih,untuk rasa alhamdulilah tetangga bilang enak,menu sesuai di brosur ,dpt tas nya jg jd kita tdk perlu beli plastik,dan untuk sertifikat nya ma sya Allah keren sekali,smg makin sukses ke depan nya untuk sahabat aqiqah,aamiin. Untuk pelayanan nya pun resopon nya cpt ,,,untuk foto maaf saya tdk sempat lampirkan krn repot wkt acara🫶🙏 .terima kasih sahabat aqiqah',
    ],
];
$description = 'Ulasan Google';

$dry = in_array('--dry-run', $argv ?? [], true);
$db = sb_db();
$have = array_column($db->query('SELECT name FROM testimoni')->fetch_all(MYSQLI_ASSOC), 'name');
$todo = array_values(array_filter($reviews, fn ($r) => !in_array(sb_testi_html($r['name']), $have, true)));
echo 'rows: ', count($have), ', to add: ', count($todo), "\n";
if (!$todo) {
    exit;
}

$bak = 'testimoni_bak_' . date('Ymd') . '_site';
if (!$dry && !$db->query("SHOW TABLES LIKE '$bak'")->num_rows) {
    $db->query("CREATE TABLE `$bak` LIKE testimoni");
    $db->query("INSERT INTO `$bak` SELECT * FROM testimoni");
    echo "backup $bak: ", $db->query("SELECT COUNT(*) n FROM `$bak`")->fetch_assoc()['n'], " rows\n";
}

$st = $db->prepare("INSERT INTO testimoni (name, description, time, message, image, active) VALUES (?, ?, ?, ?, '', 1)");
foreach ($todo as $r) {
    $name = sb_testi_html($r['name']);
    $desc = sb_testi_html($description);
    $msg = sb_testi_html($r['message'], true);
    echo ($dry ? '[dry-run] ' : ''), $name, ' | ', $r['time'], ' | ', strlen($msg), " bytes\n";
    if (!$dry) {
        $st->bind_param('ssss', $name, $desc, $r['time'], $msg);
        $st->execute();
        echo '  id ', $db->insert_id, "\n";
    }
}
