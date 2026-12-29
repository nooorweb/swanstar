<?php
/**
 * Admin panel i18n — English only (no Urdu / Hindi / Arabic / Chinese UI).
 */

if (!defined('ADMIN_I18N_LOADED')) {
    define('ADMIN_I18N_LOADED', true);
    define('ADMIN_DEFAULT_LANG', 'en');
    define('ADMIN_LANG_COOKIE', 'admin_lang_v2');

    $ADMIN_SUPPORTED_LANGS = [
        'en' => ['label' => 'English', 'native' => 'English', 'dir' => 'ltr'],
    ];

    admin_i18n_bootstrap();
}

function admin_i18n_bootstrap(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    if (isset($_GET['set_lang']) && is_string($_GET['set_lang'])) {
        admin_set_lang($_GET['set_lang']);
        $uri = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
        header('Location: ' . $uri);
        exit;
    }

    // Always English. Drop leftover zh/ar/hi cookies so no non-English UI remains.
    $_SESSION['admin_lang'] = 'en';
    setcookie(ADMIN_LANG_COOKIE, 'en', time() + 365 * 24 * 3600, '/');
    if (isset($_COOKIE['admin_lang'])) {
        setcookie('admin_lang', '', time() - 3600, '/');
        unset($_COOKIE['admin_lang']);
    }
}

function admin_supported_langs(): array
{
    global $ADMIN_SUPPORTED_LANGS;
    return $ADMIN_SUPPORTED_LANGS;
}

function admin_normalize_lang(?string $lang): string
{
    $lang = strtolower(trim((string) $lang));
    $supported = array_keys(admin_supported_langs());
    return in_array($lang, $supported, true) ? $lang : ADMIN_DEFAULT_LANG;
}

function admin_set_lang(string $lang): void
{
    $lang = admin_normalize_lang($lang);
    $_SESSION['admin_lang'] = $lang;
    setcookie(ADMIN_LANG_COOKIE, $lang, time() + 365 * 24 * 3600, '/');
    setcookie('admin_lang', '', time() - 3600, '/');
}

function admin_lang(): string
{
    return admin_normalize_lang($_SESSION['admin_lang'] ?? ADMIN_DEFAULT_LANG);
}

function admin_lang_dir(): string
{
    $langs = admin_supported_langs();
    $code = admin_lang();
    return $langs[$code]['dir'] ?? 'ltr';
}

function admin_lang_attr(): string
{
    return admin_lang();
}

function admin_load_translations(): array
{
    static $cache = [];
    $lang = admin_lang();
    if (isset($cache[$lang])) {
        return $cache[$lang];
    }
    $base = __DIR__ . '/lang';
    $en = is_file($base . '/en.php') ? include $base . '/en.php' : [];
    if ($lang === 'en') {
        $cache[$lang] = $en;
        return $cache[$lang];
    }
    $file = $base . '/' . $lang . '.php';
    $local = is_file($file) ? include $file : [];
    $cache[$lang] = array_merge($en, $local);
    return $cache[$lang];
}

/** Translate string; English text is the lookup key. */
function t(string $text, array $replace = [], bool $escape = true): string
{
    $dict = admin_load_translations();
    $out = $dict[$text] ?? $text;
    foreach ($replace as $key => $val) {
        $out = str_replace(':' . $key, (string) $val, $out);
    }
    return $escape ? htmlspecialchars($out, ENT_QUOTES, 'UTF-8') : $out;
}

/** Raw translate for JS JSON / attributes where caller handles escaping. */
function tj(string $text): string
{
    return t($text, [], false);
}

function admin_i18n_json_script(): string
{
    $dict = admin_load_translations();
    $payload = json_encode($dict, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
    $lang = admin_lang();
    $dir = admin_lang_dir();
    return '<script>window.ADMIN_LANG=' . json_encode($lang) . ';window.ADMIN_LANG_DIR=' . json_encode($dir) . ';window.ADMIN_I18N=' . $payload . ';</script>';
}

function admin_lang_switcher_html(?array $onlyCodes = null): string
{
    $langs = admin_supported_langs();
    if ($onlyCodes !== null) {
        $filtered = [];
        foreach ($onlyCodes as $code) {
            if (isset($langs[$code])) {
                $filtered[$code] = $langs[$code];
            }
        }
        $langs = $filtered;
    }
    if ($langs === [] || count($langs) < 2) {
        return '';
    }
    $current = admin_lang();
    $html = '<li class="nav-item d-flex align-items-center me-3 admin-lang-switcher">';
    $html .= '<select class="form-select form-select-sm admin-lang-select" id="adminLangSelect" aria-label="' . t('Language') . '">';
    foreach ($langs as $code => $meta) {
        $sel = $code === $current ? ' selected' : '';
        $html .= '<option value="' . htmlspecialchars($code) . '"' . $sel . '>' . htmlspecialchars($meta['native']) . '</option>';
    }
    $html .= '</select></li>';
    return $html;
}

function admin_rtl_class(): string
{
    return admin_lang_dir() === 'rtl' ? ' admin-rtl' : '';
}
