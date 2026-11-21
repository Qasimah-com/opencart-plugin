<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

/**
 * The markup that puts `<qasimha-widget>` on a storefront page: the public config, the bundled
 * script, and a small placement script that inserts the element after the first node matching
 * the merchant's selector list ("a || b || c", tried in order).
 */
final class WidgetSnippet
{
    private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
    private const AMOUNT_PATTERN = '/^\d{1,9}(\.\d{1,2})?$/';

    public function __construct(
        private readonly string $scriptUrl,
        private readonly string $publishableKey,
        private readonly string $language = 'ar',
    ) {
    }

    public function configScript(): string
    {
        $config = [
            'publicKey' => $this->publishableKey,
            'lang' => $this->language === 'en' ? 'en' : 'ar',
            'country' => 'SA',
        ];

        return '<script>window.qasimhaWidgetConfig = ' . json_encode($config, self::JSON_FLAGS) . ';</script>';
    }

    public function loaderScript(): string
    {
        $src = htmlspecialchars($this->scriptUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return '<script defer src="' . $src . '"></script>';
    }

    /** The element itself, for templates that place it directly. */
    public static function element(string $type, ?string $amount = null): string
    {
        $html = '<qasimha-widget type="' . htmlspecialchars($type, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
        if ($amount !== null) {
            $html .= ' amount="' . $amount . '"';
        }

        return $html . '></qasimha-widget>';
    }

    public function placementScript(string $amount, string $selectors): string
    {
        $list = json_encode(self::selectors($selectors), self::JSON_FLAGS);
        $value = json_encode($amount, self::JSON_FLAGS);

        return '<script>(function(){var s=' . $list . ',a=null,i;'
            . 'for(i=0;i<s.length&&!a;i++){try{a=document.querySelector(s[i]);}catch(e){a=null;}}'
            . 'if(!a||document.querySelector("qasimha-widget[type=summary]"))return;'
            . 'var w=document.createElement("qasimha-widget");w.setAttribute("type","summary");'
            . 'w.setAttribute("amount",' . $value . ');a.insertAdjacentElement("afterend",w);})();</script>';
    }

    public function summaryHtml(string $amount, string $selectors): string
    {
        return $this->configScript() . $this->loaderScript() . $this->placementScript($amount, $selectors);
    }

    /** Inserts the snippet before `</body>`, or appends it when the page has no closing body tag. */
    public static function inject(string $page, string $snippet): string
    {
        $position = strripos($page, '</body>');
        if ($position === false) {
            return $page . $snippet;
        }

        return substr($page, 0, $position) . $snippet . substr($page, $position);
    }

    /** The widget's strict amount form, or null when the number cannot be shown. */
    public static function amount(float|int|string $amount): ?string
    {
        if (!is_numeric($amount)) {
            return null;
        }
        $formatted = number_format((float) $amount, 2, '.', '');
        if ((float) $formatted <= 0 || preg_match(self::AMOUNT_PATTERN, $formatted) !== 1) {
            return null;
        }

        return $formatted;
    }

    /** @return list<string> */
    public static function selectors(string $selectors): array
    {
        $decoded = html_entity_decode($selectors, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $list = [];
        foreach (explode('||', $decoded) as $selector) {
            $selector = trim($selector);
            if ($selector !== '') {
                $list[] = $selector;
            }
        }

        return $list;
    }
}
