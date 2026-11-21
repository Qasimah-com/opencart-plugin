<?php

declare(strict_types=1);

namespace Qasimha\OpenCart\Tests;

use PHPUnit\Framework\TestCase;
use Qasimha\OpenCart\WidgetSnippet;

final class WidgetSnippetTest extends TestCase
{
    public function testAmountUsesTheWidgetsStrictForm(): void
    {
        self::assertSame('1200.00', WidgetSnippet::amount(1200));
        self::assertSame('300.50', WidgetSnippet::amount('300.5'));
        self::assertSame('0.01', WidgetSnippet::amount(0.005));
        self::assertNull(WidgetSnippet::amount(0));
        self::assertNull(WidgetSnippet::amount(-5));
        self::assertNull(WidgetSnippet::amount(1000000000));
        self::assertNull(WidgetSnippet::amount('abc'));
    }

    public function testConfigCarriesOnlyThePublishableKeyLanguageAndCountry(): void
    {
        $snippet = new WidgetSnippet('extension/qasimha/catalog/view/javascript/qasimha-widget.js?v=0.1.0', 'pk_test_abc123', 'ar');

        self::assertSame('<script>window.qasimhaWidgetConfig = {"publicKey":"pk_test_abc123","lang":"ar","country":"SA"};</script>', $snippet->configScript());
        self::assertSame('<script defer src="extension/qasimha/catalog/view/javascript/qasimha-widget.js?v=0.1.0"></script>', $snippet->loaderScript());
    }

    public function testUnknownLanguageFallsBackToArabic(): void
    {
        $snippet = new WidgetSnippet('w.js', 'pk_test_abc123', 'fr');
        self::assertStringContainsString('"lang":"ar"', $snippet->configScript());
    }

    public function testPlacementScriptTriesSelectorsInOrderAndInsertsOnce(): void
    {
        $snippet = new WidgetSnippet('w.js', 'pk_test_abc123', 'en');
        $script = $snippet->placementScript('1200.00', '#content h2 || .price');

        self::assertStringContainsString('var s=["#content h2",".price"]', $script);
        self::assertStringContainsString('w.setAttribute("amount","1200.00")', $script);
        self::assertStringContainsString('qasimha-widget[type=summary]', $script);
        self::assertStringContainsString('insertAdjacentElement("afterend",w)', $script);
    }

    public function testSelectorsCannotBreakOutOfTheScript(): void
    {
        $snippet = new WidgetSnippet('w.js', 'pk_test_abc123', 'en');
        $script = $snippet->placementScript('1.00', '</script><script>alert(1)</script>');

        self::assertStringNotContainsString('</script><script>', $script);
        self::assertStringContainsString('</script>', $script);
    }

    public function testStoredSelectorsAreEntityDecoded(): void
    {
        self::assertSame(['#content &gt; h2', 'div > p'], WidgetSnippet::selectors('#content &amp;gt; h2 || div &gt; p'));
        self::assertSame([], WidgetSnippet::selectors(' || '));
    }

    public function testElementMarkup(): void
    {
        self::assertSame('<qasimha-widget type="card-snippet"></qasimha-widget>', WidgetSnippet::element('card-snippet'));
        self::assertSame('<qasimha-widget type="summary" amount="12.00"></qasimha-widget>', WidgetSnippet::element('summary', '12.00'));
    }

    public function testInjectPutsTheSnippetBeforeTheClosingBody(): void
    {
        self::assertSame('<html><body><p>x</p>SNIP</body></html>', WidgetSnippet::inject('<html><body><p>x</p></body></html>', 'SNIP'));
        self::assertSame('<html><body><p>x</p>SNIP</BODY></html>', WidgetSnippet::inject('<html><body><p>x</p></BODY></html>', 'SNIP'));
        self::assertSame('<p>x</p>SNIP', WidgetSnippet::inject('<p>x</p>', 'SNIP'));
    }

    public function testSummaryHtmlIsTheThreePartsInOrder(): void
    {
        $snippet = new WidgetSnippet('w.js', 'pk_live_xyz', 'en');
        $html = $snippet->summaryHtml('99.00', '.price');
        self::assertMatchesRegularExpression('/^<script>window\.qasimhaWidgetConfig.*<\/script><script defer src="w\.js"><\/script><script>\(function\(\).*<\/script>$/s', $html);
    }
}
