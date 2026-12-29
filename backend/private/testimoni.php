<?php
// Testimonials shown in the app (table `testimoni`): three at random on the
// Aqiqah page and all of them on the Testimoni page. Managed from the admin
// (admin/testimoni.php).
//
// The app renders name, description and message as HTML, and the table is
// latin1: text is stored HTML-escaped, line breaks as <br>, and characters
// outside latin1 (emoji) as numeric entities such as &#x1f44d;.
declare(strict_types=1);
require_once __DIR__ . '/articles.php';

const SB_TESTI_IMG_DIR = '/home/sahaba89/public_html/sahabat_bumil/testimoni';
const SB_TESTI_IMG_URL = 'https://sahabataqiqah.co.id/sahabat_bumil/testimoni';
const SB_TESTI_LIMITS = ['name' => 60, 'description' => 80];

/** Plain text from the admin → the HTML stored for the app. */
function sb_testi_html(string $text, bool $multiline = false): string
{
    $text = str_replace("\r", '', trim($text));
    $text = $multiline
        ? (string) preg_replace("/\n{3,}/", "\n\n", implode("\n", array_map('rtrim', explode("\n", $text))))
        : (string) preg_replace('/\s+/', ' ', $text);
    $html = htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if ($multiline) {
        $html = str_replace("\n", '<br>', $html);
    }
    return mb_encode_numericentity($html, [0x100, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8', true);
}

/** Stored HTML → plain text for the admin's form. */
function sb_testi_text(string $html): string
{
    $t = (string) preg_replace('~<br\s*/?>~i', "\n", $html);
    // Older rows write emoji without the closing ";" (&#x1f44d&#x1f44d).
    $t = (string) preg_replace('/&#(x[0-9a-f]++|[0-9]++)(?!;)/i', '&#$1;', $t);
    return trim(html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** All testimonials, newest first. */
function sb_testi_all(): array
{
    return sb_db()->query('SELECT * FROM testimoni ORDER BY active DESC, time DESC, id DESC')->fetch_all(MYSQLI_ASSOC);
}

function sb_testi(int $id): ?array
{
    $st = sb_db()->prepare('SELECT * FROM testimoni WHERE id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

/** Deletes a photo uploaded from the admin, if no testimonial uses it any more. */
function sb_testi_drop_image(string $url): void
{
    $name = basename($url);
    if (!str_starts_with($url, SB_TESTI_IMG_URL . '/up_testi_') || !preg_match('/^up_testi_\d{8}_[0-9a-f]{12}\.(jpg|png|webp)$/', $name)) {
        return; // the original photos are kept
    }
    $st = sb_db()->prepare('SELECT COUNT(*) AS n FROM testimoni WHERE image = ?');
    $st->bind_param('s', $url);
    $st->execute();
    if ((int) $st->get_result()->fetch_assoc()['n'] === 0) {
        @unlink(SB_TESTI_IMG_DIR . '/' . $name);
    }
}
