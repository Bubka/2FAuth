<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Test;
use Tests\FeatureTestCase;

/**
 * TranslationFallbackTest test class
 */
#[CoversMethod(AppServiceProvider::class, 'boot')]
class TranslationFallbackTest extends FeatureTestCase
{
    private const KEY_ONLY_IN_FALLBACK = 'message.only.in_fallback_locale';

    private const KEY_IN_BOTH = 'message.in.both_locales';

    private const KEY_NOWHERE = 'message.in.no_locale';

    protected function setUp() : void
    {
        parent::setUp();

        app('translator')->setLoaded(['*' => ['*' => [
            'en' => [
                self::KEY_ONLY_IN_FALLBACK => 'English text for :name',
                self::KEY_IN_BOTH          => 'English text',
            ],
            'fr' => [
                self::KEY_IN_BOTH => 'Texte français',
            ],
        ]]]);
        Lang::setLocale('fr');
    }

    #[Test]
    public function test_a_dotted_json_key_missing_from_the_locale_falls_back_to_the_fallback_locale()
    {
        $this->assertSame('English text for John', __(self::KEY_ONLY_IN_FALLBACK, ['name' => 'John']));
    }

    #[Test]
    public function test_a_translated_key_is_not_replaced_by_the_fallback_locale()
    {
        $this->assertSame('Texte français', __(self::KEY_IN_BOTH));
    }

    #[Test]
    public function test_a_key_missing_everywhere_is_returned_as_is()
    {
        $this->assertSame(self::KEY_NOWHERE, __(self::KEY_NOWHERE));

        Lang::setLocale('en');
        $this->assertSame(self::KEY_NOWHERE, __(self::KEY_NOWHERE));
    }

    #[Test]
    public function test_the_fallback_applies_to_an_explicit_locale_too()
    {
        Lang::setLocale('en');

        $this->assertSame('English text for John', __(self::KEY_ONLY_IN_FALLBACK, ['name' => 'John'], 'fr'));
    }
}
