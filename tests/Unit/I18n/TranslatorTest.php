<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\I18n;

use Cenx\I18n\Translator;
use PHPUnit\Framework\TestCase;

final class TranslatorTest extends TestCase
{
    private Translator $translator;

    protected function setUp(): void
    {
        $this->translator = new Translator(dirname(__DIR__, 3) . '/lang');
    }

    protected function tearDown(): void
    {
        Translator::setCurrent(null);
    }

    public function testGermanIsTheSourceLanguage(): void
    {
        self::assertSame('de', $this->translator->locale());
        self::assertSame('Nebenstellen', $this->translator->translate('Nebenstellen'));
        self::assertSame('Nebenstelle 100', $this->translator->translate('Nebenstelle {number}', ['number' => 100]));
    }

    public function testTranslatesWithPlaceholders(): void
    {
        $this->translator->setLocale('en');
        self::assertSame('Extensions', $this->translator->translate('Nebenstellen'));
        self::assertSame('Extension 100', $this->translator->translate('Nebenstelle {number}', ['number' => 100]));
    }

    public function testMissingTranslationFallsBackToGerman(): void
    {
        $this->translator->setLocale('en');
        self::assertSame('Gibt es nicht {x}', $this->translator->translate('Gibt es nicht {x}'));
    }

    public function testUnknownLocaleFallsBackToGerman(): void
    {
        $this->translator->setLocale('xx');
        self::assertSame('de', $this->translator->locale());
        $this->translator->setLocale('../en');
        self::assertSame('de', $this->translator->locale());
    }

    public function testListsLanguagesWithGermanFirst(): void
    {
        $available = $this->translator->available();
        self::assertSame('de', array_key_first($available));
        self::assertSame('English', $available['en']);
    }

    public function testNegotiatesAcceptLanguage(): void
    {
        self::assertSame('en', $this->translator->negotiate('en-GB,en;q=0.9'));
        self::assertSame('de', $this->translator->negotiate('fr-FR,fr;q=0.9,de;q=0.8,en;q=0.7'));
        self::assertSame('en', $this->translator->negotiate('de;q=0.4,en;q=0.8'));
        self::assertNull($this->translator->negotiate('fr,it'));
        self::assertNull($this->translator->negotiate(''));
    }

    public function testHelperUsesCurrentTranslator(): void
    {
        self::assertSame('Weiter', t('Weiter'));
        Translator::setCurrent($this->translator);
        $this->translator->setLocale('en');
        self::assertSame('Continue', t('Weiter'));
    }
}
