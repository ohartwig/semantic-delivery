<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Digest;

use Koh\SemanticDelivery\Application\Configuration\DigestConfiguration;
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
}
