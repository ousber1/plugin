<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Formatage français : montants, nombres, dates, montant en lettres (factures). */
final class HelpersTest extends TestCase
{
    public function testMoneyFormat(): void
    {
        $this->assertSame('1 234,50 DH', money(1234.5));
        $this->assertSame('-12,00 DH', money(-12));
        $this->assertSame('0,00', money(0, false));
        $this->assertSame('1 000 000,00 DH', money('1000000'));
    }

    public function testNumberFormat(): void
    {
        $this->assertSame('1 234,57', number_fr(1234.567));
        $this->assertSame('3', number_fr(3, 0));
    }

    public function testDates(): void
    {
        $this->assertSame('10/12/2026', format_date('2026-12-10'));
        $this->assertSame('10/12/2026 14:05', format_date('2026-12-10 14:05:00', true));
    }

    public function testNumberToWords(): void
    {
        $cases = [0 => 'zéro', 21 => 'vingt et un', 71 => 'soixante et onze', 80 => 'quatre-vingts', 81 => 'quatre-vingt-un',
            91 => 'quatre-vingt-onze', 100 => 'cent', 180 => 'cent quatre-vingts', 200 => 'deux cents', 201 => 'deux cent un',
            1000 => 'mille', 2000 => 'deux mille', 80000 => 'quatre-vingt mille', 1000000 => 'un million', 2000000 => 'deux millions',
            1234567 => 'un million deux cent trente-quatre mille cinq cent soixante-sept'];
        foreach ($cases as $n => $words) {
            $this->assertSame($words, number_to_words_fr($n), (string) $n);
        }
    }

    public function testAmountInWords(): void
    {
        $this->assertSame('Mille deux cent cinquante dirhams et cinquante centimes', amount_in_words(1250.5));
        $this->assertSame('Un dirham', amount_in_words(1));
        $this->assertSame('Deux dirhams et un centime', amount_in_words(2.01));
        $this->assertSame('Zéro dirham et quatre-vingt-dix-neuf centimes', amount_in_words(0.99));
    }

    public function testHtmlEscaping(): void
    {
        $this->assertSame('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;', e("<script>alert('x')</script>"));
        $this->assertSame('', e(null));
    }
}
