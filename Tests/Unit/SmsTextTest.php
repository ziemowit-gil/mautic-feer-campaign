<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Tests\Unit;

use MauticPlugin\FeerCampaignBundle\Service\SmsText;
use MauticPlugin\FeerCampaignBundle\Service\SzoApiClient;
use PHPUnit\Framework\TestCase;

final class SmsTextTest extends TestCase
{
    /**
     * @dataProvider phones
     */
    public function testNormalizePhone(?string $raw, ?string $expected): void
    {
        self::assertSame($expected, SmsText::normalizePhone($raw));
    }

    /**
     * @return iterable<string, array{0: ?string, 1: ?string}>
     */
    public static function phones(): iterable
    {
        yield 'spacje' => ['500 600 700', '+48500600700'];
        yield 'myślniki i nawiasy' => ['(500)-600-700', '+48500600700'];
        yield '48 bez plusa' => ['48500600700', '+48500600700'];
        yield '0048' => ['0048 500 600 700', '+48500600700'];
        yield 'zagraniczny' => ['+44 20 7946 0958', '+442079460958'];
        yield 'za krótki' => ['12345', null];
        yield 'litery' => ['tel. 500', null];
        yield 'pusty' => ['', null];
        yield 'null' => [null, null];
    }

    public function testStripPolishDiacritics(): void
    {
        self::assertSame('Zazolc gesla jazn ZAZOLC GESLA JAZN', SmsText::stripPolishDiacritics('Zażółć gęślą jaźń ZAŻÓŁĆ GĘŚLĄ JAŹŃ'));
    }

    public function testMeasure(): void
    {
        self::assertSame(['length' => 160, 'unicode' => false, 'limit' => 160, 'parts' => 1], SmsText::measure(str_repeat('a', 160)));
        self::assertSame(2, SmsText::measure(str_repeat('a', 161))['parts']);
        self::assertSame(['length' => 3, 'unicode' => true, 'limit' => 70, 'parts' => 1], SmsText::measure('źle'));
        self::assertSame(2, SmsText::measure(str_repeat('ż', 71))['parts']);
        self::assertSame(2, SmsText::measure('€')['length']);
    }

    public function testSignature(): void
    {
        self::assertSame(hash_hmac('sha256', '{"a":1}', 'tajne'), SzoApiClient::sign('{"a":1}', 'tajne'));
    }
}
