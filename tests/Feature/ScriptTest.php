<?php

namespace EduLazaro\Lararex\Tests\Feature;

use EduLazaro\Lararex\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;

class ScriptTest extends TestCase
{
    public function test_it_asks_before_keeping_anything(): void
    {
        config(['lararex.policy_url' => '/cookies']);
        $html = Blade::render('<x-lararex-script />');

        $this->assertStringContainsString('src="https://affiliaterex.com/arex.js"', $html);
        $this->assertStringContainsString('data-consent="required"', $html);
        $this->assertStringContainsString('hidden>', $html);
        $this->assertStringContainsString('href="'.url('cookies').'"', $html);
        $this->assertStringContainsString('An affiliate brought you here', $html);
    }

    public function test_a_page_can_bring_its_own_policy(): void
    {
        config(['lararex.policy_url' => '/cookies']);
        $html = Blade::render('<x-lararex-script :policy="$policy" />', ['policy' => 'https://shop.test/es/cookies']);

        $this->assertStringContainsString('href="https://shop.test/es/cookies"', $html);
        $this->assertStringNotContainsString('policy=', $html);
    }

    public function test_consent_by_the_sites_own_banner_or_none(): void
    {
        config(['lararex.consent' => 'required']);
        $html = Blade::render('<x-lararex-script />');
        $this->assertStringContainsString('data-consent="required"', $html);
        $this->assertStringNotContainsString('lararex-notice', $html);

        config(['lararex.consent' => 'none']);
        $html = Blade::render('<x-lararex-script />');
        $this->assertStringNotContainsString('data-consent', $html);

        config(['lararex.consent' => 'nome']);
        $this->assertStringContainsString('lararex-notice', Blade::render('<x-lararex-script />'), 'A typo has to ask.');
    }

    public function test_nothing_is_printed_without_a_program(): void
    {
        config(['lararex.program' => '']);
        $this->assertSame('', trim(Blade::render('<x-lararex-script />')));
    }

    public function test_a_nonce_reaches_every_tag(): void
    {
        $this->assertSame(3, substr_count(Blade::render('<x-lararex-script nonce="abc" />'), 'nonce="abc"'));
    }

    /** @return list<array{0: string}> */
    public static function languages(): array
    {
        return [['es'], ['ca'], ['pt']];
    }

    #[DataProvider('languages')]
    public function test_every_language_has_every_text(string $language): void
    {
        $texts = require __DIR__."/../../resources/lang/{$language}/lararex.php";
        $english = require __DIR__.'/../../resources/lang/en/lararex.php';

        $this->assertSame(array_keys($english), array_keys($texts));
        app()->setLocale($language);
        $this->assertStringContainsString(e($texts['message']), Blade::render('<x-lararex-script />'));
    }
}
