<?php
declare(strict_types=1);

require_once __DIR__ . '/version.php';

// ==============================================================================
// String / mbstring backward compatibility polyfills
// ==============================================================================
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool
    {
        return $needle === '' || (strlen($haystack) >= strlen($needle) && substr_compare($haystack, $needle, -strlen($needle)) === 0);
    }
}

if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(string $string, ?string $encoding = 'UTF-8'): string
    {
        $lower = [
            'a','b','c','d','e','f','g','h','i','j','k','l','m','n','o','p','q','r','s','t','u','v','w','x','y','z',
            'ą','ć','ę','ł','ń','ó','ś','ź','ż',
            'ä','ö','ü','ß','à','á','â','ã','ä','å','æ','ç','è','é','ê','ë','ì','í','î','ï','ð','ñ','ò','ó','ô','õ','ö','ø','ù','ú','û','ü','ý','þ','ÿ',
            'а','б','в','г','д','е','ё','ж','з','и','й','к','л','м','н','о','п','р','с','т','у','ф','х','ц','ч','ш','щ','ъ','ы','ь','э','ю','я',
            'є','і','ї','ґ'
        ];
        $upper = [
            'A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W','X','Y','Z',
            'Ą','Ć','Ę','Ł','Ń','Ó','Ś','Ź','Ż',
            'Ä','Ö','Ü','SS','À','Á','Â','Ã','Ä','Å','Æ','Ç','È','É','Ê','Ë','Ì','Í','Î','Ï','Ð','Ñ','Ò','Ó','Ô','Õ','Ö','Ø','Ù','Ú','Û','Ü','Ý','Þ','Ÿ',
            'А','Б','В','Г','Д','Е','Ё','Ж','З','И','Й','К','Л','М','Н','О','П','Р','С','Т','У','Ф','Х','Ц','Ч','Ш','Щ','Ъ','Ы','Ь','Э','Ю','Я',
            'Є','І','Ї','Ґ'
        ];
        return str_replace($lower, $upper, $string);
    }
}

if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $string, ?string $encoding = 'UTF-8'): string
    {
        $upper = [
            'A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W','X','Y','Z',
            'Ą','Ć','Ę','Ł','Ń','Ó','Ś','Ź','Ż',
            'Ä','Ö','Ü','À','Á','Â','Ã','Ä','Å','Æ','Ç','È','É','Ê','Ë','Ì','Í','Î','Ï','Ð','Ñ','Ò','Ó','Ô','Õ','Ö','Ø','Ù','Ú','Û','Ü','Ý','Þ','Ÿ',
            'А','Б','В','Г','Д','Е','Ё','Ж','З','И','Й','К','Л','М','Н','О','П','Р','С','Т','У','Ф','Х','Ц','Ч','Ш','Щ','Ъ','Ы','Ь','Э','Ю','Я',
            'Є','І','Ї','Ґ'
        ];
        $lower = [
            'a','b','c','d','e','f','g','h','i','j','k','l','m','n','o','p','q','r','s','t','u','v','w','x','y','z',
            'ą','ć','ę','ł','ń','ó','ś','ź','ż',
            'ä','ö','ü','à','á','â','ã','ä','å','æ','ç','è','é','ê','ë','ì','í','î','ï','ð','ñ','ò','ó','ô','õ','ö','ø','ù','ú','û','ü','ý','þ','ÿ',
            'а','б','в','г','д','е','ё','ж','з','и','й','к','л','м','н','о','п','р','с','т','у','ф','х','ц','ч','ш','щ','ъ','ы','ь','э','ю','я',
            'є','і','ї','ґ'
        ];
        return str_replace($upper, $lower, $string);
    }
}

if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = 'UTF-8'): int
    {
        if (function_exists('iconv_strlen')) {
            $len = @iconv_strlen($string, $encoding ?? 'UTF-8');
            if ($len !== false) return $len;
        }
        return strlen($string);
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = 'UTF-8'): string
    {
        if (function_exists('iconv_substr')) {
            $sub = @iconv_substr($string, $start, $length ?? 2147483647, $encoding ?? 'UTF-8');
            if ($sub !== false) return $sub;
        }
        return substr($string, $start, $length ?? 2147483647);
    }
}

if (!function_exists('mb_check_encoding')) {
    function mb_check_encoding(?string $value = null, ?string $encoding = 'UTF-8'): bool
    {
        if ($value === null) return true;
        return (bool)preg_match('//u', $value);
    }
}

/**
 * Internationalization (i18n) Manager for Quizz Platform.
 * Supports multiple languages: EN (default), PL, SK, CS, DE, FR, UA, RU.
 * All variables, classes, and methods are written in English.
 */
class I18nManager
{
    public const VERSION = QUIZZ_APP_VERSION;
    private static string $currentLanguage = 'EN';
    private static array $dictionary = [];
    private static bool $initialized = false;

    /**
     * Returns the global application version.
     */
    public static function getAppVersion(): string
    {
        return QUIZZ_APP_VERSION;
    }

    /**
     * Supported languages with code, English name, native name, and flag emoji.
     */
    public static array $supportedLanguages = [
        'EN' => ['code' => 'EN', 'name' => 'English', 'native' => 'English', 'flag' => '🇬🇧'],
        'PL' => ['code' => 'PL', 'name' => 'Polish', 'native' => 'Polski', 'flag' => '🇵🇱'],
        'SK' => ['code' => 'SK', 'name' => 'Slovak', 'native' => 'Slovenčina', 'flag' => '🇸🇰'],
        'CS' => ['code' => 'CS', 'name' => 'Czech', 'native' => 'Čeština', 'flag' => '🇨🇿'],
        'DE' => ['code' => 'DE', 'name' => 'German', 'native' => 'Deutsch', 'flag' => '🇩🇪'],
        'FR' => ['code' => 'FR', 'name' => 'French', 'native' => 'Français', 'flag' => '🇫🇷'],
        'UA' => ['code' => 'UA', 'name' => 'Ukrainian', 'native' => 'Українська', 'flag' => '🇺🇦'],
        'RU' => ['code' => 'RU', 'name' => 'Russian', 'native' => 'Русский', 'flag' => '🇷🇺']
    ];

    /**
     * Initializes the internationalization system.
     * Determines the active language from query parameters, or defaults to EN.
     * Operates completely without HTTP cookies (zero tracking, zero cookie prompt needed).
     */
    public static function init(?string $defaultLang = 'EN'): void
    {
        if (self::$initialized) {
            return;
        }

        // If legacy cookie exists from an earlier version, expire and delete it
        if (isset($_COOKIE['quizz_lang']) && !headers_sent()) {
            @setcookie('quizz_lang', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'httponly' => false,
                'samesite' => 'Lax'
            ]);
            unset($_COOKIE['quizz_lang']);
        }

        $selectedLang = '';

        // 1. Check URL query parameter ?lang=XX, POST lang, or X-Quizz-Lang header
        $rawLang = $_GET['lang'] ?? $_POST['lang'] ?? $_SERVER['HTTP_X_QUIZZ_LANG'] ?? '';
        if (is_string($rawLang) && $rawLang !== '') {
            $candidate = strtoupper(trim($rawLang));
            if (isset(self::$supportedLanguages[$candidate])) {
                $selectedLang = $candidate;
            }
        }

        // 2. Fallback to default language (EN)
        if ($selectedLang === '') {
            $candidate = strtoupper(trim((string)$defaultLang));
            $selectedLang = isset(self::$supportedLanguages[$candidate]) ? $candidate : 'EN';
        }

        self::$currentLanguage = $selectedLang;
        self::loadDictionary(self::$currentLanguage);
        self::$initialized = true;
    }

    /**
     * Returns the active language code (e.g. 'EN', 'PL').
     */
    public static function getLanguage(): string
    {
        if (!self::$initialized) {
            self::init();
        }
        return self::$currentLanguage;
    }

    /**
     * Overrides and forces the active language (e.g. locks to 'EN' when language switching is disabled).
     */
    public static function setLanguage(string $lang): void
    {
        $candidate = strtoupper(trim($lang));
        if (isset(self::$supportedLanguages[$candidate])) {
            self::$currentLanguage = $candidate;
            self::loadDictionary(self::$currentLanguage);
            self::$initialized = true;
        }
    }

    /**
     * Loads the language file for the given language code.
     */
    public static function loadDictionary(string $langCode): void
    {
        $baseDir = __DIR__;
        $candidates = [
            $baseDir . "/quizz_{$langCode}.lang",
            $baseDir . "/panel/quizz_{$langCode}.lang",
            $baseDir . "/../quizz_{$langCode}.lang",
            $baseDir . "/quizz_EN.lang",
            $baseDir . "/quizz_PL.lang"
        ];

        $loaded = false;
        foreach ($candidates as $filePath) {
            if (is_file($filePath)) {
                $jsonContent = @file_get_contents($filePath);
                if ($jsonContent !== false) {
                    $decoded = json_decode($jsonContent, true);
                    if (is_array($decoded)) {
                        self::$dictionary = $decoded;
                        $loaded = true;
                        break;
                    }
                }
            }
        }

        if (!$loaded) {
            self::$dictionary = [];
        }
    }

    /**
     * Translates a given key with optional placeholder parameters.
     * Supports dot-notation, e.g. "quizz.start_quiz_btn" or "common.save".
     */
    public static function translate(string $key, ?array $params = [], ?string $default = null): string
    {
        $params = $params ?? [];
        if (!self::$initialized) {
            self::init();
        }

        $parts = explode('.', $key);
        $value = self::$dictionary;

        foreach ($parts as $part) {
            if (is_array($value) && isset($value[$part])) {
                $value = $value[$part];
            } else {
                $value = null;
                break;
            }
        }

        if ($value === null || !is_string($value)) {
            // Check direct root key
            if (isset(self::$dictionary[$key]) && is_string(self::$dictionary[$key])) {
                $value = self::$dictionary[$key];
            } else {
                $value = $default ?? $key;
            }
        }

        if (is_string($value)) {
            $hasReplaced = false;
            if (!empty($params)) {
                foreach ($params as $paramKey => $paramVal) {
                    $token = '{' . $paramKey . '}';
                    if (str_contains($value, $token)) {
                        $value = str_replace($token, (string)$paramVal, $value);
                        $hasReplaced = true;
                    }
                }
            }
            // Backward-compatibility: if key is common.version_label and version param was provided but not in template
            if (!$hasReplaced && isset($params['version']) && ($key === 'common.version_label' || str_ends_with($key, '.version_label'))) {
                $value = rtrim($value, ':') . ' ' . (string)$params['version'];
            }
            // If template has {version} placeholder but no version param was passed, fallback to app version
            if (str_contains($value, '{version}')) {
                $value = str_replace('{version}', QUIZZ_APP_VERSION, $value);
            }
        }

        return (string)$value;
    }

    /**
     * Renders the HTML language select dropdown for topbars.
     */
    public static function renderLanguageSelector(string $selectId = 'langSelect', string $extraClass = ''): string
    {
        $current = self::getLanguage();
        $classAttr = trim("topbar-lang-select " . $extraClass);

        $html = '<div class="lang-selector-wrap" title="' . htmlspecialchars(self::translate('common.select_language')) . '">';
        $html .= '<select id="' . htmlspecialchars($selectId) . '" class="' . htmlspecialchars($classAttr) . '" onchange="i18nChangeLanguage(this.value)" aria-label="' . htmlspecialchars(self::translate('common.language')) . '">';

        foreach (self::$supportedLanguages as $code => $info) {
            $selected = ($code === $current) ? ' selected' : '';
            $label = "{$info['native']} ({$code})";
            $html .= '<option value="' . htmlspecialchars($code) . '"' . $selected . '>' . htmlspecialchars($label) . '</option>';
        }

        $html .= '</select>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Returns full dictionary for client-side JavaScript.
     */
    public static function getDictionary(): array
    {
        if (!self::$initialized) {
            self::init();
        }
        return self::$dictionary;
    }

    /**
     * Outputs client-side JavaScript initialization script.
     */
    public static function renderClientScript(): string
    {
        $lang = self::getLanguage();
        $appVersion = QUIZZ_APP_VERSION;
        $dictJson = json_encode(
            self::getDictionary(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        return <<<HTML
<script>
window.__APP_VERSION__ = "{$appVersion}";
window.__I18N_LANG__ = "{$lang}";
window.__I18N_DICT__ = {$dictJson};

function i18nChangeLanguage(langCode) {
  if (!langCode) return;
  const valid = ["EN", "PL", "SK", "CS", "DE", "FR", "UA", "RU"];
  const code = langCode.toUpperCase();
  if (!valid.includes(code)) return;

  // Clear any legacy cookie if present
  document.cookie = "quizz_lang=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT; SameSite=Lax";

  const url = new URL(window.location.href);
  url.searchParams.set("lang", code);
  window.location.href = url.toString();
}

// Preserve active language on internal links when navigating
document.addEventListener("DOMContentLoaded", function() {
  const currentLang = window.__I18N_LANG__;
  if (!currentLang) return;
  document.querySelectorAll("a[href]").forEach(function(link) {
    const href = link.getAttribute("href");
    if (!href || href.startsWith("#") || href.startsWith("javascript:") || href.startsWith("mailto:")) return;
    try {
      const url = new URL(href, window.location.href);
      if (url.origin === window.location.origin && !url.searchParams.has("lang")) {
        url.searchParams.set("lang", currentLang);
        link.setAttribute("href", url.pathname + url.search + url.hash);
      }
    } catch (e) {}
  });
});

// Propagate active language to same-origin fetch() API calls
(function() {
  if (typeof window.fetch !== "function") return;
  const origFetch = window.fetch;
  window.fetch = function(input, init) {
    try {
      const lang = window.__I18N_LANG__ || "EN";
      if (typeof input === "string" && !input.startsWith("blob:") && !input.startsWith("data:") && window.location.protocol !== "file:") {
        const u = new URL(input, window.location.href);
        if (u.origin === window.location.origin && !u.searchParams.has("lang")) {
          u.searchParams.set("lang", lang);
          input = u.toString();
        }
      }
      init = init ? Object.assign({}, init) : {};
      const headers = new Headers(init.headers || (typeof Request !== "undefined" && input instanceof Request ? input.headers : undefined));
      if (!headers.has("X-Quizz-Lang")) {
        headers.set("X-Quizz-Lang", lang);
      }
      init.headers = headers;
    } catch (e) {}
    return origFetch.call(this, input, init);
  };
})();

window.I18n = {
  version: "{$appVersion}",
  currentLanguage: "{$lang}",
  dictionary: window.__I18N_DICT__ || {},
  t: function(key, params, defaultVal) {
    if (!key) return "";
    const parts = key.split(".");
    let val = this.dictionary;
    for (let i = 0; i < parts.length; i++) {
      if (val && typeof val === "object" && parts[i] in val) {
        val = val[parts[i]];
      } else {
        val = null;
        break;
      }
    }
    if (val === null || typeof val !== "string") {
      if (this.dictionary && typeof this.dictionary[key] === "string") {
        val = this.dictionary[key];
      } else {
        val = (defaultVal !== undefined) ? defaultVal : key;
      }
    }
    if (typeof val === "string") {
      let replaced = false;
      if (params && typeof params === "object") {
        for (const p in params) {
          const token = "{" + p + "}";
          if (val.indexOf(token) !== -1) {
            val = val.replace(new RegExp("\\\\{" + p + "\\\\}", "g"), params[p]);
            replaced = true;
          }
        }
        if (!replaced && params.version && (key === "common.version_label" || key.endsWith(".version_label"))) {
          val = val.replace(/:$/, "") + " " + params.version;
        }
      }
      if (val.indexOf("{version}") !== -1) {
        val = val.replace(/\{version\}/g, window.__APP_VERSION__ || "{$appVersion}");
      }
    }
    return val;
  }
};
</script>
HTML;
    }
}

// Global translation shorthand function in English
function __t(string $key, ?array $params = [], ?string $default = null): string
{
    return I18nManager::translate($key, $params ?? [], $default);
}
