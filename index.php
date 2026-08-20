<?php
/**
 * CMS-Proyekt — Tək fayllı CMS (WordPress-ə bənzər, lakin təhlükəsiz)
 * PHP + SQLite. Həm admin paneli, həm də vebsaytın özü bu fayldadır.
 * Hostingə yükləmək üçün bu faylı və data qovluğunu yükləmək kifayətdir.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

session_start();

/* ============================================================
 * 1. KONFİQ
 * ============================================================ */
define('DB_FILE', __DIR__ . '/data/cms.db');
define('DATA_DIR', __DIR__ . '/data');
define('UPLOAD_DIR', __DIR__ . '/uploads');

/* ============================================================
 * 2. MƏLUMAT BAZASI (SQLite)
 * ============================================================ */
if (!is_dir(DATA_DIR)) { @mkdir(DATA_DIR, 0777, true); }
if (!is_dir(UPLOAD_DIR)) { @mkdir(UPLOAD_DIR, 0777, true); }

function db() {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA journal_mode=WAL;');
    }
    return $pdo;
}

function db_init() {
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        key TEXT PRIMARY KEY, value TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT UNIQUE, password TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT, slug TEXT UNIQUE, blocks TEXT,
        published INTEGER DEFAULT 1, created_at TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT, email TEXT, subject TEXT, body TEXT,
        is_read INTEGER DEFAULT 0, created_at TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS products (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT, price REAL, description TEXT, image TEXT,
        stock INTEGER DEFAULT 0, created_at TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        customer_name TEXT, customer_email TEXT, items TEXT,
        total REAL, status TEXT DEFAULT 'yeni', created_at TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS tickets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT, email TEXT, subject TEXT, body TEXT,
        status TEXT DEFAULT 'açıq', reply TEXT, created_at TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS posts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT, slug TEXT UNIQUE, content TEXT, image TEXT,
        published INTEGER DEFAULT 1, created_at TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS forms (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT, fields TEXT, created_at TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS form_submissions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        form_id INTEGER, data TEXT, created_at TEXT)");

    // Defolt parametrlər
    $defaults = [
        'site_name' => 'Mənim Saytım',
        'site_tagline' => 'Xoş gəlmisiniz',
        'admin_user' => 'admin',
        'admin_pass' => password_hash('admin123', PASSWORD_DEFAULT),
        'header_logo' => '',
        'header_html' => '',
        'footer_html' => '',
        'primary_color' => '#2563eb',
        'custom_css' => '',
        'header_style' => '1',
    ];
    foreach ($defaults as $k => $v) {
        $st = $pdo->prepare("SELECT COUNT(*) c FROM settings WHERE key=?");
        $st->execute([$k]);
        if ($st->fetch()['c'] == 0) {
            $ins = $pdo->prepare("INSERT INTO settings (key,value) VALUES (?,?)");
            $ins->execute([$k, $v]);
        }
    }

    // Dizayn rejimi: mövcud quraşdırmada defolt 'blocks', yeni quraşdırmada setup wizard
    $st = $pdo->prepare("SELECT COUNT(*) c FROM settings WHERE key='design_mode'");
    $st->execute();
    $hasMode = $st->fetch()['c'] > 0;
    if (!$hasMode) {
        $st = $pdo->query("SELECT COUNT(*) c FROM pages");
        $hasPages = $st->fetch()['c'] > 0;
        if ($hasPages) {
            $ins = $pdo->prepare("INSERT INTO settings (key,value) VALUES ('design_mode','blocks')");
            $ins->execute();
        }
    }
}
db_init();

function create_default_home($mode) {
    if ($mode === 'builder') {
        $blocks = json_encode([
            ['type' => 'hero', 'settings' => [
                'title' => 'Xoş gəlmisiniz',
                'subtitle' => 'Bu sizin yeni vebsaytınızdır. Builder rejimində blokları sürükləyib yerləşdirin.',
                'button_text' => 'Əlaqə',
                'button_link' => '#contact',
                'bg_color' => '#1f2937',
            ]],
            ['type' => 'features', 'settings' => [
                'title' => 'Xüsusiyyətlərimiz',
                'items' => "Sürətli | Yüksək performans\nTəhlükəsiz | Qorunan məlumatlar\nMüasir | Responsive dizayn",
            ]],
            ['type' => 'text', 'settings' => [
                'heading' => 'Haqqımızda',
                'content' => 'Bu mətn blokudur. Builder-də üzərinə klikləyib redaktə edə bilərsiniz.',
            ]],
            ['type' => 'contact_form', 'settings' => [
                'title' => 'Bizimlə əlaqə',
            ]],
        ]);
    } else {
        $blocks = json_encode([
            ['type' => 'hero', 'settings' => [
                'title' => 'Xoş gəlmisiniz',
                'subtitle' => 'Bu sizin yeni vebsaytınızdır. Admin panelindən redaktə edin.',
                'button_text' => 'Əlaqə',
                'button_link' => '#contact',
                'bg_color' => '#1f2937',
            ]],
            ['type' => 'text', 'settings' => [
                'heading' => 'Haqqımızda',
                'content' => 'Bu mətn blokudur. Admin panelindən dəyişə bilərsiniz.',
            ]],
            ['type' => 'contact_form', 'settings' => [
                'title' => 'Bizimlə əlaqə',
            ]],
        ]);
    }
    $ins = db()->prepare("INSERT INTO pages (title,slug,blocks,published,created_at) VALUES (?,?,?,1,?)");
    $ins->execute(['Ana Səhifə', 'home', $blocks, date('Y-m-d H:i:s')]);
}

function setup_wizard() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $mode = ($_POST['design_mode'] ?? '') === 'builder' ? 'builder' : 'blocks';
        set_setting('design_mode', $mode);
        create_default_home($mode);
        redirect('?admin');
    }
    echo '<!DOCTYPE html><html lang="az"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Dizayn rejimi seçin</title><style>' . admin_css() . '</style></head><body>';
    echo '<div style="max-width:760px;margin:60px auto;padding:0 20px">';
    echo '<h1 style="text-align:center;margin-bottom:8px">Saytınızı necə quracaqsınız?</h1>'
        . '<p style="text-align:center;color:#6b7280;margin-bottom:30px">İki dizayn rejimindən birini seçin. Sonra Parametrlərdən dəyişə bilərsiniz.</p>';
    echo '<form method="post" style="display:grid;grid-template-columns:1fr 1fr;gap:20px">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
    echo '<label style="cursor:pointer;border:2px solid #e5e7eb;border-radius:10px;padding:24px;display:block;text-align:center">'
        . '<input type="radio" name="design_mode" value="blocks" checked style="width:auto;margin-bottom:10px">'
        . '<h2 style="margin-bottom:8px">Blok rejimi</h2>'
        . '<p style="color:#6b7280;font-size:.9rem">Hər bloku ayrıca düymə ilə əlavə edib, form ilə doldurursunuz. Sadə və aydın.</p></label>';
    echo '<label style="cursor:pointer;border:2px solid #e5e7eb;border-radius:10px;padding:24px;display:block;text-align:center">'
        . '<input type="radio" name="design_mode" value="builder" style="width:auto;margin-bottom:10px">'
        . '<h2 style="margin-bottom:8px">Builder rejimi</h2>'
        . '<p style="color:#6b7280;font-size:.9rem">Blokları sürükləyib (drag & drop) səhifəyə yerləşdirir, sıralayırsınız. WordPress kimi vizual.</p></label>';
    echo '<div style="grid-column:1/-1;text-align:center"><button class="btn" style="padding:14px 40px;font-size:1.05rem" type="submit">Davam et</button></div>';
    echo '</form></div></body></html>';
}

/* ============================================================
 * 3. KÖMƏKÇİ FUNKSİYALAR
 * ============================================================ */
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function setting($k, $def = '') {
    $st = db()->prepare("SELECT value FROM settings WHERE key=?");
    $st->execute([$k]);
    $r = $st->fetch();
    return $r ? $r['value'] : $def;
}
function set_setting($k, $v) {
    $st = db()->prepare("INSERT INTO settings (key,value) VALUES (?,?)
        ON CONFLICT(key) DO UPDATE SET value=excluded.value");
    $st->execute([$k, $v]);
}
function is_admin() { return !empty($_SESSION['admin']); }
function require_admin() {
    if (!is_admin()) { header('Location: ?admin'); exit; }
}
function redirect($url) { header('Location: ' . $url); exit; }
function flash($msg) { $_SESSION['flash'] = $msg; }
function get_flash() {
    if (!empty($_SESSION['flash'])) { $m = $_SESSION['flash']; unset($_SESSION['flash']); return $m; }
    return '';
}
function slugify($s) {
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-');
}
function csrf_token() {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['csrf'];
}
function csrf_check() {
    $token = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (empty($token) || $token !== ($_SESSION['csrf'] ?? '')) {
        die('CSRF yoxlaması uğursuz oldu.');
    }
}
/* ============================================================
 * 4. BLOK RENDER (İctimai vebsayt)
 * ============================================================ */
function block_types() {
    return [
        'hero'          => 'Hero (başlıq bölməsi)',
        'text'          => 'Mətn',
        'image'         => 'Şəkil',
        'gallery'       => 'Qalereya',
        'features'      => 'Xüsusiyyətlər',
        'contact_form'  => 'Kontakt formu',
        'product_grid'  => 'Məhsul qridi',
        'faq'           => 'FAQ (sual-cavab)',
        'support_form'  => 'Texniki dəstək formu',
        'cta'           => 'CTA (hərəkətə çağırış)',
        'html'          => 'HTML kodu',
        'news_list'     => 'Xəbərlər siyahısı',
        'custom_form'   => 'Xüsusi form (form builder)',
        'video'         => 'Video',
        'columns'       => 'Sütunlar (çox sütunlu)',
        'button'        => 'Düymə',
        'testimonial'   => 'Rəy (testimonial)',
        'pricing'       => 'Qiymət cədvəli',
        'team'          => 'Komanda üzvləri',
        'stats'         => 'Statistika (sayğaclar)',
        'map'           => 'Xəritə (Google Maps)',
        'spacer'        => 'Boşluq (spacer)',
        'divider'       => 'Ayırıcı xətt',
    ];
}

function render_block($block) {
    $t = $block['type'] ?? '';
    $s = $block['settings'] ?? [];
    $out = '';
    switch ($t) {
        case 'hero':
            $bg = e($s['bg_color'] ?? '#1f2937');
            $out = '<section class="hero" style="background:' . $bg . '">'
                . '<div class="container"><h1>' . e($s['title'] ?? '') . '</h1>'
                . '<p>' . e($s['subtitle'] ?? '') . '</p>';
            if (!empty($s['button_text'])) {
                $out .= '<a class="btn" href="' . e($s['button_link'] ?? '#') . '">' . e($s['button_text']) . '</a>';
            }
            $out .= '</div></section>';
            break;
        case 'text':
            $out = '<section class="text-block"><div class="container">'
                . '<h2>' . e($s['heading'] ?? '') . '</h2>'
                . '<div class="content">' . nl2br(e($s['content'] ?? '')) . '</div>'
                . '</div></section>';
            break;
        case 'image':
            $out = '<section class="image-block"><div class="container">'
                . '<img src="' . e($s['url'] ?? '') . '" alt="' . e($s['caption'] ?? '') . '">'
                . (!empty($s['caption']) ? '<p class="caption">' . e($s['caption']) . '</p>' : '')
                . '</div></section>';
            break;
        case 'gallery':
            $urls = array_filter(array_map('trim', explode("\n", $s['images'] ?? '')));
            $out = '<section class="gallery"><div class="container"><div class="gallery-grid">';
            foreach ($urls as $u) { $out .= '<img src="' . e($u) . '" alt="">'; }
            $out .= '</div></div></section>';
            break;
        case 'features':
            $items = array_filter(array_map('trim', explode("\n", $s['items'] ?? '')));
            $out = '<section class="features"><div class="container"><h2>' . e($s['title'] ?? '') . '</h2><div class="feature-grid">';
            foreach ($items as $it) {
                $parts = explode('|', $it, 2);
                $out .= '<div class="feature"><h3>' . e($parts[0]) . '</h3>'
                    . '<p>' . e($parts[1] ?? '') . '</p></div>';
            }
            $out .= '</div></div></section>';
            break;
        case 'contact_form':
            $out = '<section class="contact" id="contact"><div class="container">'
                . '<h2>' . e($s['title'] ?? 'Bizimlə əlaqə') . '</h2>'
                . '<form method="post" action="?action=contact">'
                . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
                . '<input type="text" name="name" placeholder="Adınız" required>'
                . '<input type="email" name="email" placeholder="E-poçt" required>'
                . '<input type="text" name="subject" placeholder="Mövzu">'
                . '<textarea name="body" placeholder="Mesajınız" required></textarea>'
                . '<button class="btn" type="submit">Göndər</button></form></div></section>';
            break;
        case 'product_grid':
            $out = '<section class="shop"><div class="container"><h2>' . e($s['title'] ?? 'Məhsullar') . '</h2><div class="product-grid">';
            $limit = (int)($s['limit'] ?? 12);
            $rows = db()->query("SELECT * FROM products ORDER BY id DESC LIMIT " . $limit)->fetchAll();
            foreach ($rows as $p) {
                $out .= '<div class="product"><div class="p-img">'
                    . ($p['image'] ? '<img src="' . e($p['image']) . '" alt="">' : '')
                    . '</div><h3>' . e($p['name']) . '</h3>'
                    . '<p class="price">' . number_format($p['price'], 2) . ' AZN</p>'
                    . '<p class="desc">' . e($p['description']) . '</p>'
                    . '<form method="post" action="?action=add_to_cart">'
                    . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
                    . '<input type="hidden" name="product_id" value="' . (int)$p['id'] . '">'
                    . '<button class="btn" type="submit">Səbətə at</button></form></div>';
            }
            $out .= '</div></div></section>';
            break;
        case 'faq':
            $items = array_filter(array_map('trim', explode("\n", $s['items'] ?? '')));
            $out = '<section class="faq"><div class="container"><h2>' . e($s['title'] ?? 'FAQ') . '</h2>';
            foreach ($items as $it) {
                $parts = explode('|', $it, 2);
                $out .= '<details><summary>' . e($parts[0]) . '</summary><p>' . e($parts[1] ?? '') . '</p></details>';
            }
            $out .= '</div></section>';
            break;
        case 'support_form':
            $out = '<section class="support"><div class="container">'
                . '<h2>' . e($s['title'] ?? 'Texniki dəstək') . '</h2>'
                . '<form method="post" action="?action=support">'
                . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
                . '<input type="text" name="name" placeholder="Adınız" required>'
                . '<input type="email" name="email" placeholder="E-poçt" required>'
                . '<input type="text" name="subject" placeholder="Mövzu" required>'
                . '<textarea name="body" placeholder="Probleminizi yazın" required></textarea>'
                . '<button class="btn" type="submit">Göndər</button></form></div></section>';
            break;
        case 'cta':
            $out = '<section class="cta"><div class="container"><h2>' . e($s['title'] ?? '') . '</h2>'
                . '<p>' . e($s['subtitle'] ?? '') . '</p>'
                . (!empty($s['button_text']) ? '<a class="btn" href="' . e($s['button_link'] ?? '#') . '">' . e($s['button_text']) . '</a>' : '')
                . '</div></section>';
            break;
        case 'html':
            $out = '<section class="raw-html"><div class="container">' . ($s['code'] ?? '') . '</div></section>';
            break;
        case 'news_list':
            $limit = (int)($s['limit'] ?? 6);
            $rows = db()->query("SELECT * FROM posts WHERE published=1 ORDER BY id DESC LIMIT " . $limit)->fetchAll();
            $out = '<section class="news"><div class="container"><h2>' . e($s['title'] ?? 'Xəbərlər') . '</h2><div class="news-grid">';
            foreach ($rows as $n) {
                $out .= '<article class="news-item"><a href="?page=news&id=' . (int)$n['id'] . '">'
                    . ($n['image'] ? '<img src="' . e($n['image']) . '" alt="">' : '')
                    . '<h3>' . e($n['title']) . '</h3>'
                    . '<p>' . e(mb_substr(strip_tags($n['content']), 0, 120)) . '…</p>'
                    . '<span class="date">' . e(date('d.m.Y', strtotime($n['created_at']))) . '</span>'
                    . '</a></article>';
            }
            $out .= '</div></div></section>';
            break;
        case 'custom_form':
            $fid = (int)($s['form_id'] ?? 0);
            $st = db()->prepare("SELECT * FROM forms WHERE id=?");
            $st->execute([$fid]);
            $form = $st->fetch();
            if (!$form) { break; }
            $fields = json_decode($form['fields'] ?: '[]', true) ?: [];
            $out = '<section class="custom-form"><div class="container"><h2>' . e($s['title'] ?? $form['name']) . '</h2>';
            $out .= '<form method="post" action="?action=submit_form&id=' . $fid . '">'
                . '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
            foreach ($fields as $fld) {
                $name = 'f_' . $fld['name'];
                $label = e($fld['label'] ?? $fld['name']);
                $req = !empty($fld['required']) ? ' required' : '';
                $ph = e($fld['placeholder'] ?? '');
                $type = $fld['type'] ?? 'text';
                if ($type === 'textarea') {
                    $out .= '<label>' . $label . '</label><textarea name="' . $name . '" placeholder="' . $ph . '"' . $req . '></textarea>';
                } elseif ($type === 'select') {
                    $out .= '<label>' . $label . '</label><select name="' . $name . '"' . $req . '>';
                    foreach (explode("\n", $fld['options'] ?? '') as $opt) {
                        $opt = trim($opt);
                        if ($opt !== '') { $out .= '<option value="' . e($opt) . '">' . e($opt) . '</option>'; }
                    }
                    $out .= '</select>';
                } else {
                    $out .= '<label>' . $label . '</label><input type="' . e($type) . '" name="' . $name . '" placeholder="' . $ph . '"' . $req . '>';
                }
            }
            $out .= '<button class="btn" type="submit">' . e($s['button_text'] ?? 'Göndər') . '</button></form></div></section>';
            break;
        case 'video':
            $url = $s['url'] ?? '';
            $embed = $url;
            if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/)([\w-]+)#', $url, $m)) {
                $embed = 'https://www.youtube.com/embed/' . $m[1];
            } elseif (preg_match('#vimeo\.com/(\d+)#', $url, $m)) {
                $embed = 'https://player.vimeo.com/video/' . $m[1];
            }
            $out = '<section class="video-block"><div class="container">'
                . (!empty($s['title']) ? '<h2>' . e($s['title']) . '</h2>' : '')
                . '<div class="video-wrap"><iframe src="' . e($embed) . '" frameborder="0" allowfullscreen></iframe></div>'
                . '</div></section>';
            break;
        case 'columns':
            $cols = (int)($s['cols'] ?? 2);
            $col1 = $s['col1'] ?? '';
            $col2 = $s['col2'] ?? '';
            $col3 = $s['col3'] ?? '';
            $col4 = $s['col4'] ?? '';
            $arr = [$col1, $col2, $col3, $col4];
            $out = '<section class="columns"><div class="container"><div class="col-grid" style="grid-template-columns:repeat(' . $cols . ',1fr)">';
            for ($i = 0; $i < $cols; $i++) {
                $out .= '<div class="col">' . nl2br(e($arr[$i] ?? '')) . '</div>';
            }
            $out .= '</div></div></section>';
            break;
        case 'button':
            $out = '<section class="button-block"><div class="container" style="text-align:' . e($s['align'] ?? 'center') . '">'
                . '<a class="btn" style="background:' . e($s['color'] ?? '') . '" href="' . e($s['link'] ?? '#') . '">' . e($s['text'] ?? 'Düymə') . '</a>'
                . '</div></section>';
            break;
        case 'testimonial':
            $items = array_filter(array_map('trim', explode("\n", $s['items'] ?? '')));
            $out = '<section class="testimonials"><div class="container"><h2>' . e($s['title'] ?? 'Rəylər') . '</h2><div class="testimonial-grid">';
            foreach ($items as $it) {
                $parts = explode('|', $it, 2);
                $out .= '<div class="testimonial"><p class="quote">“' . e($parts[0]) . '”</p>'
                    . '<p class="author">— ' . e($parts[1] ?? '') . '</p></div>';
            }
            $out .= '</div></div></section>';
            break;
        case 'pricing':
            $items = array_filter(array_map('trim', explode("\n", $s['items'] ?? '')));
            $out = '<section class="pricing"><div class="container"><h2>' . e($s['title'] ?? 'Qiymətlər') . '</h2><div class="pricing-grid">';
            foreach ($items as $it) {
                $parts = explode('|', $it, 3);
                $out .= '<div class="price-card"><h3>' . e($parts[0]) . '</h3>'
                    . '<p class="amount">' . e($parts[1] ?? '') . '</p>'
                    . '<p>' . e($parts[2] ?? '') . '</p></div>';
            }
            $out .= '</div></div></section>';
            break;
        case 'team':
            $items = array_filter(array_map('trim', explode("\n", $s['items'] ?? '')));
            $out = '<section class="team"><div class="container"><h2>' . e($s['title'] ?? 'Komandamız') . '</h2><div class="team-grid">';
            foreach ($items as $it) {
                $parts = explode('|', $it, 3);
                $out .= '<div class="member"><h3>' . e($parts[0]) . '</h3>'
                    . '<p class="role">' . e($parts[1] ?? '') . '</p>'
                    . '<p>' . e($parts[2] ?? '') . '</p></div>';
            }
            $out .= '</div></div></section>';
            break;
        case 'stats':
            $items = array_filter(array_map('trim', explode("\n", $s['items'] ?? '')));
            $out = '<section class="stats-block"><div class="container"><div class="stats-grid">';
            foreach ($items as $it) {
                $parts = explode('|', $it, 2);
                $out .= '<div class="stat-item"><span class="num">' . e($parts[0]) . '</span>'
                    . '<span class="lbl">' . e($parts[1] ?? '') . '</span></div>';
            }
            $out .= '</div></div></section>';
            break;
        case 'map':
            $out = '<section class="map-block"><div class="container">'
                . '<iframe src="' . e($s['url'] ?? '') . '" style="width:100%;height:400px;border:0" allowfullscreen loading="lazy"></iframe>'
                . '</div></section>';
            break;
        case 'spacer':
            $out = '<div style="height:' . (int)($s['height'] ?? 40) . 'px"></div>';
            break;
        case 'divider':
            $out = '<div class="container"><hr style="border:none;border-top:1px solid #e5e7eb;margin:' . (int)($s['margin'] ?? 30) . 'px 0"></div>';
            break;
    }
    return $out;
}

function render_page($page) {
    $blocks = json_decode($page['blocks'] ?? '[]', true) ?: [];
    $out = '';
    foreach ($blocks as $b) { $out .= render_block($b); }
    return $out;
}
/* ============================================================
 * 5. İCTİMAİ VƏBSAYT LAYOUT + CSS
 * ============================================================ */
function site_css() {
    return <<<CSS
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Segoe UI',Arial,sans-serif;color:#1f2937;line-height:1.6}
.container{max-width:1100px;margin:0 auto;padding:0 20px}
header.site{background:#111827;color:#fff;padding:16px 0}
header.site .container{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap}
header.site .logo{font-size:1.4rem;font-weight:700;color:#fff;text-decoration:none}
nav.site a{color:#d1d5db;text-decoration:none;margin-left:18px}
nav.site a:hover{color:#fff}
.hero{color:#fff;padding:90px 0;text-align:center}
.hero h1{font-size:2.6rem;margin-bottom:14px}
.hero p{font-size:1.2rem;max-width:640px;margin:0 auto 24px;opacity:.9}
.btn{display:inline-block;background:#2563eb;color:#fff;padding:12px 26px;border-radius:6px;text-decoration:none;border:none;cursor:pointer;font-size:1rem}
.btn:hover{background:#1d4ed8}
section{padding:50px 0}
section h2{font-size:1.9rem;margin-bottom:20px}
.text-block .content{font-size:1.05rem}
.image-block img{max-width:100%;border-radius:8px}
.caption{color:#6b7280;margin-top:8px;text-align:center}
.gallery-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px}
.gallery-grid img{width:100%;height:180px;object-fit:cover;border-radius:8px}
.feature-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:20px}
.feature{background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:22px}
.feature h3{margin-bottom:8px}
form input,form textarea{width:100%;padding:12px;margin-bottom:12px;border:1px solid #d1d5db;border-radius:6px;font-size:1rem;font-family:inherit}
form textarea{min-height:120px}
.product-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:20px}
.product{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;text-align:center}
.product .p-img{height:150px;display:flex;align-items:center;justify-content:center;background:#f3f4f6;border-radius:6px;margin-bottom:10px;overflow:hidden}
.product .p-img img{max-width:100%;max-height:100%}
.product .price{color:#2563eb;font-weight:700;font-size:1.2rem;margin:6px 0}
.product .desc{color:#6b7280;font-size:.9rem;margin-bottom:10px}
.faq details{background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:14px 18px;margin-bottom:10px}
.faq summary{cursor:pointer;font-weight:600}
.cta{background:#111827;color:#fff;text-align:center}
.cta p{opacity:.85;margin-bottom:20px}
footer.site{background:#111827;color:#9ca3af;text-align:center;padding:24px 0;margin-top:40px}
.alert{max-width:1100px;margin:16px auto;padding:12px 20px;border-radius:6px;background:#dcfce7;color:#166534;border:1px solid #86efac}
.alert.error{background:#fee2e2;color:#991b1b;border-color:#fca5a5}
.cart-bar{background:#f3f4f6;padding:10px 0;border-bottom:1px solid #e5e7eb}
.cart-bar .container{display:flex;justify-content:flex-end;align-items:center;gap:14px}
.news-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:20px}
.news-item{background:#fff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden}
.news-item a{color:inherit;text-decoration:none}
.news-item img{width:100%;height:160px;object-fit:cover}
.news-item h3{padding:12px 14px 4px;font-size:1.1rem}
.news-item p{padding:0 14px;color:#6b7280;font-size:.9rem}
.news-item .date{display:block;padding:8px 14px 14px;color:#9ca3af;font-size:.8rem}
.video-wrap{position:relative;padding-bottom:56.25%;height:0}
.video-wrap iframe{position:absolute;top:0;left:0;width:100%;height:100%;border-radius:8px}
.col-grid{display:grid;gap:20px}
.col{background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:20px}
.button-block{padding:20px 0}
.testimonial-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px}
.testimonial{background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:22px}
.testimonial .quote{font-style:italic;margin-bottom:10px}
.testimonial .author{color:#6b7280;font-weight:600}
.pricing-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:20px}
.price-card{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:24px;text-align:center}
.price-card .amount{font-size:1.8rem;font-weight:700;color:#2563eb;margin:8px 0}
.team-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:20px}
.member{background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:20px;text-align:center}
.member .role{color:#2563eb;font-weight:600;margin:4px 0}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:20px;text-align:center}
.stat-item .num{font-size:2.2rem;font-weight:700;color:#2563eb;display:block}
.stat-item .lbl{color:#6b7280}
.news-single img{max-width:100%;border-radius:8px;margin-bottom:16px}
.news-single .date{color:#9ca3af;margin-bottom:12px;display:block}
.news-single .content{font-size:1.05rem}
.header-center-inner{flex-direction:column;align-items:center;gap:10px;padding:6px 0}
.hc-brand .logo{font-size:1.6rem}
.hc-nav{margin-top:4px}
.hc-nav a{margin:0 12px}
.header-topbar .topbar{background:#1f2937;color:#d1d5db;font-size:.85rem;padding:8px 0;text-align:center}
.header-topbar .topbar a{color:#fff;margin:0 8px}
.header-topbar-inner{display:flex;justify-content:space-between;align-items:center;padding:14px 0}
CSS;
}

function site_header() {
    $site_name = setting('site_name', 'Mənim Saytım');
    $logo = setting('header_logo');
    $style = setting('header_style', '1');
    $pages = db()->query("SELECT * FROM pages WHERE published=1 ORDER BY id ASC")->fetchAll();
    $nav = '';
    foreach ($pages as $p) {
        $nav .= '<a href="?page=' . e($p['slug']) . '">' . e($p['title']) . '</a>';
    }
    $brand = $logo
        ? '<a class="logo" href="?page=home"><img src="' . e($logo) . '" alt="' . e($site_name) . '" style="height:40px"></a>'
        : '<a class="logo" href="?page=home">' . e($site_name) . '</a>';
    $extra = setting('header_html');

    if ($style === '2') {
        // Mərkəzləşdirilmiş: loqo yuxarıda ortada, nav aşağıda
        return '<header class="site header-center"><div class="container header-center-inner">'
            . '<div class="hc-brand">' . $brand . '</div>'
            . '<nav class="site hc-nav">' . $nav . '</nav>'
            . '</div>'
            . ($extra ? '<div class="header-extra">' . $extra . '</div>' : '')
            . '</header>';
    }
    if ($style === '3') {
        // Üst bar + loqo + nav: yuxarıda əlaqə/sosial barı, altında loqo və nav
        return '<header class="site header-topbar">'
            . ($extra ? '<div class="topbar">' . $extra . '</div>' : '')
            . '<div class="container header-topbar-inner">' . $brand . '<nav class="site">' . $nav . '</nav></div>'
            . '</header>';
    }
    // Stil 1 (defolt): loqo solda, nav sağda
    return '<header class="site"><div class="container">' . $brand . '<nav class="site">' . $nav . '</nav></div>'
        . ($extra ? '<div class="header-extra">' . $extra . '</div>' : '')
        . '</header>';
}

function site_footer() {
    $site_name = setting('site_name', 'Mənim Saytım');
    $footer = setting('footer_html');
    if ($footer) {
        return '<footer class="site"><div class="container">' . $footer . '</div></footer>';
    }
    return '<footer class="site"><div class="container">&copy; ' . date('Y') . ' ' . e($site_name) . '</div></footer>';
}

function public_site($page, $flash = '') {
    $site_name = setting('site_name', 'Mənim Saytım');
    $primary = setting('primary_color', '#2563eb');
    $custom_css = setting('custom_css');
    $cart_count = isset($_SESSION['cart']) ? array_sum($_SESSION['cart']) : 0;
    $flash_html = $flash ? '<div class="alert">' . e($flash) . '</div>' : '';
    $cart_html = $cart_count > 0
        ? '<a class="btn" href="?page=cart">Səbət (' . $cart_count . ')</a>'
        : '';
    echo '<!DOCTYPE html><html lang="az"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . e($page['title']) . ' — ' . e($site_name) . '</title>'
        . '<style>' . site_css() . '</style>'
        . '<style>:root{--primary:' . e($primary) . '}.btn{background:var(--primary)}.btn:hover{filter:brightness(.9)}.price-card .amount{color:var(--primary)}.member .role{color:var(--primary)}.stat-item .num{color:var(--primary)}</style>'
        . ($custom_css ? '<style>' . $custom_css . '</style>' : '')
        . '</head><body>';
    echo site_header();
    if ($cart_count > 0) {
        echo '<div class="cart-bar"><div class="container">' . $cart_html . '</div></div>';
    }
    echo $flash_html;
    echo render_page($page);
    echo site_footer();
    echo '</body></html>';
}
/* ============================================================
 * 6. İCTİMAİ AKSİYALAR
 * ============================================================ */
function handle_public_action() {
    $action = $_GET['action'] ?? '';
    if ($action === 'contact') {
        csrf_check();
        $st = db()->prepare("INSERT INTO messages (name,email,subject,body,created_at) VALUES (?,?,?,?,?)");
        $st->execute([trim($_POST['name']), trim($_POST['email']), trim($_POST['subject']), trim($_POST['body']), date('Y-m-d H:i:s')]);
        flash('Mesajınız göndərildi. Təşəkkürlər!');
        redirect('?page=' . ($_GET['back'] ?? 'home'));
    }
    if ($action === 'support') {
        csrf_check();
        $st = db()->prepare("INSERT INTO tickets (name,email,subject,body,created_at) VALUES (?,?,?,?,?)");
        $st->execute([trim($_POST['name']), trim($_POST['email']), trim($_POST['subject']), trim($_POST['body']), date('Y-m-d H:i:s')]);
        flash('Dəstək sorğunuz qeydə alındı. Tezliklə cavablandırılacaq.');
        redirect('?page=' . ($_GET['back'] ?? 'home'));
    }
    if ($action === 'add_to_cart') {
        csrf_check();
        $id = (int)$_POST['product_id'];
        if (!isset($_SESSION['cart'])) { $_SESSION['cart'] = []; }
        $_SESSION['cart'][$id] = ($_SESSION['cart'][$id] ?? 0) + 1;
        flash('Məhsul səbətə əlavə edildi.');
        redirect('?page=' . ($_GET['back'] ?? 'home'));
    }
    if ($action === 'remove_from_cart') {
        csrf_check();
        $id = (int)$_POST['product_id'];
        unset($_SESSION['cart'][$id]);
        redirect('?page=cart');
    }
    if ($action === 'checkout') {
        csrf_check();
        if (empty($_SESSION['cart'])) { redirect('?page=cart'); }
        $items = [];
        $total = 0;
        foreach ($_SESSION['cart'] as $pid => $qty) {
            $st = db()->prepare("SELECT * FROM products WHERE id=?");
            $st->execute([$pid]);
            $p = $st->fetch();
            if ($p) {
                $items[] = ['id' => $pid, 'name' => $p['name'], 'qty' => $qty, 'price' => $p['price']];
                $total += $p['price'] * $qty;
            }
        }
        $st = db()->prepare("INSERT INTO orders (customer_name,customer_email,items,total,status,created_at) VALUES (?,?,?,?,?,?)");
        $st->execute([trim($_POST['name']), trim($_POST['email']), json_encode($items), $total, 'yeni', date('Y-m-d H:i:s')]);
        unset($_SESSION['cart']);
        flash('Sifarişiniz qəbul edildi! Tezliklə sizinlə əlaqə saxlayacağıq.');
        redirect('?page=home');
    }
    if ($action === 'submit_form') {
        csrf_check();
        $fid = (int)$_GET['id'];
        $st = db()->prepare("SELECT * FROM forms WHERE id=?");
        $st->execute([$fid]);
        $form = $st->fetch();
        if ($form) {
            $data = [];
            foreach (json_decode($form['fields'] ?: '[]', true) ?: [] as $fld) {
                $name = 'f_' . $fld['name'];
                $data[$fld['name']] = $_POST[$name] ?? '';
            }
            $ins = db()->prepare("INSERT INTO form_submissions (form_id,data,created_at) VALUES (?,?,?)");
            $ins->execute([$fid, json_encode($data), date('Y-m-d H:i:s')]);
        }
        flash('Form göndərildi. Təşəkkürlər!');
        redirect('?page=' . ($_GET['back'] ?? 'home'));
    }
}

function public_cart_page() {
    $cart = $_SESSION['cart'] ?? [];
    $rows = [];
    $total = 0;
    foreach ($cart as $pid => $qty) {
        $st = db()->prepare("SELECT * FROM products WHERE id=?");
        $st->execute([$pid]);
        $p = $st->fetch();
        if ($p) {
            $p['qty'] = $qty;
            $rows[] = $p;
            $total += $p['price'] * $qty;
        }
    }
    $site_name = setting('site_name');
    $pages = db()->query("SELECT * FROM pages WHERE published=1")->fetchAll();
    $nav = '';
    foreach ($pages as $pg) { $nav .= '<a href="?page=' . e($pg['slug']) . '">' . e($pg['title']) . '</a>'; }
    echo '<!DOCTYPE html><html lang="az"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Səbət — ' . e($site_name) . '</title><style>' . site_css() . '</style></head><body>';
    echo '<header class="site"><div class="container"><a class="logo" href="?page=home">' . e($site_name) . '</a><nav class="site">' . $nav . '</nav></div></header>';
    echo '<section><div class="container"><h2>Səbətiniz</h2>';
    if (!$rows) {
        echo '<p>Səbətiniz boşdur.</p>';
    } else {
        echo '<table style="width:100%;border-collapse:collapse;margin-bottom:20px">';
        echo '<tr style="background:#f3f4f6"><th style="padding:10px;text-align:left">Məhsul</th><th>Qiymət</th><th>Say</th><th>Cəm</th><th></th></tr>';
        foreach ($rows as $r) {
            echo '<tr style="border-bottom:1px solid #e5e7eb"><td style="padding:10px">' . e($r['name']) . '</td>'
                . '<td style="text-align:center">' . number_format($r['price'], 2) . ' AZN</td>'
                . '<td style="text-align:center">' . (int)$r['qty'] . '</td>'
                . '<td style="text-align:center">' . number_format($r['price'] * $r['qty'], 2) . ' AZN</td>'
                . '<td style="text-align:center"><form method="post" action="?action=remove_from_cart"><input type="hidden" name="csrf" value="' . csrf_token() . '"><input type="hidden" name="product_id" value="' . (int)$r['id'] . '"><button class="btn" style="padding:6px 12px">Sil</button></form></td></tr>';
        }
        echo '</table>';
        echo '<p style="font-size:1.3rem;font-weight:700;margin-bottom:20px">Ümumi: ' . number_format($total, 2) . ' AZN</p>';
        echo '<h3>Sifarişi tamamla</h3>';
        echo '<form method="post" action="?action=checkout" style="max-width:420px">'
            . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
            . '<input type="text" name="name" placeholder="Adınız" required>'
            . '<input type="email" name="email" placeholder="E-poçt" required>'
            . '<button class="btn" type="submit">Sifarişi təsdiqlə</button></form>';
    }
    echo '</div></section></body></html>';
}

function public_news_page() {
    $site_name = setting('site_name', 'Mənim Saytım');
    $primary = setting('primary_color', '#2563eb');
    $custom_css = setting('custom_css');
    $id = (int)($_GET['id'] ?? 0);
    echo '<!DOCTYPE html><html lang="az"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Xəbərlər — ' . e($site_name) . '</title><style>' . site_css() . '</style>'
        . '<style>:root{--primary:' . e($primary) . '}.btn{background:var(--primary)}</style>'
        . ($custom_css ? '<style>' . $custom_css . '</style>' : '')
        . '</head><body>';
    echo site_header();
    echo '<section><div class="container">';
    if ($id) {
        $st = db()->prepare("SELECT * FROM posts WHERE id=? AND published=1");
        $st->execute([$id]);
        $post = $st->fetch();
        if ($post) {
            echo '<div class="news-single">'
                . '<h1>' . e($post['title']) . '</h1>'
                . '<span class="date">' . e(date('d.m.Y', strtotime($post['created_at']))) . '</span>'
                . ($post['image'] ? '<img src="' . e($post['image']) . '" alt="">' : '')
                . '<div class="content">' . nl2br(e($post['content'])) . '</div>'
                . '</div>';
        } else {
            echo '<p>Xəbər tapılmadı.</p>';
        }
    } else {
        $rows = db()->query("SELECT * FROM posts WHERE published=1 ORDER BY id DESC")->fetchAll();
        echo '<h1>Xəbərlər</h1><div class="news-grid">';
        foreach ($rows as $n) {
            echo '<article class="news-item"><a href="?page=news&id=' . (int)$n['id'] . '">'
                . ($n['image'] ? '<img src="' . e($n['image']) . '" alt="">' : '')
                . '<h3>' . e($n['title']) . '</h3>'
                . '<p>' . e(mb_substr(strip_tags($n['content']), 0, 120)) . '…</p>'
                . '<span class="date">' . e(date('d.m.Y', strtotime($n['created_at']))) . '</span>'
                . '</a></article>';
        }
        echo '</div>';
    }
    echo '</div></section>';
    echo site_footer();
    echo '</body></html>';
}

function public_router() {
    $action = $_GET['action'] ?? '';
    if ($action) { handle_public_action(); return; }

    $page_slug = $_GET['page'] ?? 'home';
    if ($page_slug === 'cart') { public_cart_page(); return; }
    if ($page_slug === 'news') { public_news_page(); return; }

    $st = db()->prepare("SELECT * FROM pages WHERE slug=? AND published=1");
    $st->execute([$page_slug]);
    $page = $st->fetch();
    if (!$page) {
        $st = db()->prepare("SELECT * FROM pages WHERE slug='home'");
        $st->execute();
        $page = $st->fetch();
    }
    public_site($page, get_flash());
}
/* ============================================================
 * 7. ADMIN PANELİ
 * ============================================================ */
function admin_css() {
    return <<<CSS
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Segoe UI',Arial,sans-serif;background:#f3f4f6;color:#1f2937}
a{color:#2563eb;text-decoration:none}
.admin-wrap{display:flex;min-height:100vh}
.sidebar{width:230px;background:#111827;color:#fff;padding:20px 0;flex-shrink:0}
.sidebar .brand{font-size:1.2rem;font-weight:700;padding:0 20px 20px;border-bottom:1px solid #1f2937;margin-bottom:10px}
.sidebar a{display:block;color:#d1d5db;padding:11px 20px}
.sidebar a:hover,.sidebar a.active{background:#1f2937;color:#fff}
.main{flex:1;padding:24px}
.main h1{font-size:1.6rem;margin-bottom:20px}
.card{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:20px;margin-bottom:20px}
table{width:100%;border-collapse:collapse;background:#fff}
th,td{padding:10px 12px;text-align:left;border-bottom:1px solid #e5e7eb;font-size:.95rem}
th{background:#f9fafb}
.btn{display:inline-block;background:#2563eb;color:#fff;padding:9px 18px;border-radius:6px;border:none;cursor:pointer;font-size:.95rem;text-decoration:none}
.btn:hover{background:#1d4ed8}
.btn.gray{background:#6b7280}.btn.gray:hover{background:#4b5563}
.btn.red{background:#dc2626}.btn.red:hover{background:#b91c1c}
.btn.green{background:#16a34a}.btn.green:hover{background:#15803d}
.btn.sm{padding:5px 10px;font-size:.85rem}
form input,form textarea,form select{width:100%;padding:10px;margin-bottom:12px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;font-family:inherit}
form textarea{min-height:100px}
form label{display:block;font-weight:600;margin-bottom:4px;font-size:.9rem}
.form-row{display:flex;gap:14px}
.form-row>div{flex:1}
.block{border:1px solid #e5e7eb;border-radius:8px;margin-bottom:14px;background:#fff;overflow:hidden}
.block-head{background:#f9fafb;padding:10px 16px;display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e5e7eb}
.block-head .type{font-weight:700}
.block-actions a{margin-left:8px}
.block-body{padding:16px}
.alert{padding:12px 18px;border-radius:6px;margin-bottom:16px;background:#dcfce7;color:#166534;border:1px solid #86efac}
.alert.error{background:#fee2e2;color:#991b1b;border-color:#fca5a5}
.badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.8rem;background:#e5e7eb}
.badge.green{background:#dcfce7;color:#166534}
.badge.red{background:#fee2e2;color:#991b1b}
.badge.blue{background:#dbeafe;color:#1e40af}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:24px}
.stat{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px}
.stat .num{font-size:1.8rem;font-weight:700;color:#2563eb}
.stat .lbl{color:#6b7280;font-size:.9rem}
.builder-wrap{display:flex;gap:20px;align-items:flex-start}
.builder-palette{width:220px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px;flex-shrink:0;position:sticky;top:20px}
.builder-palette h3{font-size:.95rem;margin-bottom:10px;color:#374151}
.palette-item{background:#f3f4f6;border:1px solid #e5e7eb;border-radius:6px;padding:8px 12px;margin-bottom:6px;cursor:grab;font-size:.85rem}
.palette-item:hover{background:#e5e7eb}
.palette-item.dragging{opacity:.4}
.builder-canvas{flex:1;min-height:300px;background:#fff;border:2px dashed #d1d5db;border-radius:8px;padding:16px}
.builder-canvas.dragover{border-color:#2563eb;background:#eff6ff}
.builder-canvas .empty{color:#9ca3af;text-align:center;padding:60px 0}
.block-card{border:1px solid #e5e7eb;border-radius:8px;margin-bottom:12px;background:#fff;overflow:hidden}
.block-card.dragging{opacity:.4}
.block-card.drag-over{border:2px solid #2563eb}
.block-card-head{background:#f9fafb;padding:10px 14px;display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e5e7eb;cursor:grab}
.block-card-head .type{font-weight:700;font-size:.9rem}
.block-card-head .acts a,.block-card-head .acts button{margin-left:6px}
.block-card-preview{padding:14px;font-size:.85rem;color:#6b7280;max-height:120px;overflow:hidden}
.builder-toolbar{display:flex;gap:10px;margin-bottom:16px;align-items:center}
.builder-toolbar .spacer{flex:1}
.live-topbar{position:fixed;top:0;left:0;right:0;background:#111827;color:#fff;z-index:9999;padding:10px 20px;display:flex;align-items:center;gap:12px;box-shadow:0 2px 8px rgba(0,0,0,.3)}
.live-topbar .spacer{flex:1}
.live-topbar .badge{background:#2563eb;padding:3px 10px;border-radius:20px;font-size:.8rem}
.live-frame{margin-top:56px}
.live-block{position:relative;outline:2px dashed transparent;transition:outline .15s}
.live-block:hover{outline:2px dashed #2563eb}
.live-block.active{outline:2px solid #2563eb}
.live-block-tools{position:absolute;top:-14px;right:10px;background:#2563eb;color:#fff;border-radius:6px;padding:4px 8px;display:none;gap:6px;z-index:50;font-size:.8rem;box-shadow:0 2px 6px rgba(0,0,0,.3)}
.live-block:hover .live-block-tools,.live-block.active .live-block-tools{display:flex}
.live-block-tools a,.live-block-tools button{color:#fff;background:none;border:none;cursor:pointer;font-size:.8rem;padding:2px 6px;text-decoration:none}
.live-block-tools a:hover,.live-block-tools button:hover{background:rgba(255,255,255,.2);border-radius:4px}
.live-addbar{position:fixed;bottom:20px;left:50%;transform:translateX(-50%);background:#111827;color:#fff;border-radius:30px;padding:10px 20px;z-index:9999;display:flex;gap:8px;align-items:center;box-shadow:0 4px 16px rgba(0,0,0,.4)}
.live-addbar button{background:#2563eb;color:#fff;border:none;border-radius:20px;padding:8px 16px;cursor:pointer;font-size:.9rem}
.live-addbar button:hover{background:#1d4ed8}
.live-modal{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10000;display:none;align-items:center;justify-content:center}
.live-modal.open{display:flex}
.live-modal-box{background:#fff;border-radius:10px;width:560px;max-width:95vw;max-height:90vh;overflow:auto;padding:24px}
.live-modal-box h2{margin-bottom:16px}
.live-modal-box .close{float:right;cursor:pointer;font-size:1.3rem;color:#6b7280}
.live-palette{display:grid;grid-template-columns:1fr 1fr;gap:8px;max-height:50vh;overflow:auto}
.live-palette button{background:#f3f4f6;border:1px solid #e5e7eb;border-radius:6px;padding:10px;cursor:pointer;text-align:left;font-size:.85rem}
.live-palette button:hover{background:#e5e7eb}
CSS;
}

function admin_layout($title, $content, $active = '') {
    $items = [
        'dashboard' => ['Dashboard', '?admin'],
        'pages'     => ['Səhifələr', '?admin&view=pages'],
        'messages'  => ['Mesajlar', '?admin&view=messages'],
        'products'  => ['Məhsullar', '?admin&view=products'],
        'orders'    => ['Sifarişlər', '?admin&view=orders'],
        'tickets'   => ['Dəstək', '?admin&view=tickets'],
        'news'      => ['Xəbərlər', '?admin&view=news'],
        'forms'     => ['Formlar', '?admin&view=forms'],
        'theme'     => ['Header/Footer', '?admin&view=theme'],
        'settings'  => ['Parametrlər', '?admin&view=settings'],
        'tutorial'  => ['Tutorial', '?admin&view=tutorial'],
    ];
    $nav = '';
    foreach ($items as $k => $it) {
        $cls = ($k === $active) ? 'active' : '';
        $nav .= '<a class="' . $cls . '" href="' . $it[1] . '">' . $it[0] . '</a>';
    }
    $nav .= '<a href="?page=home" target="_blank">Sayta bax ↗</a>';
    $nav .= '<a href="?admin&action=logout">Çıxış</a>';
    echo '<!DOCTYPE html><html lang="az"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . e($title) . ' — Admin</title><style>' . admin_css() . '</style></head><body>';
    echo '<div class="admin-wrap"><aside class="sidebar"><div class="brand">' . e(setting('site_name')) . '</div>' . $nav . '</aside>';
    echo '<div class="main"><h1>' . e($title) . '</h1>';
    $f = get_flash();
    if ($f) { echo '<div class="alert">' . e($f) . '</div>'; }
    echo $content;
    echo '</div></div></body></html>';
}

function admin_login() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $user = trim($_POST['username'] ?? '');
        $pass = $_POST['password'] ?? '';
        if ($user === setting('admin_user') && password_verify($pass, setting('admin_pass'))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            redirect('?admin');
        }
        $err = 'İstifadəçi adı və ya şifrə yanlışdır.';
    }
    $err = $err ?? '';
    echo '<!DOCTYPE html><html lang="az"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Admin Giriş</title><style>' . admin_css() . '</style></head><body>';
    echo '<div style="max-width:380px;margin:80px auto;background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:30px">';
    echo '<h1 style="text-align:center;margin-bottom:20px">Admin Giriş</h1>';
    if ($err) { echo '<div class="alert error">' . e($err) . '</div>'; }
    echo '<form method="post">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<label>İstifadəçi adı</label><input type="text" name="username" required>'
        . '<label>Şifrə</label><input type="password" name="password" required>'
        . '<button class="btn" style="width:100%" type="submit">Daxil ol</button></form>';
    echo '<p style="text-align:center;margin-top:16px;color:#6b7280;font-size:.85rem">Defolt: admin / admin123</p>';
    echo '</div></body></html>';
}

function admin_dashboard() {
    $pages = db()->query("SELECT COUNT(*) c FROM pages")->fetch()['c'];
    $messages = db()->query("SELECT COUNT(*) c FROM messages")->fetch()['c'];
    $unread = db()->query("SELECT COUNT(*) c FROM messages WHERE is_read=0")->fetch()['c'];
    $products = db()->query("SELECT COUNT(*) c FROM products")->fetch()['c'];
    $orders = db()->query("SELECT COUNT(*) c FROM orders")->fetch()['c'];
    $tickets = db()->query("SELECT COUNT(*) c FROM tickets")->fetch()['c'];
    $open_tickets = db()->query("SELECT COUNT(*) c FROM tickets WHERE status='açıq'")->fetch()['c'];
    $news = db()->query("SELECT COUNT(*) c FROM posts")->fetch()['c'];
    $forms = db()->query("SELECT COUNT(*) c FROM forms")->fetch()['c'];
    $content = '<div class="stats">'
        . '<div class="stat"><div class="num">' . $pages . '</div><div class="lbl">Səhifə</div></div>'
        . '<div class="stat"><div class="num">' . $news . '</div><div class="lbl">Xəbər</div></div>'
        . '<div class="stat"><div class="num">' . $forms . '</div><div class="lbl">Form</div></div>'
        . '<div class="stat"><div class="num">' . $messages . '</div><div class="lbl">Mesaj (' . $unread . ' yeni)</div></div>'
        . '<div class="stat"><div class="num">' . $products . '</div><div class="lbl">Məhsul</div></div>'
        . '<div class="stat"><div class="num">' . $orders . '</div><div class="lbl">Sifariş</div></div>'
        . '<div class="stat"><div class="num">' . $tickets . '</div><div class="lbl">Dəstək (' . $open_tickets . ' açıq)</div></div>'
        . '</div>';
    $content .= '<div class="card"><h2 style="margin-bottom:12px">Sürətli başlanğıc</h2>'
        . '<p>Sol menyudan səhifələri redaktə edə, bloklar əlavə edə, xəbər və formlar yarada, header/footer və mövzunu dəyişə bilərsiniz.</p></div>';
    admin_layout('Dashboard', $content, 'dashboard');
}
/* ============================================================
 * 8. SƏHİFƏLƏR + BLOK REDAKTORU
 * ============================================================ */
function block_form_fields($type, $s = []) {
    $f = function($name, $label, $value, $type = 'text') use ($s) {
        $v = $s[$name] ?? '';
        if ($type === 'textarea') {
            return '<label>' . $label . '</label><textarea name="' . $name . '">' . e($v) . '</textarea>';
        }
        return '<label>' . $label . '</label><input type="' . $type . '" name="' . $name . '" value="' . e($v) . '">';
    };
    $out = '';
    switch ($type) {
        case 'hero':
            $out .= $f('title', 'Başlıq', '');
            $out .= $f('subtitle', 'Alt mətn', '', 'textarea');
            $out .= $f('button_text', 'Düymə mətni', '');
            $out .= $f('button_link', 'Düymə linki', '');
            $out .= $f('bg_color', 'Fon rəngi', '', 'color');
            break;
        case 'text':
            $out .= $f('heading', 'Başlıq', '');
            $out .= $f('content', 'Məzmun', '', 'textarea');
            break;
        case 'image':
            $out .= $f('url', 'Şəkil URL', '');
            $out .= $f('caption', 'Altyazı', '');
            break;
        case 'gallery':
            $out .= '<label>Şəkillər (hər sətirdə bir URL)</label><textarea name="images">' . e($s['images'] ?? '') . '</textarea>';
            break;
        case 'features':
            $out .= $f('title', 'Bölmə başlığı', '');
            $out .= '<label>Xüsusiyyətlər (hər sətirdə: Başlıq | Mətn)</label><textarea name="items">' . e($s['items'] ?? '') . '</textarea>';
            break;
        case 'contact_form':
            $out .= $f('title', 'Başlıq', '');
            break;
        case 'product_grid':
            $out .= $f('title', 'Başlıq', '');
            $out .= $f('limit', 'Göstəriləcək məhsul sayı', '', 'number');
            break;
        case 'faq':
            $out .= $f('title', 'Başlıq', '');
            $out .= '<label>Sual-Cavab (hər sətirdə: Sual | Cavab)</label><textarea name="items">' . e($s['items'] ?? '') . '</textarea>';
            break;
        case 'support_form':
            $out .= $f('title', 'Başlıq', '');
            break;
        case 'cta':
            $out .= $f('title', 'Başlıq', '');
            $out .= $f('subtitle', 'Alt mətn', '', 'textarea');
            $out .= $f('button_text', 'Düymə mətni', '');
            $out .= $f('button_link', 'Düymə linki', '');
            break;
        case 'html':
            $out .= '<label>HTML kodu</label><textarea name="code">' . ($s['code'] ?? '') . '</textarea>';
            break;
        case 'news_list':
            $out .= $f('title', 'Başlıq', '');
            $out .= $f('limit', 'Göstəriləcək xəbər sayı', '', 'number');
            break;
        case 'custom_form':
            $out .= $f('title', 'Başlıq', '');
            $out .= $f('button_text', 'Düymə mətni', '');
            $forms = db()->query("SELECT * FROM forms ORDER BY id DESC")->fetchAll();
            $out .= '<label>Form seçin</label><select name="form_id">';
            foreach ($forms as $fm) { $out .= '<option value="' . $fm['id'] . '"' . (($s['form_id'] ?? '') == $fm['id'] ? ' selected' : '') . '>' . e($fm['name']) . '</option>'; }
            $out .= '</select>';
            break;
        case 'video':
            $out .= $f('title', 'Başlıq', '');
            $out .= $f('url', 'Video URL (YouTube/Vimeo)', '');
            break;
        case 'columns':
            $out .= $f('cols', 'Sütun sayı (2-4)', '', 'number');
            $out .= $f('col1', 'Sütun 1', '', 'textarea');
            $out .= $f('col2', 'Sütun 2', '', 'textarea');
            $out .= $f('col3', 'Sütun 3', '', 'textarea');
            $out .= $f('col4', 'Sütun 4', '', 'textarea');
            break;
        case 'button':
            $out .= $f('text', 'Düymə mətni', '');
            $out .= $f('link', 'Link', '');
            $out .= $f('color', 'Rəng', '', 'color');
            $out .= $f('align', 'Düzülüş (left/center/right)', '');
            break;
        case 'testimonial':
            $out .= $f('title', 'Başlıq', '');
            $out .= '<label>Rəylər (hər sətirdə: Rəy | Ad)</label><textarea name="items">' . e($s['items'] ?? '') . '</textarea>';
            break;
        case 'pricing':
            $out .= $f('title', 'Başlıq', '');
            $out .= '<label>Qiymətlər (hər sətirdə: Plan | Qiymət | Təsvir)</label><textarea name="items">' . e($s['items'] ?? '') . '</textarea>';
            break;
        case 'team':
            $out .= $f('title', 'Başlıq', '');
            $out .= '<label>Üzvlər (hər sətirdə: Ad | Vəzifə | Təsvir)</label><textarea name="items">' . e($s['items'] ?? '') . '</textarea>';
            break;
        case 'stats':
            $out .= '<label>Statistikalar (hər sətirdə: Rəqəm | Etiket)</label><textarea name="items">' . e($s['items'] ?? '') . '</textarea>';
            break;
        case 'map':
            $out .= $f('url', 'Google Maps embed URL', '');
            break;
        case 'spacer':
            $out .= $f('height', 'Hündürlük (px)', '', 'number');
            break;
        case 'divider':
            $out .= $f('margin', 'Kenar boşluğu (px)', '', 'number');
            break;
    }
    return $out;
}

function admin_pages() {
    $rows = db()->query("SELECT * FROM pages ORDER BY id ASC")->fetchAll();
    $content = '<a class="btn green" href="?admin&view=pages&action=new_page">+ Yeni səhifə</a><br><br>';
    $content .= '<table><tr><th>ID</th><th>Başlıq</th><th>Slug</th><th>Status</th><th>Blok</th><th>Əməliyyat</th></tr>';
    foreach ($rows as $p) {
        $status = $p['published'] ? '<span class="badge green">Yayında</span>' : '<span class="badge red">Qaralama</span>';
        $content .= '<tr><td>' . $p['id'] . '</td><td>' . e($p['title']) . '</td><td>' . e($p['slug']) . '</td>'
            . '<td>' . $status . '</td><td>' . count(json_decode($p['blocks'] ?: '[]', true)) . '</td>'
            . '<td><a class="btn sm green" href="?admin&view=pages&action=live&id=' . $p['id'] . '">Canlı</a> '
            . '<a class="btn sm" href="?admin&view=pages&action=builder&id=' . $p['id'] . '">Builder</a> '
            . '<a class="btn sm" href="?admin&view=pages&action=edit&id=' . $p['id'] . '">Redaktə</a> '
            . '<a class="btn sm gray" href="?page=' . e($p['slug']) . '" target="_blank">Bax</a> '
            . '<a class="btn sm red" href="?admin&view=pages&action=delete&id=' . $p['id'] . '" onclick="return confirm(\'Silmək istəyirsiniz?\')">Sil</a></td></tr>';
    }
    $content .= '</table>';
    admin_layout('Səhifələr', $content, 'pages');
}

function admin_page_edit($id) {
    $st = db()->prepare("SELECT * FROM pages WHERE id=?");
    $st->execute([$id]);
    $page = $st->fetch();
    if (!$page) { redirect('?admin&view=pages'); }
    $blocks = json_decode($page['blocks'] ?: '[]', true) ?: [];

    $content = '<a class="btn gray" href="?admin&view=pages">← Səhifələr</a><br><br>';
    $content .= '<div class="card"><h2 style="margin-bottom:14px">Səhifə məlumatları</h2>';
    $content .= '<form method="post" action="?admin&view=pages&action=save_page&id=' . $id . '">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<div class="form-row"><div><label>Başlıq</label><input type="text" name="title" value="' . e($page['title']) . '" required></div>'
        . '<div><label>Slug (URL)</label><input type="text" name="slug" value="' . e($page['slug']) . '" required></div></div>'
        . '<label><input type="checkbox" name="published" value="1" ' . ($page['published'] ? 'checked' : '') . ' style="width:auto"> Yayında</label><br><br>'
        . '<button class="btn" type="submit">Yadda saxla</button></form></div>';

    $content .= '<h2 style="margin:24px 0 14px">Bloklar</h2>';
    foreach ($blocks as $i => $b) {
        $type = $b['type'];
        $type_name = block_types()[$type] ?? $type;
        $content .= '<div class="block"><div class="block-head"><span class="type">' . e($type_name) . '</span>'
            . '<span class="block-actions">'
            . '<a class="btn sm gray" href="?admin&view=pages&action=move&id=' . $id . '&dir=up&idx=' . $i . '">↑</a> '
            . '<a class="btn sm gray" href="?admin&view=pages&action=move&id=' . $id . '&dir=down&idx=' . $i . '">↓</a> '
            . '<a class="btn sm" href="?admin&view=pages&action=edit_block&id=' . $id . '&idx=' . $i . '">Redaktə</a> '
            . '<a class="btn sm red" href="?admin&view=pages&action=delete_block&id=' . $id . '&idx=' . $i . '" onclick="return confirm(\'Bloku silmək?\')">Sil</a>'
            . '</span></div></div>';
    }

    $content .= '<div class="card"><h2 style="margin-bottom:14px">Blok əlavə et</h2>';
    $content .= '<form method="post" action="?admin&view=pages&action=add_block&id=' . $id . '">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<label>Blok növü</label><select name="type">';
    foreach (block_types() as $k => $v) { $content .= '<option value="' . $k . '">' . e($v) . '</option>'; }
    $content .= '</select><button class="btn green" type="submit">+ Əlavə et</button></form></div>';

    admin_layout('Səhifə: ' . $page['title'], $content, 'pages');
}

function block_preview($b) {
    $s = $b['settings'] ?? [];
    $t = $b['type'] ?? '';
    $map = [
        'hero' => $s['title'] ?? '', 'text' => $s['heading'] ?? '', 'image' => $s['url'] ?? '',
        'gallery' => 'Şəkillər', 'features' => $s['title'] ?? '', 'contact_form' => $s['title'] ?? '',
        'product_grid' => $s['title'] ?? '', 'faq' => $s['title'] ?? '', 'support_form' => $s['title'] ?? '',
        'cta' => $s['title'] ?? '', 'html' => 'HTML kodu', 'news_list' => $s['title'] ?? '',
        'custom_form' => $s['title'] ?? '', 'video' => $s['title'] ?? '', 'columns' => 'Sütunlar',
        'button' => $s['text'] ?? '', 'testimonial' => $s['title'] ?? '', 'pricing' => $s['title'] ?? '',
        'team' => $s['title'] ?? '', 'stats' => 'Statistikalar', 'map' => 'Xəritə',
        'spacer' => 'Boşluq', 'divider' => 'Ayırıcı',
    ];
    return $map[$t] ?? '';
}

function admin_page_builder($id) {
    $st = db()->prepare("SELECT * FROM pages WHERE id=?");
    $st->execute([$id]);
    $page = $st->fetch();
    if (!$page) { redirect('?admin&view=pages'); }
    $blocks = json_decode($page['blocks'] ?: '[]', true) ?: [];
    $csrf = csrf_token();

    $content = '<div class="builder-toolbar">'
        . '<a class="btn gray" href="?admin&view=pages">← Səhifələr</a>'
        . '<a class="btn gray" href="?admin&view=pages&action=edit&id=' . $id . '">Blok rejiminə keç</a>'
        . '<span class="spacer"></span>'
        . '<a class="btn" href="?page=' . e($page['slug']) . '" target="_blank">Sayta bax ↗</a>'
        . '</div>';

    $content .= '<div class="card"><form method="post" action="?admin&view=pages&action=save_page&id=' . $id . '" style="display:flex;gap:14px;align-items:flex-end;flex-wrap:wrap">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '">'
        . '<div style="flex:2;min-width:200px"><label>Başlıq</label><input type="text" name="title" value="' . e($page['title']) . '" required></div>'
        . '<div style="flex:1;min-width:140px"><label>Slug (URL)</label><input type="text" name="slug" value="' . e($page['slug']) . '" required></div>'
        . '<div style="display:flex;align-items:center;gap:8px;padding-bottom:10px"><label style="margin:0"><input type="checkbox" name="published" value="1" style="width:auto" ' . ($page['published'] ? 'checked' : '') . '> Yayında</label></div>'
        . '<button class="btn" type="submit">Yadda saxla</button></form></div>';

    $content .= '<div class="builder-wrap">';
    // Palitra
    $content .= '<div class="builder-palette"><h3>Bloklar (sürüklə)</h3>';
    foreach (block_types() as $k => $v) {
        $content .= '<div class="palette-item" draggable="true" data-type="' . $k . '">' . e($v) . '</div>';
    }
    $content .= '</div>';
    // Canvas
    $content .= '<div class="builder-canvas" id="builderCanvas" data-page="' . $id . '" data-csrf="' . $csrf . '">';
    if (!$blocks) {
        $content .= '<div class="empty">Soldan blokları buraya sürükləyin</div>';
    }
    foreach ($blocks as $i => $b) {
        $type = $b['type'];
        $type_name = block_types()[$type] ?? $type;
        $preview = block_preview($b);
        $content .= '<div class="block-card" draggable="true" data-idx="' . $i . '">'
            . '<div class="block-card-head"><span class="type">' . e($type_name) . '</span>'
            . '<span class="acts">'
            . '<a class="btn sm" href="?admin&view=pages&action=edit_block&id=' . $id . '&idx=' . $i . '">Redaktə</a> '
            . '<button class="btn sm red del-block" data-idx="' . $i . '">Sil</button>'
            . '</span></div>'
            . ($preview !== '' ? '<div class="block-card-preview">' . e($preview) . '</div>' : '')
            . '</div>';
    }
    $content .= '</div></div>';

    $content .= '<script>
(function(){
var canvas=document.getElementById("builderCanvas");
var page=canvas.getAttribute("data-page");
var csrf=canvas.getAttribute("data-csrf");
function reload(){ location.reload(); }
function post(url, cb){
  fetch(url,{method:"POST",headers:{"X-CSRF":csrf}}).then(function(r){return r.json();}).then(cb).catch(function(){reload();});
}
// Palitra -> canvas
document.querySelectorAll(".palette-item").forEach(function(el){
  el.addEventListener("dragstart",function(e){ e.dataTransfer.setData("text/plain","add:"+el.getAttribute("data-type")); el.classList.add("dragging"); });
  el.addEventListener("dragend",function(){ el.classList.remove("dragging"); });
});
// Canvas drop
canvas.addEventListener("dragover",function(e){ e.preventDefault(); canvas.classList.add("dragover"); });
canvas.addEventListener("dragleave",function(){ canvas.classList.remove("dragover"); });
canvas.addEventListener("drop",function(e){
  e.preventDefault(); canvas.classList.remove("dragover");
  var d=e.dataTransfer.getData("text/plain");
  if(d.indexOf("add:")===0){
    var type=d.slice(4);
    post("?admin&view=pages&action=add_block&id="+page+"&type="+type+"&ajax=1",reload);
  } else if(d.indexOf("reorder:")===0){
    var from=parseInt(d.slice(8),10);
    var cards=Array.prototype.slice.call(canvas.querySelectorAll(".block-card"));
    var to=cards.indexOf(e.target.closest(".block-card"));
    if(to<0) return;
    var order=[];
    cards.forEach(function(c,i){ if(i!==from) order.push(parseInt(c.getAttribute("data-idx"),10)); });
    order.splice(to,0,parseInt(cards[from].getAttribute("data-idx"),10));
    post("?admin&view=pages&action=reorder_blocks&id="+page+"&order="+order.join(",")+"&ajax=1",reload);
  }
});
// Bloklari surukle -> reorder
canvas.querySelectorAll(".block-card").forEach(function(card){
  card.addEventListener("dragstart",function(e){ e.dataTransfer.setData("text/plain","reorder:"+card.getAttribute("data-idx")); card.classList.add("dragging"); });
  card.addEventListener("dragend",function(){ card.classList.remove("dragging"); });
  card.addEventListener("dragover",function(e){ e.preventDefault(); card.classList.add("drag-over"); });
  card.addEventListener("dragleave",function(){ card.classList.remove("drag-over"); });
  card.addEventListener("drop",function(e){ e.preventDefault(); card.classList.remove("drag-over"); });
});
// Sil
canvas.querySelectorAll(".del-block").forEach(function(btn){
  btn.addEventListener("click",function(){
    if(!confirm("Bloku silmək?")) return;
    post("?admin&view=pages&action=delete_block&id="+page+"&idx="+btn.getAttribute("data-idx")+"&ajax=1",reload);
  });
});
})();
</script>';

    admin_layout('Builder: ' . $page['title'], $content, 'pages');
}

function live_block_html($idx, $b) {
    $type = $b['type'];
    $type_name = block_types()[$type] ?? $type;
    return '<div class="live-block" data-idx="' . (int)$idx . '" data-type="' . e($type) . '">'
        . '<div class="live-block-tools">'
        . '<a href="#" class="lb-edit" data-idx="' . (int)$idx . '">✎ Redaktə</a>'
        . '<a href="#" class="lb-del" data-idx="' . (int)$idx . '">🗑 Sil</a>'
        . '</div>'
        . render_block($b)
        . '</div>';
}

function admin_live_editor($id) {
    $st = db()->prepare("SELECT * FROM pages WHERE id=?");
    $st->execute([$id]);
    $page = $st->fetch();
    if (!$page) { redirect('?admin&view=pages'); }
    $blocks = json_decode($page['blocks'] ?: '[]', true) ?: [];
    $csrf = csrf_token();
    $site_name = setting('site_name', 'Mənim Saytım');
    $primary = setting('primary_color', '#2563eb');
    $custom_css = setting('custom_css');

    // Blokları live-block ilə sar
    $body = '';
    foreach ($blocks as $i => $b) {
        $body .= live_block_html($i, $b);
    }

    // Blok redaktə modalı (dinamik — form AJAX ilə gətirilir)
    $modals = '<div class="live-modal" id="modal-edit"><div class="live-modal-box">'
        . '<span class="close" data-close="edit">×</span>'
        . '<div id="modal-edit-form"></div>'
        . '</div></div>';

    echo '<!DOCTYPE html><html lang="az"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Canlı redaktə — ' . e($page['title']) . '</title>'
        . '<style>' . site_css() . '</style>'
        . '<style>:root{--primary:' . e($primary) . '}.btn{background:var(--primary)}.btn:hover{filter:brightness(.9)}</style>'
        . ($custom_css ? '<style>' . $custom_css . '</style>' : '')
        . '<style>' . admin_css() . '</style>'
        . '</head><body>';

    echo '<div class="live-topbar">'
        . '<strong>Canlı redaktə:</strong> ' . e($page['title'])
        . '<span class="badge">' . count($blocks) . ' blok</span>'
        . '<span class="spacer"></span>'
        . '<a class="btn sm gray" href="?admin&view=pages&action=builder&id=' . $id . '">Builder</a> '
        . '<a class="btn sm gray" href="?admin&view=pages">← Səhifələr</a> '
        . '<a class="btn sm" href="?page=' . e($page['slug']) . '" target="_blank">Sayta bax ↗</a>'
        . '</div>';

    echo '<div class="live-frame">';
    echo site_header();
    echo '<div id="liveBody">' . $body . '</div>';
    echo site_footer();
    echo '</div>';

    echo '<div class="live-addbar">'
        . '<span>Blok əlavə et:</span>'
        . '<button id="lbAdd">+ Blok</button>'
        . '</div>';

    // Əlavə et palitrası modalı
    echo '<div class="live-modal" id="modal-add"><div class="live-modal-box">'
        . '<span class="close" data-close="add">×</span>'
        . '<h2>Blok əlavə et</h2>'
        . '<div class="live-palette">';
    foreach (block_types() as $k => $v) {
        echo '<button class="lb-addtype" data-type="' . $k . '">' . e($v) . '</button>';
    }
    echo '</div></div></div>';

    echo $modals;

    echo '<script>
(function(){
var page=' . $id . ';
var csrf=' . json_encode($csrf) . ';
var body=document.getElementById("liveBody");
var badge=document.querySelector(".live-topbar .badge");
var editModal=document.getElementById("modal-edit");
var editFormBox=document.getElementById("modal-edit-form");
function openModal(m){ if(m) m.classList.add("open"); }
function closeModal(m){ if(m) m.classList.remove("open"); }
function updateBadge(){ var n=body.querySelectorAll(".live-block").length; if(badge) badge.textContent=n+" blok"; }
function post(url, cb){
  fetch(url,{method:"POST",headers:{"X-CSRF":csrf}}).then(function(r){return r.json();}).then(cb).catch(function(){alert("Xəta baş verdi.");});
}
function postForm(form, cb){
  fetch(form.action,{method:"POST",body:new FormData(form)}).then(function(r){return r.json();}).then(cb).catch(function(){alert("Xəta baş verdi.");});
}
function bindForm(form){
  form.addEventListener("submit",function(e){
    e.preventDefault();
    var idx=form.getAttribute("data-idx");
    postForm(form,function(res){
      if(res.ok){
        var b=body.querySelector(".live-block[data-idx=\""+idx+"\"]");
        if(b && res.html){ b.outerHTML=res.html; bindBlock(b); }
        closeModal(editModal);
      }
    });
  });
}
function bindBlock(block){
  block.querySelectorAll(".lb-edit").forEach(function(el){
    el.addEventListener("click",function(e){
      e.preventDefault();
      var idx=el.getAttribute("data-idx");
      editFormBox.innerHTML="<p style=\"color:#6b7280\">Yüklənir…</p>";
      openModal(editModal);
      post("?admin&view=pages&action=block_form&id="+page+"&idx="+idx+"&ajax=1",function(res){
        if(res.ok){ editFormBox.innerHTML=res.html; bindForm(editFormBox.querySelector(".lb-form")); }
        else { editFormBox.innerHTML="<p>Form yüklənə bilmədi.</p>"; }
      });
    });
  });
  block.querySelectorAll(".lb-del").forEach(function(el){
    el.addEventListener("click",function(e){
      e.preventDefault();
      if(!confirm("Bloku silmək?")) return;
      var idx=el.getAttribute("data-idx");
      post("?admin&view=pages&action=delete_block&id="+page+"&idx="+idx+"&ajax=1",function(){
        var b=body.querySelector(".live-block[data-idx=\""+idx+"\"]");
        if(b) b.remove();
        updateBadge();
      });
    });
  });
}
document.querySelectorAll(".close").forEach(function(el){
  el.addEventListener("click",function(e){ e.preventDefault(); closeModal(document.getElementById("modal-"+el.getAttribute("data-close"))); });
});
document.querySelectorAll(".live-block").forEach(bindBlock);
document.getElementById("lbAdd").addEventListener("click",function(){ openModal(document.getElementById("modal-add")); });
document.querySelectorAll(".lb-addtype").forEach(function(el){
  el.addEventListener("click",function(){
    var type=el.getAttribute("data-type");
    post("?admin&view=pages&action=add_block&id="+page+"&type="+type+"&ajax=1",function(res){
      if(res.ok && res.html){
        body.insertAdjacentHTML("beforeend",res.html);
        var b=body.lastElementChild;
        bindBlock(b);
        updateBadge();
        closeModal(document.getElementById("modal-add"));
      }
    });
  });
});
})();
</script>';
    echo '</body></html>';
}

function admin_block_add($id) {
    csrf_check();
    $type = $_GET['type'] ?? ($_POST['type'] ?? 'text');
    if (!isset(block_types()[$type])) { $type = 'text'; }
    $st = db()->prepare("SELECT * FROM pages WHERE id=?");
    $st->execute([$id]);
    $page = $st->fetch();
    $blocks = json_decode($page['blocks'] ?: '[]', true) ?: [];
    $blocks[] = ['type' => $type, 'settings' => []];
    $st = db()->prepare("UPDATE pages SET blocks=? WHERE id=?");
    $st->execute([json_encode($blocks), $id]);
    $idx = count($blocks) - 1;
    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'idx' => $idx, 'html' => live_block_html($idx, $blocks[$idx])]);
        exit;
    }
    redirect('?admin&view=pages&action=edit_block&id=' . $id . '&idx=' . $idx);
}

function admin_block_reorder($id) {
    csrf_check();
    $order = array_filter(array_map('intval', explode(',', $_GET['order'] ?? '')));
    $st = db()->prepare("SELECT * FROM pages WHERE id=?");
    $st->execute([$id]);
    $page = $st->fetch();
    $blocks = json_decode($page['blocks'] ?: '[]', true) ?: [];
    $new = [];
    foreach ($order as $i) {
        if (isset($blocks[$i])) { $new[] = $blocks[$i]; }
    }
    foreach ($blocks as $i => $b) {
        if (!in_array($i, $order)) { $new[] = $b; }
    }
    $st = db()->prepare("UPDATE pages SET blocks=? WHERE id=?");
    $st->execute([json_encode($new), $id]);
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit;
}

function admin_block_form_ajax($id, $idx) {
    csrf_check();
    $st = db()->prepare("SELECT * FROM pages WHERE id=?");
    $st->execute([$id]);
    $page = $st->fetch();
    $blocks = json_decode($page['blocks'] ?: '[]', true) ?: [];
    if (!isset($blocks[$idx])) { header('Content-Type: application/json'); echo json_encode(['ok' => false]); exit; }
    $b = $blocks[$idx];
    $type = $b['type'];
    $type_name = block_types()[$type] ?? $type;
    $html = '<h2>' . e($type_name) . '</h2>'
        . '<form class="lb-form" data-idx="' . (int)$idx . '" method="post" action="?admin&view=pages&action=save_block&id=' . $id . '&idx=' . $idx . '&ajax=1">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . block_form_fields($type, $b['settings'])
        . '<button class="btn" type="submit">Yadda saxla</button></form>';
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'html' => $html]);
    exit;
}

function admin_block_edit($id, $idx) {
    $st = db()->prepare("SELECT * FROM pages WHERE id=?");
    $st->execute([$id]);
    $page = $st->fetch();
    $blocks = json_decode($page['blocks'] ?: '[]', true) ?: [];
    if (!isset($blocks[$idx])) { redirect('?admin&view=pages&action=edit&id=' . $id); }
    $b = $blocks[$idx];
    $type = $b['type'];
    $type_name = block_types()[$type] ?? $type;

    $content = '<a class="btn gray" href="?admin&view=pages&action=edit&id=' . $id . '">← Səhifəyə qayıt</a><br><br>';
    $content .= '<div class="card"><h2 style="margin-bottom:14px">Blok: ' . e($type_name) . '</h2>';
    $content .= '<form method="post" action="?admin&view=pages&action=save_block&id=' . $id . '&idx=' . $idx . '">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . block_form_fields($type, $b['settings'])
        . '<button class="btn" type="submit">Yadda saxla</button></form></div>';
    admin_layout('Blok redaktə', $content, 'pages');
}

function admin_block_save($id, $idx) {
    csrf_check();
    $st = db()->prepare("SELECT * FROM pages WHERE id=?");
    $st->execute([$id]);
    $page = $st->fetch();
    $blocks = json_decode($page['blocks'] ?: '[]', true) ?: [];
    if (!isset($blocks[$idx])) { redirect('?admin&view=pages&action=edit&id=' . $id); }
    $type = $blocks[$idx]['type'];
    $settings = [];
    foreach ($_POST as $k => $v) {
        if ($k === 'csrf') { continue; }
        $settings[$k] = $v;
    }
    $blocks[$idx] = ['type' => $type, 'settings' => $settings];
    $st = db()->prepare("UPDATE pages SET blocks=? WHERE id=?");
    $st->execute([json_encode($blocks), $id]);
    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'html' => live_block_html($idx, $blocks[$idx])]);
        exit;
    }
    flash('Blok yadda saxlanıldı.');
    if (isset($_GET['live'])) { redirect('?admin&view=pages&action=live&id=' . $id); }
    redirect('?admin&view=pages&action=edit&id=' . $id);
}

function admin_block_delete($id, $idx) {
    $st = db()->prepare("SELECT * FROM pages WHERE id=?");
    $st->execute([$id]);
    $page = $st->fetch();
    $blocks = json_decode($page['blocks'] ?: '[]', true) ?: [];
    unset($blocks[$idx]);
    $blocks = array_values($blocks);
    $st = db()->prepare("UPDATE pages SET blocks=? WHERE id=?");
    $st->execute([json_encode($blocks), $id]);
    if (isset($_GET['ajax'])) { header('Content-Type: application/json'); echo json_encode(['ok' => true]); exit; }
    redirect('?admin&view=pages&action=edit&id=' . $id);
}

function admin_block_move($id, $dir, $idx) {
    $st = db()->prepare("SELECT * FROM pages WHERE id=?");
    $st->execute([$id]);
    $page = $st->fetch();
    $blocks = json_decode($page['blocks'] ?: '[]', true) ?: [];
    $swap = ($dir === 'up') ? $idx - 1 : $idx + 1;
    if (isset($blocks[$idx]) && isset($blocks[$swap])) {
        $tmp = $blocks[$idx];
        $blocks[$idx] = $blocks[$swap];
        $blocks[$swap] = $tmp;
        $st = db()->prepare("UPDATE pages SET blocks=? WHERE id=?");
        $st->execute([json_encode($blocks), $id]);
    }
    redirect('?admin&view=pages&action=edit&id=' . $id);
}

function admin_page_save($id) {
    csrf_check();
    $title = trim($_POST['title']);
    $slug = slugify($_POST['slug']);
    $published = isset($_POST['published']) ? 1 : 0;
    $st = db()->prepare("UPDATE pages SET title=?, slug=?, published=? WHERE id=?");
    $st->execute([$title, $slug, $published, $id]);
    flash('Səhifə yadda saxlanıldı.');
    redirect('?admin&view=pages&action=edit&id=' . $id);
}

function admin_page_new() {
    $st = db()->prepare("INSERT INTO pages (title,slug,blocks,published,created_at) VALUES (?,?,?,1,?)");
    $st->execute(['Yeni Səhifə', 'yeni-sehife-' . time(), '[]', date('Y-m-d H:i:s')]);
    $id = db()->lastInsertId();
    redirect('?admin&view=pages&action=edit&id=' . $id);
}

function admin_page_delete($id) {
    $st = db()->prepare("DELETE FROM pages WHERE id=?");
    $st->execute([$id]);
    flash('Səhifə silindi.');
    redirect('?admin&view=pages');
}
/* ============================================================
 * 9. MESAJLAR
 * ============================================================ */
function admin_messages() {
    $rows = db()->query("SELECT * FROM messages ORDER BY id DESC")->fetchAll();
    $content = '<table><tr><th>ID</th><th>Ad</th><th>E-poçt</th><th>Mövzu</th><th>Mesaj</th><th>Tarix</th><th>Status</th></tr>';
    foreach ($rows as $m) {
        $status = $m['is_read'] ? '<span class="badge">Oxunub</span>' : '<span class="badge blue">Yeni</span>';
        $content .= '<tr><td>' . $m['id'] . '</td><td>' . e($m['name']) . '</td><td>' . e($m['email']) . '</td>'
            . '<td>' . e($m['subject']) . '</td><td>' . e(mb_substr($m['body'], 0, 60)) . '</td>'
            . '<td>' . e($m['created_at']) . '</td><td>' . $status . '</td></tr>';
    }
    $content .= '</table>';
    admin_layout('Mesajlar', $content, 'messages');
}

/* ============================================================
 * 10. MƏHSULLAR (E-TİCARƏT)
 * ============================================================ */
function admin_products() {
    $rows = db()->query("SELECT * FROM products ORDER BY id DESC")->fetchAll();
    $content = '<a class="btn green" href="?admin&view=products&action=new_product">+ Yeni məhsul</a><br><br>';
    $content .= '<table><tr><th>ID</th><th>Şəkil</th><th>Ad</th><th>Qiymət</th><th>Stok</th><th>Əməliyyat</th></tr>';
    foreach ($rows as $p) {
        $img = $p['image'] ? '<img src="' . e($p['image']) . '" style="width:50px;height:50px;object-fit:cover;border-radius:4px">' : '—';
        $content .= '<tr><td>' . $p['id'] . '</td><td>' . $img . '</td><td>' . e($p['name']) . '</td>'
            . '<td>' . number_format($p['price'], 2) . ' AZN</td><td>' . (int)$p['stock'] . '</td>'
            . '<td><a class="btn sm" href="?admin&view=products&action=edit_product&id=' . $p['id'] . '">Redaktə</a> '
            . '<a class="btn sm red" href="?admin&view=products&action=delete_product&id=' . $p['id'] . '" onclick="return confirm(\'Silmək?\')">Sil</a></td></tr>';
    }
    $content .= '</table>';
    admin_layout('Məhsullar', $content, 'products');
}

function admin_product_form($p = null) {
    $p = $p ?: ['id' => 0, 'name' => '', 'price' => '', 'description' => '', 'image' => '', 'stock' => 0];
    $action = $p['id'] ? 'save_product&id=' . $p['id'] : 'save_product';
    $content = '<a class="btn gray" href="?admin&view=products">← Məhsullar</a><br><br>';
    $content .= '<div class="card"><form method="post" action="?admin&view=products&action=' . $action . '">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<label>Məhsul adı</label><input type="text" name="name" value="' . e($p['name']) . '" required>'
        . '<div class="form-row"><div><label>Qiymət (AZN)</label><input type="number" step="0.01" name="price" value="' . e($p['price']) . '" required></div>'
        . '<div><label>Stok</label><input type="number" name="stock" value="' . (int)$p['stock'] . '"></div></div>'
        . '<label>Şəkil URL</label><input type="text" name="image" value="' . e($p['image']) . '">'
        . '<label>Təsvir</label><textarea name="description">' . e($p['description']) . '</textarea>'
        . '<button class="btn" type="submit">Yadda saxla</button></form></div>';
    admin_layout($p['id'] ? 'Məhsul redaktə' : 'Yeni məhsul', $content, 'products');
}

function admin_product_save($id = null) {
    csrf_check();
    if ($id) {
        $st = db()->prepare("UPDATE products SET name=?, price=?, description=?, image=?, stock=? WHERE id=?");
        $st->execute([trim($_POST['name']), (float)$_POST['price'], trim($_POST['description']), trim($_POST['image']), (int)$_POST['stock'], $id]);
    } else {
        $st = db()->prepare("INSERT INTO products (name,price,description,image,stock,created_at) VALUES (?,?,?,?,?,?)");
        $st->execute([trim($_POST['name']), (float)$_POST['price'], trim($_POST['description']), trim($_POST['image']), (int)$_POST['stock'], date('Y-m-d H:i:s')]);
    }
    flash('Məhsul yadda saxlanıldı.');
    redirect('?admin&view=products');
}

function admin_product_delete($id) {
    $st = db()->prepare("DELETE FROM products WHERE id=?");
    $st->execute([$id]);
    flash('Məhsul silindi.');
    redirect('?admin&view=products');
}

/* ============================================================
 * 11. SİFARİŞLƏR
 * ============================================================ */
function admin_orders() {
    $rows = db()->query("SELECT * FROM orders ORDER BY id DESC")->fetchAll();
    $content = '<table><tr><th>ID</th><th>Müştəri</th><th>E-poçt</th><th>Məhsullar</th><th>Cəm</th><th>Status</th><th>Tarix</th></tr>';
    foreach ($rows as $o) {
        $items = json_decode($o['items'] ?: '[]', true);
        $items_html = '';
        foreach ($items as $it) {
            $items_html .= e($it['name']) . ' × ' . (int)$it['qty'] . '<br>';
        }
        $status = $o['status'] === 'yeni' ? '<span class="badge blue">Yeni</span>' : '<span class="badge green">' . e($o['status']) . '</span>';
        $content .= '<tr><td>' . $o['id'] . '</td><td>' . e($o['customer_name']) . '</td><td>' . e($o['customer_email']) . '</td>'
            . '<td>' . $items_html . '</td><td>' . number_format($o['total'], 2) . ' AZN</td>'
            . '<td>' . $status . '</td><td>' . e($o['created_at']) . '</td></tr>';
    }
    $content .= '</table>';
    admin_layout('Sifarişlər', $content, 'orders');
}

/* ============================================================
 * 12. TEXNİKİ DƏSTƏK (TİCKETLƏR)
 * ============================================================ */
function admin_tickets() {
    $rows = db()->query("SELECT * FROM tickets ORDER BY id DESC")->fetchAll();
    $content = '<table><tr><th>ID</th><th>Ad</th><th>E-poçt</th><th>Mövzu</th><th>Status</th><th>Tarix</th><th>Əməliyyat</th></tr>';
    foreach ($rows as $t) {
        $status = $t['status'] === 'açıq' ? '<span class="badge red">Açıq</span>' : '<span class="badge green">Bağlı</span>';
        $content .= '<tr><td>' . $t['id'] . '</td><td>' . e($t['name']) . '</td><td>' . e($t['email']) . '</td>'
            . '<td>' . e($t['subject']) . '</td><td>' . $status . '</td><td>' . e($t['created_at']) . '</td>'
            . '<td><a class="btn sm" href="?admin&view=tickets&action=reply_ticket&id=' . $t['id'] . '">Cavabla</a></td></tr>';
    }
    $content .= '</table>';
    admin_layout('Texniki dəstək', $content, 'tickets');
}

function admin_ticket_reply($id) {
    $st = db()->prepare("SELECT * FROM tickets WHERE id=?");
    $st->execute([$id]);
    $t = $st->fetch();
    if (!$t) { redirect('?admin&view=tickets'); }
    $content = '<a class="btn gray" href="?admin&view=tickets">← Dəstək</a><br><br>';
    $content .= '<div class="card"><h2 style="margin-bottom:10px">' . e($t['subject']) . '</h2>'
        . '<p><strong>' . e($t['name']) . '</strong> (' . e($t['email']) . ') — ' . e($t['created_at']) . '</p>'
        . '<p style="margin:14px 0;background:#f9fafb;padding:14px;border-radius:6px">' . nl2br(e($t['body'])) . '</p>';
    if ($t['reply']) {
        $content .= '<div style="background:#dbeafe;padding:14px;border-radius:6px;margin-bottom:14px"><strong>Cavab:</strong><br>' . nl2br(e($t['reply'])) . '</div>';
    }
    $content .= '<form method="post" action="?admin&view=tickets&action=save_reply&id=' . $id . '">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<label>Cavab</label><textarea name="reply">' . e($t['reply']) . '</textarea>'
        . '<label><input type="checkbox" name="close" value="1" style="width:auto"> Ticketi bağla</label><br><br>'
        . '<button class="btn" type="submit">Cavabı yadda saxla</button></form></div>';
    admin_layout('Dəstək cavabı', $content, 'tickets');
}

function admin_ticket_save_reply($id) {
    csrf_check();
    $reply = trim($_POST['reply']);
    $status = isset($_POST['close']) ? 'bağlı' : 'açıq';
    $st = db()->prepare("UPDATE tickets SET reply=?, status=? WHERE id=?");
    $st->execute([$reply, $status, $id]);
    flash('Cavab yadda saxlanıldı.');
    redirect('?admin&view=tickets');
}

/* ============================================================
 * 13. TUTORIAL (İki dilli — AZ / EN)
 * ============================================================ */
function admin_tutorial() {
    $content = '<div class="card"><h2 style="margin-bottom:6px">📘 Tutorial / İstifadəçi Bələdçisi</h2>'
        . '<p style="color:#6b7280;margin-bottom:16px">Bu bələdçi CMS-in bütün funksiyalarını izah edir — həm Azərbaycan, həm İngilis dilində. / This guide explains every feature of the CMS in both Azerbaijani and English.</p>'
        . '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px">'
        . '<a class="btn sm gray" href="#az">Azərbaycan</a> '
        . '<a class="btn sm gray" href="#en">English</a>'
        . '</div>';

    // ===== AZƏRBAYCAN =====
    $content .= '<h2 id="az" style="margin:24px 0 12px;border-bottom:2px solid #2563eb;padding-bottom:6px">🇦🇿 Azərbaycan dili</h2>';

    $content .= '<h3 style="margin:18px 0 8px">1. Başlanğıc (İlk Qurulum)</h3>'
        . '<p>Saytı ilk dəfə açanda <strong>Dizayn rejimi seçmə</strong> ekranı çıxır. İki rejim var:</p>'
        . '<ul style="margin:8px 0 8px 20px;line-height:1.8">'
        . '<li><strong>Blok rejimi</strong> — hər bloku ayrıca düymə ilə əlavə edib form ilə doldurursunuz. Sadə və aydın.</li>'
        . '<li><strong>Builder rejimi</strong> — blokları sürükləyib (drag &amp; drop) səhifəyə yerləşdirirsiniz. WordPress kimi vizual.</li>'
        . '</ul>'
        . '<p>Rejimi seçib <em>Davam et</em> düyməsinə basın. Sonra admin panelə daxil olun.</p>'
        . '<p><strong>Defolt giriş:</strong> istifadəçi adı <code>admin</code>, şifrə <code>admin123</code>. Girişdən sonra Parametrlərdən şifrəni mütləq dəyişin.</p>';

    $content .= '<h3 style="margin:18px 0 8px">2. Admin Panel</h3>'
        . '<p>Admin panelə <code>?admin</code> ünvanı ilə daxil olursunuz. Sol menyuda bütün bölmələr var:</p>'
        . '<ul style="margin:8px 0 8px 20px;line-height:1.8">'
        . '<li><strong>Dashboard</strong> — saytın ümumi statistikası (səhifə, xəbər, form, mesaj, məhsul, sifariş, dəstək sayı).</li>'
        . '<li><strong>Səhifələr</strong> — səhifə yaratmaq, redaktə etmək, silmək, bloklarla qurmaq.</li>'
        . '<li><strong>Mesajlar</strong> — ziyarətçilərin kontakt formundan göndərdiyi mesajlar.</li>'
        . '<li><strong>Məhsullar</strong> — e-ticarət üçün məhsul əlavə etmək.</li>'
        . '<li><strong>Sifarişlər</strong> — müştərilərin verdiyi sifarişlər.</li>'
        . '<li><strong>Dəstək</strong> — texniki dəstək sorğuları (ticketlər).</li>'
        . '<li><strong>Xəbərlər</strong> — xəbər yazmaq və yayımlamaq.</li>'
        . '<li><strong>Formlar</strong> — xüsusi formalar yaratmaq və cavabları görmək.</li>'
        . '<li><strong>Header/Footer</strong> — saytın başlıq və alt hissəsini, loqonu, mövzunu dəyişmək.</li>'
        . '<li><strong>Parametrlər</strong> — sayt adı, admin məlumatları, dizayn rejimi.</li>'
        . '<li><strong>Tutorial</strong> — bu bələdçi.</li>'
        . '</ul>';

    $content .= '<h3 style="margin:18px 0 8px">3. Səhifə Yaratmaq və Redaktə Etmək</h3>'
        . '<p><strong>Yeni səhifə:</strong> Səhifələr → <em>+ Yeni səhifə</em>. Səhifə avtomatik yaranır, sonra redaktə edirsiniz.</p>'
        . '<p><strong>Üç redaktə üsulu var:</strong></p>'
        . '<ul style="margin:8px 0 8px 20px;line-height:1.8">'
        . '<li><strong>Canlı (Live)</strong> — vebsaytın özü görünür. Blokun üzərinə gəlib <em>✎ Redaktə</em> və ya <em>🗑 Sil</em> düymələrini görürsünüz. Aşağıda <em>+ Blok</em> ilə yeni blok əlavə edirsiniz. Hər şey səhifəni yeniləmədən, sinxron işləyir.</li>'
        . '<li><strong>Builder</strong> — solda blok palitrası, sağda canvas. Blokları sürükləyib yerləşdirir, sıralayırsınız.</li>'
        . '<li><strong>Redaktə</strong> — klassik form əsaslı redaktor. Blokları düymə ilə əlavə edib form ilə doldurursunuz.</li>'
        . '</ul>'
        . '<p><strong>Blok növləri:</strong> Hero (başlıq), Mətn, Şəkil, Qalereya, Xüsusiyyətlər, Kontakt formu, Məhsul qridi, FAQ, Dəstək formu, CTA, HTML, Xəbərlər siyahısı, Xüsusi form, Video, Sütunlar, Düymə, Rəy, Qiymət cədvəli, Komanda, Statistika, Xəritə, Boşluq, Ayırıcı.</p>'
        . '<p><strong>Blok sıralama:</strong> Builder-də blokları sürükləyib yuxarı/aşağı hərəkət etdirin. Klassik redaktorda ↑/↓ düymələri var.</p>'
        . '<p><strong>Yayımlama:</strong> Səhifəni yayımlamaq üçün <em>Yayında</em> qutusunu işarələyin. İşarələnməsə, səhifə qaralama olaraq qalır və ziyarətçilərə görünmür.</p>';

    $content .= '<h3 style="margin:18px 0 8px">4. Header / Footer və Mövzu</h3>'
        . '<p><strong>Header versiyaları (3 cür):</strong></p>'
        . '<ul style="margin:8px 0 8px 20px;line-height:1.8">'
        . '<li><strong>Klassik</strong> — loqo solda, menyu sağda.</li>'
        . '<li><strong>Mərkəzləşdirilmiş</strong> — loqo ortada, menyu altında.</li>'
        . '<li><strong>Üst bar</strong> — yuxarıda əlaqə/sosial barı, altında loqo və menyu.</li>'
        . '</ul>'
        . '<p><strong>Loqo:</strong> Loqo şəklinin URL-ni yazın. Boş olsa, sayt adı görünür.</p>'
        . '<p><strong>Header/Footer HTML:</strong> Əlavə mətn, telefon, sosial linklər əlavə edə bilərsiniz. Bu bütün səhifələrdə eyni görünür.</p>'
        . '<p><strong>Əsas rəng:</strong> Saytın əsas rəngini seçin — düymələr, qiymətlər, statistikalar avtomatik dəyişir.</p>'
        . '<p><strong>Xüsusi CSS:</strong> Saytın dizaynını tam dəyişmək üçün öz CSS kodunuzu yazın.</p>';

    $content .= '<h3 style="margin:18px 0 8px">5. Xəbərlər</h3>'
        . '<p>Xəbərlər → <em>+ Yeni xəbər</em>. Başlıq, şəkil URL və məzmun yazın. Yayımlamaq üçün <em>Yayında</em> qutusunu işarələyin.</p>'
        . '<p>Xəbərlər <code>?page=news</code> ünvanında görünür. İstənilən səhifəyə <strong>Xəbərlər siyahısı</strong> bloku qoyaraq xəbərləri göstərə bilərsiniz.</p>';

    $content .= '<h3 style="margin:18px 0 8px">6. Formlar (Form Builder)</h3>'
        . '<p>Formlar → <em>+ Yeni form</em>. Form adı yazın və sahələri aşağıdakı formatda əlavə edin (hər sətirdə bir sahə):</p>'
        . '<pre style="background:#f3f4f6;padding:12px;border-radius:6px;overflow:auto;font-size:.85rem">ad | Ad | text | 1
email | E-poçt | email | 1
seher | Şəhər | select | 0 | Bakı,Gəncə
mesaj | Mesaj | textarea | 1</pre>'
        . '<p>Format: <code>ad | Etiket | növ | tələb olunur (0/1)</code>. Növlər: <code>text, email, number, textarea, select</code>. Select üçün seçimləri vergüllə yazın.</p>'
        . '<p>Formu yaratdıqdan sonra səhifəyə <strong>Xüsusi form</strong> bloku qoyun və formu seçin. Göndərilən cavablar Formlar → <em>Cavablar</em> bölməsində görünür.</p>';

    $content .= '<h3 style="margin:18px 0 8px">7. E-Ticarət (Məhsul və Sifariş)</h3>'
        . '<p><strong>Məhsul əlavə et:</strong> Məhsullar → <em>+ Yeni məhsul</em>. Ad, qiymət, stok, şəkil URL və təsvir yazın.</p>'
        . '<p><strong>Məhsul göstər:</strong> Səhifəyə <strong>Məhsul qridi</strong> bloku qoyun. Ziyarətçilər məhsulu səbətə atıb sifariş verə bilər.</p>'
        . '<p><strong>Sifarişlər:</strong> Sifarişlər bölməsində müştəri məlumatı, məhsullar və ümumi məbləğ görünür.</p>';

    $content .= '<h3 style="margin:18px 0 8px">8. Kontakt və Dəstək</h3>'
        . '<p><strong>Kontakt formu:</strong> Səhifəyə <strong>Kontakt formu</strong> bloku qoyun. Ziyarətçilərin mesajları Mesajlar bölməsində görünür.</p>'
        . '<p><strong>Texniki dəstək:</strong> Səhifəyə <strong>Dəstək formu</strong> bloku qoyun. Sorğular Dəstək bölməsində görünür. Hər sorğuya cavab yazıb bağlaya bilərsiniz.</p>';

    $content .= '<h3 style="margin:18px 0 8px">9. Parametrlər</h3>'
        . '<ul style="margin:8px 0 8px 20px;line-height:1.8">'
        . '<li><strong>Dizayn rejimi</strong> — Blok və ya Builder rejimi arasında keçid. Hər iki rejim eyni məlumatı istifadə edir, heç nə itmir.</li>'
        . '<li><strong>Sayt adı</strong> — saytın adı (header və footer-da görünür).</li>'
        . '<li><strong>Admin istifadəçi adı</strong> — admin giriş adı.</li>'
        . '<li><strong>Yeni admin şifrəsi</strong> — şifrəni dəyişmək üçün yazın (boş buraxın — dəyişməsin).</li>'
        . '</ul>';

    $content .= '<h3 style="margin:18px 0 8px">10. Hostingə Yerləşdirmə</h3>'
        . '<p>Bu CMS tək fayldır (<code>index.php</code>). Hostingin <code>public_html</code> qovluğuna <code>index.php</code>, <code>data</code> və <code>uploads</code> qovluqlarını yükləyin. İlk açılışda məlumat bazası avtomatik yaranır. Ayrıca MySQL qurmağa ehtiyac yoxdur — SQLite istifadə olunur.</p>'
        . '<p><strong>Yerli sınaq:</strong> <code>php -S 127.0.0.1:8090</code> komandası ilə işlədib <code>http://127.0.0.1:8090</code> ünvanını açın.</p>';

    // ===== ENGLISH =====
    $content .= '<h2 id="en" style="margin:40px 0 12px;border-bottom:2px solid #2563eb;padding-bottom:6px">🇬🇧 English</h2>';

    $content .= '<h3 style="margin:18px 0 8px">1. Getting Started (First Setup)</h3>'
        . '<p>When you open the site for the first time, a <strong>Design Mode selection</strong> screen appears. There are two modes:</p>'
        . '<ul style="margin:8px 0 8px 20px;line-height:1.8">'
        . '<li><strong>Block mode</strong> — you add each block with a button and fill it in with a form. Simple and clear.</li>'
        . '<li><strong>Builder mode</strong> — you drag &amp; drop blocks onto the page. Visual, like WordPress.</li>'
        . '</ul>'
        . '<p>Choose a mode and click <em>Continue</em>. Then log in to the admin panel.</p>'
        . '<p><strong>Default login:</strong> username <code>admin</code>, password <code>admin123</code>. After logging in, change the password in Settings.</p>';

    $content .= '<h3 style="margin:18px 0 8px">2. Admin Panel</h3>'
        . '<p>Access the admin panel at <code>?admin</code>. The left menu contains all sections:</p>'
        . '<ul style="margin:8px 0 8px 20px;line-height:1.8">'
        . '<li><strong>Dashboard</strong> — overall site statistics (pages, news, forms, messages, products, orders, support).</li>'
        . '<li><strong>Pages</strong> — create, edit, delete pages and build them with blocks.</li>'
        . '<li><strong>Messages</strong> — messages sent by visitors via the contact form.</li>'
        . '<li><strong>Products</strong> — add products for e-commerce.</li>'
        . '<li><strong>Orders</strong> — orders placed by customers.</li>'
        . '<li><strong>Support</strong> — technical support tickets.</li>'
        . '<li><strong>News</strong> — write and publish news.</li>'
        . '<li><strong>Forms</strong> — create custom forms and view submissions.</li>'
        . '<li><strong>Header/Footer</strong> — change the site header, footer, logo and theme.</li>'
        . '<li><strong>Settings</strong> — site name, admin details, design mode.</li>'
        . '<li><strong>Tutorial</strong> — this guide.</li>'
        . '</ul>';

    $content .= '<h3 style="margin:18px 0 8px">3. Creating and Editing Pages</h3>'
        . '<p><strong>New page:</strong> Pages → <em>+ New page</em>. The page is created automatically, then you edit it.</p>'
        . '<p><strong>There are three editing methods:</strong></p>'
        . '<ul style="margin:8px 0 8px 20px;line-height:1.8">'
        . '<li><strong>Live</strong> — the website itself is shown. Hover over a block to see <em>✎ Edit</em> and <em>🗑 Delete</em> buttons. Use <em>+ Block</em> at the bottom to add a new block. Everything works synchronously without reloading the page.</li>'
        . '<li><strong>Builder</strong> — block palette on the left, canvas on the right. Drag blocks to place and reorder them.</li>'
        . '<li><strong>Edit</strong> — classic form-based editor. Add blocks with a button and fill them in with a form.</li>'
        . '</ul>'
        . '<p><strong>Block types:</strong> Hero, Text, Image, Gallery, Features, Contact form, Product grid, FAQ, Support form, CTA, HTML, News list, Custom form, Video, Columns, Button, Testimonial, Pricing, Team, Stats, Map, Spacer, Divider.</p>'
        . '<p><strong>Reordering blocks:</strong> In Builder, drag blocks up/down. In the classic editor, use the ↑/↓ buttons.</p>'
        . '<p><strong>Publishing:</strong> To publish a page, check the <em>Published</em> box. If unchecked, the page stays as a draft and is not visible to visitors.</p>';

    $content .= '<h3 style="margin:18px 0 8px">4. Header / Footer and Theme</h3>'
        . '<p><strong>Header versions (3 types):</strong></p>'
        . '<ul style="margin:8px 0 8px 20px;line-height:1.8">'
        . '<li><strong>Classic</strong> — logo on the left, menu on the right.</li>'
        . '<li><strong>Centered</strong> — logo centered on top, menu below.</li>'
        . '<li><strong>Top bar</strong> — contact/social bar on top, logo and menu below.</li>'
        . '</ul>'
        . '<p><strong>Logo:</strong> Enter the logo image URL. If empty, the site name is shown.</p>'
        . '<p><strong>Header/Footer HTML:</strong> Add extra text, phone, social links. This appears on all pages.</p>'
        . '<p><strong>Primary color:</strong> Choose the site primary color — buttons, prices, stats change automatically.</p>'
        . '<p><strong>Custom CSS:</strong> Write your own CSS to fully change the site design.</p>';

    $content .= '<h3 style="margin:18px 0 8px">5. News</h3>'
        . '<p>News → <em>+ New post</em>. Enter a title, image URL and content. Check <em>Published</em> to publish.</p>'
        . '<p>News appears at <code>?page=news</code>. You can show news on any page by adding a <strong>News list</strong> block.</p>';

    $content .= '<h3 style="margin:18px 0 8px">6. Forms (Form Builder)</h3>'
        . '<p>Forms → <em>+ New form</em>. Enter a form name and add fields in the following format (one field per line):</p>'
        . '<pre style="background:#f3f4f6;padding:12px;border-radius:6px;overflow:auto;font-size:.85rem">name | Name | text | 1
email | Email | email | 1
city | City | select | 0 | Baku,Ganja
message | Message | textarea | 1</pre>'
        . '<p>Format: <code>name | Label | type | required (0/1)</code>. Types: <code>text, email, number, textarea, select</code>. For select, write options separated by commas.</p>'
        . '<p>After creating the form, add a <strong>Custom form</strong> block to a page and select the form. Submissions appear under Forms → <em>Submissions</em>.</p>';

    $content .= '<h3 style="margin:18px 0 8px">7. E-Commerce (Products and Orders)</h3>'
        . '<p><strong>Add product:</strong> Products → <em>+ New product</em>. Enter name, price, stock, image URL and description.</p>'
        . '<p><strong>Show products:</strong> Add a <strong>Product grid</strong> block to a page. Visitors can add products to the cart and place orders.</p>'
        . '<p><strong>Orders:</strong> The Orders section shows customer details, products and the total amount.</p>';

    $content .= '<h3 style="margin:18px 0 8px">8. Contact and Support</h3>'
        . '<p><strong>Contact form:</strong> Add a <strong>Contact form</strong> block to a page. Visitor messages appear in the Messages section.</p>'
        . '<p><strong>Technical support:</strong> Add a <strong>Support form</strong> block to a page. Requests appear in the Support section. You can reply to and close each request.</p>';

    $content .= '<h3 style="margin:18px 0 8px">9. Settings</h3>'
        . '<ul style="margin:8px 0 8px 20px;line-height:1.8">'
        . '<li><strong>Design mode</strong> — switch between Block and Builder modes. Both modes use the same data, nothing is lost.</li>'
        . '<li><strong>Site name</strong> — the site name (shown in header and footer).</li>'
        . '<li><strong>Admin username</strong> — the admin login name.</li>'
        . '<li><strong>New admin password</strong> — enter to change the password (leave empty to keep it).</li>'
        . '</ul>';

    $content .= '<h3 style="margin:18px 0 8px">10. Hosting Deployment</h3>'
        . '<p>This CMS is a single file (<code>index.php</code>). Upload <code>index.php</code>, the <code>data</code> and <code>uploads</code> folders to the hosting <code>public_html</code> directory. The database is created automatically on first run. No separate MySQL is needed — SQLite is used.</p>'
        . '<p><strong>Local testing:</strong> Run <code>php -S 127.0.0.1:8090</code> and open <code>http://127.0.0.1:8090</code>.</p>';

    $content .= '</div>';
    admin_layout('Tutorial', $content, 'tutorial');
}

/* ============================================================
 * 13. PARAMETRLƏR
 * ============================================================ */
function admin_settings() {
    $mode = setting('design_mode', 'blocks');
    $content = '<div class="card"><h2 style="margin-bottom:14px">Dizayn rejimi</h2>'
        . '<form method="post" action="?admin&view=settings&action=save_settings">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px">'
        . '<label style="cursor:pointer;border:2px solid ' . ($mode === 'blocks' ? '#2563eb' : '#e5e7eb') . ';border-radius:8px;padding:16px;display:block">'
        . '<input type="radio" name="design_mode" value="blocks" style="width:auto" ' . ($mode === 'blocks' ? 'checked' : '') . '> '
        . '<strong>Blok rejimi</strong><br><span style="color:#6b7280;font-size:.85rem">Hər bloku düymə ilə əlavə edib form ilə doldurursunuz.</span></label>'
        . '<label style="cursor:pointer;border:2px solid ' . ($mode === 'builder' ? '#2563eb' : '#e5e7eb') . ';border-radius:8px;padding:16px;display:block">'
        . '<input type="radio" name="design_mode" value="builder" style="width:auto" ' . ($mode === 'builder' ? 'checked' : '') . '> '
        . '<strong>Builder rejimi</strong><br><span style="color:#6b7280;font-size:.85rem">Blokları sürükləyib yerləşdirirsiniz (drag & drop).</span></label>'
        . '</div>'
        . '<button class="btn" type="submit">Rejimi yadda saxla</button></form></div>';
    $content .= '<div class="card"><form method="post" action="?admin&view=settings&action=save_settings">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<label>Sayt adı</label><input type="text" name="site_name" value="' . e(setting('site_name')) . '">'
        . '<label>Admin istifadəçi adı</label><input type="text" name="admin_user" value="' . e(setting('admin_user')) . '">'
        . '<label>Yeni admin şifrəsi (boş buraxın — dəyişməsin)</label><input type="password" name="admin_pass">'
        . '<button class="btn" type="submit">Yadda saxla</button></form></div>';
    admin_layout('Parametrlər', $content, 'settings');
}

function admin_settings_save() {
    csrf_check();
    if (isset($_POST['design_mode'])) {
        $mode = $_POST['design_mode'] === 'builder' ? 'builder' : 'blocks';
        set_setting('design_mode', $mode);
    }
    set_setting('site_name', trim($_POST['site_name'] ?? setting('site_name')));
    set_setting('admin_user', trim($_POST['admin_user'] ?? setting('admin_user')));
    if (!empty($_POST['admin_pass'])) {
        set_setting('admin_pass', password_hash($_POST['admin_pass'], PASSWORD_DEFAULT));
    }
    flash('Parametrlər yadda saxlanıldı.');
    redirect('?admin&view=settings');
}

/* ============================================================
 * 13b. XƏBƏRLƏR (NEWS)
 * ============================================================ */
function admin_news() {
    $rows = db()->query("SELECT * FROM posts ORDER BY id DESC")->fetchAll();
    $content = '<a class="btn green" href="?admin&view=news&action=new_post">+ Yeni xəbər</a><br><br>';
    $content .= '<table><tr><th>ID</th><th>Başlıq</th><th>Şəkil</th><th>Status</th><th>Tarix</th><th>Əməliyyat</th></tr>';
    foreach ($rows as $n) {
        $img = $n['image'] ? '<img src="' . e($n['image']) . '" style="width:50px;height:50px;object-fit:cover;border-radius:4px">' : '—';
        $status = $n['published'] ? '<span class="badge green">Yayında</span>' : '<span class="badge red">Qaralama</span>';
        $content .= '<tr><td>' . $n['id'] . '</td><td>' . e($n['title']) . '</td><td>' . $img . '</td>'
            . '<td>' . $status . '</td><td>' . e($n['created_at']) . '</td>'
            . '<td><a class="btn sm" href="?admin&view=news&action=edit_post&id=' . $n['id'] . '">Redaktə</a> '
            . '<a class="btn sm red" href="?admin&view=news&action=delete_post&id=' . $n['id'] . '" onclick="return confirm(\'Silmək?\')">Sil</a></td></tr>';
    }
    $content .= '</table>';
    admin_layout('Xəbərlər', $content, 'news');
}

function admin_post_form($p = null) {
    $p = $p ?: ['id' => 0, 'title' => '', 'content' => '', 'image' => '', 'published' => 1];
    $action = $p['id'] ? 'save_post&id=' . $p['id'] : 'save_post';
    $content = '<a class="btn gray" href="?admin&view=news">← Xəbərlər</a><br><br>';
    $content .= '<div class="card"><form method="post" action="?admin&view=news&action=' . $action . '">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<label>Başlıq</label><input type="text" name="title" value="' . e($p['title']) . '" required>'
        . '<label>Şəkil URL</label><input type="text" name="image" value="' . e($p['image']) . '">'
        . '<label>Məzmun</label><textarea name="content" style="min-height:200px">' . e($p['content']) . '</textarea>'
        . '<label><input type="checkbox" name="published" value="1" style="width:auto" ' . ($p['published'] ? 'checked' : '') . '> Yayında</label><br><br>'
        . '<button class="btn" type="submit">Yadda saxla</button></form></div>';
    admin_layout($p['id'] ? 'Xəbər redaktə' : 'Yeni xəbər', $content, 'news');
}

function admin_post_save($id = null) {
    csrf_check();
    $title = trim($_POST['title']);
    $slug = slugify($title) . '-' . time();
    $published = isset($_POST['published']) ? 1 : 0;
    if ($id) {
        $st = db()->prepare("UPDATE posts SET title=?, content=?, image=?, published=? WHERE id=?");
        $st->execute([$title, trim($_POST['content']), trim($_POST['image']), $published, $id]);
    } else {
        $st = db()->prepare("INSERT INTO posts (title,slug,content,image,published,created_at) VALUES (?,?,?,?,?,?)");
        $st->execute([$title, $slug, trim($_POST['content']), trim($_POST['image']), $published, date('Y-m-d H:i:s')]);
    }
    flash('Xəbər yadda saxlanıldı.');
    redirect('?admin&view=news');
}

function admin_post_delete($id) {
    $st = db()->prepare("DELETE FROM posts WHERE id=?");
    $st->execute([$id]);
    flash('Xəbər silindi.');
    redirect('?admin&view=news');
}

/* ============================================================
 * 13c. FORM BUILDER
 * ============================================================ */
function admin_forms() {
    $rows = db()->query("SELECT * FROM forms ORDER BY id DESC")->fetchAll();
    $content = '<a class="btn green" href="?admin&view=forms&action=new_form">+ Yeni form</a><br><br>';
    $content .= '<table><tr><th>ID</th><th>Ad</th><th>Sahə sayı</th><th>Cavablar</th><th>Əməliyyat</th></tr>';
    foreach ($rows as $fm) {
        $cnt = count(json_decode($fm['fields'] ?: '[]', true));
        $sub = db()->prepare("SELECT COUNT(*) c FROM form_submissions WHERE form_id=?");
        $sub->execute([$fm['id']]);
        $subcnt = $sub->fetch()['c'];
        $content .= '<tr><td>' . $fm['id'] . '</td><td>' . e($fm['name']) . '</td><td>' . $cnt . '</td><td>' . $subcnt . '</td>'
            . '<td><a class="btn sm" href="?admin&view=forms&action=edit_form&id=' . $fm['id'] . '">Redaktə</a> '
            . '<a class="btn sm gray" href="?admin&view=forms&action=form_submissions&id=' . $fm['id'] . '">Cavablar</a> '
            . '<a class="btn sm red" href="?admin&view=forms&action=delete_form&id=' . $fm['id'] . '" onclick="return confirm(\'Silmək?\')">Sil</a></td></tr>';
    }
    $content .= '</table>';
    admin_layout('Formlar', $content, 'forms');
}

function admin_form_form($fm = null) {
    $fm = $fm ?: ['id' => 0, 'name' => '', 'fields' => '[]'];
    $action = $fm['id'] ? 'save_form&id=' . $fm['id'] : 'save_form';
    $fields = json_decode($fm['fields'] ?: '[]', true) ?: [];
    $content = '<a class="btn gray" href="?admin&view=forms">← Formlar</a><br><br>';
    $content .= '<div class="card"><form method="post" action="?admin&view=forms&action=' . $action . '">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<label>Form adı</label><input type="text" name="name" value="' . e($fm['name']) . '" required>'
        . '<h3 style="margin:16px 0 8px">Sahələr</h3>'
        . '<p style="color:#6b7280;font-size:.85rem;margin-bottom:12px">Hər sətirdə bir sahə. Format: <code>ad | Etiket | növ | tələb olunur (0/1)</code>. Növlər: text, email, number, textarea, select. Select üçün seçimləri vergüllə yazın: <code>seher | Şəhər | select | 1 | Bakı,Gəncə</code></p>'
        . '<textarea name="fields" style="min-height:180px;font-family:monospace">';
    foreach ($fields as $fld) {
        $line = $fld['name'] . ' | ' . ($fld['label'] ?? '') . ' | ' . ($fld['type'] ?? 'text') . ' | ' . (!empty($fld['required']) ? '1' : '0');
        if (!empty($fld['options'])) { $line .= ' | ' . str_replace("\n", ',', $fld['options']); }
        $content .= e($line) . "\n";
    }
    $content .= '</textarea>'
        . '<button class="btn" type="submit">Yadda saxla</button></form></div>';
    admin_layout($fm['id'] ? 'Form redaktə' : 'Yeni form', $content, 'forms');
}

function admin_form_save($id = null) {
    csrf_check();
    $name = trim($_POST['name']);
    $fields = [];
    foreach (preg_split('/\r?\n/', $_POST['fields']) as $line) {
        $line = trim($line);
        if ($line === '') { continue; }
        $parts = array_map('trim', explode('|', $line));
        $fld = [
            'name' => slugify($parts[0]) ?: 'saha',
            'label' => $parts[1] ?? $parts[0],
            'type' => $parts[2] ?? 'text',
            'required' => ($parts[3] ?? '0') === '1',
        ];
        if (($fld['type'] === 'select') && isset($parts[4])) {
            $fld['options'] = str_replace(',', "\n", $parts[4]);
        }
        $fields[] = $fld;
    }
    if ($id) {
        $st = db()->prepare("UPDATE forms SET name=?, fields=? WHERE id=?");
        $st->execute([$name, json_encode($fields), $id]);
    } else {
        $st = db()->prepare("INSERT INTO forms (name,fields,created_at) VALUES (?,?,?)");
        $st->execute([$name, json_encode($fields), date('Y-m-d H:i:s')]);
    }
    flash('Form yadda saxlanıldı.');
    redirect('?admin&view=forms');
}

function admin_form_delete($id) {
    $st = db()->prepare("DELETE FROM forms WHERE id=?");
    $st->execute([$id]);
    $st = db()->prepare("DELETE FROM form_submissions WHERE form_id=?");
    $st->execute([$id]);
    flash('Form silindi.');
    redirect('?admin&view=forms');
}

function admin_form_submissions($id) {
    $st = db()->prepare("SELECT * FROM forms WHERE id=?");
    $st->execute([$id]);
    $fm = $st->fetch();
    if (!$fm) { redirect('?admin&view=forms'); }
    $fields = json_decode($fm['fields'] ?: '[]', true) ?: [];
    $rows = db()->prepare("SELECT * FROM form_submissions WHERE form_id=? ORDER BY id DESC");
    $rows->execute([$id]);
    $content = '<a class="btn gray" href="?admin&view=forms">← Formlar</a><br><br>';
    $content .= '<h2 style="margin-bottom:14px">' . e($fm['name']) . ' — cavablar</h2>';
    $content .= '<table><tr><th>ID</th>';
    foreach ($fields as $fld) { $content .= '<th>' . e($fld['label'] ?? $fld['name']) . '</th>'; }
    $content .= '<th>Tarix</th></tr>';
    foreach ($rows->fetchAll() as $r) {
        $data = json_decode($r['data'] ?: '[]', true) ?: [];
        $content .= '<tr><td>' . $r['id'] . '</td>';
        foreach ($fields as $fld) { $content .= '<td>' . e($data[$fld['name']] ?? '') . '</td>'; }
        $content .= '<td>' . e($r['created_at']) . '</td></tr>';
    }
    $content .= '</table>';
    admin_layout('Form cavabları', $content, 'forms');
}

/* ============================================================
 * 13d. HEADER / FOOTER / MÖVZU
 * ============================================================ */
function admin_theme() {
    $hs = setting('header_style', '1');
    $styles = [
        '1' => 'Klassik — loqo solda, menyu sağda',
        '2' => 'Mərkəzləşdirilmiş — loqo ortada, menyu altında',
        '3' => 'Üst bar — yuxarıda əlaqə/sosial barı, altında loqo və menyu',
    ];
    $style_opts = '';
    foreach ($styles as $k => $v) {
        $style_opts .= '<label style="cursor:pointer;border:2px solid ' . ($hs === $k ? '#2563eb' : '#e5e7eb') . ';border-radius:8px;padding:12px;display:block;margin-bottom:8px">'
            . '<input type="radio" name="header_style" value="' . $k . '" style="width:auto" ' . ($hs === $k ? 'checked' : '') . '> ' . e($v) . '</label>';
    }
    $content = '<div class="card"><h2 style="margin-bottom:14px">Header (başlıq)</h2>'
        . '<form method="post" action="?admin&view=theme&action=save_theme">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<label>Header versiyası</label>' . $style_opts
        . '<label>Loqo şəkli URL (boş olsa sayt adı görünür)</label><input type="text" name="header_logo" value="' . e(setting('header_logo')) . '">'
        . '<label>Header əlavə HTML (məs. telefon, sosial linklər)</label><textarea name="header_html">' . e(setting('header_html')) . '</textarea>'
        . '<h2 style="margin:20px 0 14px">Footer (alt hissə)</h2>'
        . '<label>Footer HTML (boş olsa avtomatik copyright görünür)</label><textarea name="footer_html" style="min-height:120px">' . e(setting('footer_html')) . '</textarea>'
        . '<h2 style="margin:20px 0 14px">Mövzu</h2>'
        . '<label>Əsas rəng</label><input type="color" name="primary_color" value="' . e(setting('primary_color', '#2563eb')) . '" style="width:80px;height:40px">'
        . '<label>Xüsusi CSS (saytın dizaynını başdan dəyişmək üçün)</label><textarea name="custom_css" style="min-height:150px;font-family:monospace">' . e(setting('custom_css')) . '</textarea>'
        . '<button class="btn" type="submit">Yadda saxla</button></form></div>';
    admin_layout('Header / Footer / Mövzu', $content, 'theme');
}

function admin_theme_save() {
    csrf_check();
    set_setting('header_logo', trim($_POST['header_logo']));
    set_setting('header_html', $_POST['header_html']);
    set_setting('footer_html', $_POST['footer_html']);
    set_setting('primary_color', trim($_POST['primary_color']));
    set_setting('custom_css', $_POST['custom_css']);
    if (isset($_POST['header_style'])) {
        $hs = in_array($_POST['header_style'], ['1', '2', '3']) ? $_POST['header_style'] : '1';
        set_setting('header_style', $hs);
    }
    flash('Header/Footer və mövzu yadda saxlanıldı.');
    redirect('?admin&view=theme');
}

/* ============================================================
 * 14. ADMIN ROUTER
 * ============================================================ */
function admin_router() {
    $action = $_GET['action'] ?? '';
    $view = $_GET['view'] ?? '';

    // Login / logout
    if ($action === 'logout') {
        session_destroy();
        redirect('?admin');
    }
    if (!is_admin()) {
        admin_login();
        return;
    }

    // Aksiyalar
    switch ($action) {
        case 'new_page': admin_page_new(); return;
        case 'save_page': admin_page_save((int)$_GET['id']); return;
        case 'delete': admin_page_delete((int)$_GET['id']); return;
        case 'add_block': admin_block_add((int)$_GET['id']); return;
        case 'block_form': admin_block_form_ajax((int)$_GET['id'], (int)$_GET['idx']); return;
        case 'save_block': admin_block_save((int)$_GET['id'], (int)$_GET['idx']); return;
        case 'delete_block': admin_block_delete((int)$_GET['id'], (int)$_GET['idx']); return;
        case 'reorder_blocks': admin_block_reorder((int)$_GET['id']); return;
        case 'move': admin_block_move((int)$_GET['id'], $_GET['dir'], (int)$_GET['idx']); return;
        case 'new_product': admin_product_form(); return;
        case 'edit_product':
            $st = db()->prepare("SELECT * FROM products WHERE id=?");
            $st->execute([(int)$_GET['id']]);
            admin_product_form($st->fetch() ?: null); return;
        case 'save_product': admin_product_save(isset($_GET['id']) ? (int)$_GET['id'] : null); return;
        case 'delete_product': admin_product_delete((int)$_GET['id']); return;
        case 'reply_ticket': admin_ticket_reply((int)$_GET['id']); return;
        case 'save_reply': admin_ticket_save_reply((int)$_GET['id']); return;
        case 'save_settings': admin_settings_save(); return;
        case 'new_post': admin_post_form(); return;
        case 'edit_post':
            $st = db()->prepare("SELECT * FROM posts WHERE id=?");
            $st->execute([(int)$_GET['id']]);
            admin_post_form($st->fetch() ?: null); return;
        case 'save_post': admin_post_save(isset($_GET['id']) ? (int)$_GET['id'] : null); return;
        case 'delete_post': admin_post_delete((int)$_GET['id']); return;
        case 'new_form': admin_form_form(); return;
        case 'edit_form':
            $st = db()->prepare("SELECT * FROM forms WHERE id=?");
            $st->execute([(int)$_GET['id']]);
            admin_form_form($st->fetch() ?: null); return;
        case 'save_form': admin_form_save(isset($_GET['id']) ? (int)$_GET['id'] : null); return;
        case 'delete_form': admin_form_delete((int)$_GET['id']); return;
        case 'form_submissions': admin_form_submissions((int)$_GET['id']); return;
        case 'save_theme': admin_theme_save(); return;
    }

    // Görünüşlər
    switch ($view) {
        case 'pages':
            if (isset($_GET['action']) && $_GET['action'] === 'edit') { admin_page_edit((int)$_GET['id']); return; }
            if (isset($_GET['action']) && $_GET['action'] === 'edit_block') { admin_block_edit((int)$_GET['id'], (int)$_GET['idx']); return; }
            if (isset($_GET['action']) && $_GET['action'] === 'builder') { admin_page_builder((int)$_GET['id']); return; }
            if (isset($_GET['action']) && $_GET['action'] === 'live') { admin_live_editor((int)$_GET['id']); return; }
            admin_pages(); return;
        case 'messages': admin_messages(); return;
        case 'products': admin_products(); return;
        case 'orders': admin_orders(); return;
        case 'tickets': admin_tickets(); return;
        case 'news': admin_news(); return;
        case 'forms': admin_forms(); return;
        case 'theme': admin_theme(); return;
        case 'settings': admin_settings(); return;
        case 'tutorial': admin_tutorial(); return;
        default: admin_dashboard(); return;
    }
}

/* ============================================================
 * 15. ƏSAS DISPATCHER
 * ============================================================ */
if (setting('design_mode') === '') {
    setup_wizard();
} elseif (isset($_GET['admin'])) {
    admin_router();
} else {
    public_router();
}
