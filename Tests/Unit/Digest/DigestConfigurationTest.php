<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Digest;

use Koh\SemanticDelivery\Application\Configuration\DigestConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class DigestConfigurationTest extends TestCase
{
    #[Test]
    public function theSetDefaultsLeaveTheDigestOffAndIncomplete(): void
    {
        $settings = Yaml::parseFile(__DIR__ . '/../../../Configuration/Sets/SemanticDelivery/settings.yaml');
        $configuration = DigestConfiguration::fromSettings($settings['semanticDelivery']['digest']);

        self::assertFalse($configuration->enabled);
        self::assertSame(5, $configuration->weekday);
        self::assertSame(7, $configuration->lookbackDays);
        self::assertSame(10, $configuration->maxItems);
        self::assertNotSame([], $configuration->problems());
    }

    #[Test]
    public function everyDefaultHasADefinitionAndViceVersa(): void
    {
        $directory = __DIR__ . '/../../../Configuration/Sets/SemanticDelivery';
        $definitions = array_filter(
            array_keys(Yaml::parseFile($directory . '/settings.definitions.yaml')['settings']),
            static fn(string $key): bool => str_starts_with($key, 'semanticDelivery.digest.'),
        );
        $defaults = [];
        $walk = static function (array $tree, string $prefix) use (&$walk, &$defaults): void {
            foreach ($tree as $key => $value) {
                \is_array($value) ? $walk($value, $prefix . $key . '.') : $defaults[] = $prefix . $key;
            }
        };
        $walk(Yaml::parseFile($directory . '/settings.yaml')['semanticDelivery']['digest'], 'semanticDelivery.digest.');

        sort($definitions);
        sort($defaults);
        self::assertSame($definitions, $defaults);
    }

    #[Test]
    public function aCompleteConfigurationIsParsed(): void
    {
        $configuration = DigestConfiguration::fromSettings([
            'enabled' => true,
            'weekday' => '5',
            'lookbackDays' => 14,
            'maxItems' => 3,
            'parentPageIds' => '2108, x, 0, 2108, 7',
            'lists' => '0:1, 1 : 2, bogus, 3:0',
            'subject' => 'Woche {week}',
            'subjectEn' => 'Week {week}',
            'senderIdentity' => 'Example, Street 1, City',
            'imprintPageUid' => 48,
            'privacyPageUid' => '49',
            'listmonk' => ['baseUrl' => 'http://listmonk.svc:9000/', 'apiUser' => 'digest', 'templateId' => 100],
        ]);

        self::assertTrue($configuration->enabled);
        self::assertSame(14, $configuration->lookbackDays);
        self::assertSame(3, $configuration->maxItems);
        self::assertSame([2108, 7], $configuration->parentPageIds);
        self::assertSame([0 => 1, 1 => 2], $configuration->listIds);
        self::assertSame('http://listmonk.svc:9000', $configuration->baseUrl);
        self::assertSame(100, $configuration->templateId);
        self::assertSame(49, $configuration->privacyPageUid);
        self::assertSame('Woche {week}', $configuration->subjectPatternFor('de', true));
        self::assertSame('Week {week}', $configuration->subjectPatternFor('en', false));
        self::assertSame('', $configuration->subjectPatternFor('fr', false), 'another language falls back to its built-in copy, not to the German pattern');
        self::assertSame([], $configuration->problems());
    }

    #[Test]
    public function outOfRangeNumbersFallBackToTheDefaults(): void
    {
        $configuration = DigestConfiguration::fromSettings(['weekday' => 8, 'lookbackDays' => 0, 'maxItems' => 'many']);

        self::assertSame(5, $configuration->weekday);
        self::assertSame(7, $configuration->lookbackDays);
        self::assertSame(10, $configuration->maxItems);
    }

    #[Test]
    public function theProblemsNameEveryMissingPiece(): void
    {
        $problems = implode("\n", DigestConfiguration::fromSettings(['listmonk' => ['baseUrl' => 'ftp://x']])->problems());

        foreach (['baseUrl', 'apiUser', 'templateId', 'lists', 'senderIdentity', 'imprintPageUid', 'privacyPageUid'] as $key) {
            self::assertStringContainsString($key, $problems);
        }
    }

    #[Test]
    public function theConstructorDefaultsAreTheSafeOnes(): void
    {
        $configuration = new DigestConfiguration();

        self::assertFalse($configuration->enabled);
        self::assertSame(0, $configuration->imprintPageUid);
        self::assertSame(0, $configuration->privacyPageUid);
        self::assertSame(0, $configuration->templateId);
        self::assertSame([], $configuration->listIds);
        self::assertFalse(DigestConfiguration::fromSettings([])->enabled);
    }

    /**
     * @return array<string, array{string, int|string, int}>
     */
    public static function ranges(): array
    {
        return [
            'weekday 1' => ['weekday', 1, 1],
            'weekday 7' => ['weekday', 7, 7],
            'weekday 0' => ['weekday', 0, 5],
            'weekday 8' => ['weekday', 8, 5],
            'lookback 1' => ['lookbackDays', 1, 1],
            'lookback 366' => ['lookbackDays', 366, 366],
            'lookback 367' => ['lookbackDays', 367, 7],
            'max 1' => ['maxItems', 1, 1],
            'max 100' => ['maxItems', 100, 100],
            'max 101' => ['maxItems', 101, 10],
            'max 0' => ['maxItems', 0, 10],
            'numeric string' => ['maxItems', '4', 4],
        ];
    }

    #[Test]
    #[DataProvider('ranges')]
    public function numbersOutsideTheirRangeFallBackToTheDefault(string $key, int|string $value, int $expected): void
    {
        self::assertSame($expected, DigestConfiguration::fromSettings([$key => $value])->{$key});
    }

    #[Test]
    public function pageUidsAndTemplateIdBelowOneAreUnset(): void
    {
        $configuration = DigestConfiguration::fromSettings(['imprintPageUid' => -3, 'privacyPageUid' => 'x', 'listmonk' => ['templateId' => -1]]);

        self::assertSame(0, $configuration->imprintPageUid);
        self::assertSame(0, $configuration->privacyPageUid);
        self::assertSame(0, $configuration->templateId);
        self::assertSame(1, DigestConfiguration::fromSettings(['imprintPageUid' => 1])->imprintPageUid);
    }

    #[Test]
    public function onlySubjectKeysWithATwoLetterSuffixArePerLanguage(): void
    {
        $configuration = DigestConfiguration::fromSettings([
            'nested' => ['subject' => 'ignored'],
            7 => 'ignored',
            'subject' => '  Woche {week}  ',
            'subjectFr' => ' Semaine {week} ',
            'xsubjectEn' => 'wrong',
            'subjectEnglish' => 'wrong',
            'subjectNl' => '   ',
        ]);

        self::assertSame(['' => 'Woche {week}', 'fr' => 'Semaine {week}'], $configuration->subjectPatterns);
        self::assertSame('Semaine {week}', $configuration->subjectPatternFor('FR', false));
        self::assertSame('Woche {week}', $configuration->subjectPatternFor('fr', true), 'the default language ignores the suffixed keys');
    }

    #[Test]
    public function aListMappingToZeroIsLeftOutAndUidsAreDeduplicated(): void
    {
        $configuration = DigestConfiguration::fromSettings(['lists' => '0:0, 2:5', 'parentPageIds' => ' 3 ,3, -1, 4a']);

        self::assertSame([2 => 5], $configuration->listIds);
        self::assertSame([3], $configuration->parentPageIds);
    }

    #[Test]
    public function aBaseUrlNeedsAHost(): void
    {
        self::assertContains(
            'semanticDelivery.digest.listmonk.baseUrl must be an http(s) URL',
            DigestConfiguration::fromSettings(['listmonk' => ['baseUrl' => 'http://']])->problems(),
        );
        self::assertNotContains(
            'semanticDelivery.digest.listmonk.baseUrl must be an http(s) URL',
            DigestConfiguration::fromSettings(['listmonk' => ['baseUrl' => 'HTTPS://listmonk:9000']])->problems(),
        );
    }
}
