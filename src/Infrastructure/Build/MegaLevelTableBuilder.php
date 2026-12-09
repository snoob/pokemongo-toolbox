<?php

declare(strict_types=1);

namespace App\Infrastructure\Build;

use App\Infrastructure\Json\JsonPath;
use App\Infrastructure\Json\JsonValue;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Build-time only: what each Mega Level changes, and how far each species can climb.
 *
 * The last level's `selfCpBoostAdditionalLevel` is not read: it never reaches a battle,
 * the game scaling a mega down to the cap of a Mega Edition and leaving the boost out of
 * Master League. The levels shorten the cooldown and hand out extra candy.
 */
final readonly class MegaLevelTableBuilder
{
    private const string GAME_MASTER_URL = 'https://raw.githubusercontent.com/PokeMiners/game_masters/master/latest/latest.json';

    /**
     * Multiplier applied to the base power of the mega-exclusive Charged Attack, by
     * Mega Level (Base / High / Max / Super Max).
     *
     * This one is NOT in the game master — the exhaustive key list of
     * MEGA_EVOLUTION_LEVEL_* holds no power multiplier. It comes from the community
     * (pokemongo.fandom.com/wiki/Mega_Evolution, citing a Silph Road analysis), so it is
     * the one figure here that no upstream file can confirm. Kept beside the generated
     * values so the runtime reads a single file, with its provenance stated.
     */
    private const array MOVE_POWER_MULTIPLIERS = ['1' => 1.0, '2' => 1.1, '3' => 1.2, '4' => 1.3];

    public function __construct(
        private HttpClientInterface $http,
        private MegaLevelTemplateId $templates,
    ) {}

    /**
     * @return array{generatedAt: string, cooldownDays: array<array-key, int>, extraCandy: array<array-key, int>, extraCandyXlChance: array<array-key, float>, movePowerMultipliers: array<array-key, float>, maxLevelByDex: array<array-key, int>}
     */
    public function build(): array
    {
        $cooldown = [];
        $candy = [];
        $candyXl = [];
        $maxByDex = [];

        foreach ($this->levelTemplates() as $id => $template) {
            $level = $this->templates->levelOf($id);
            $settings = JsonPath::arrayAt($template['data'] ?? $template, 'megaEvoLevelSettings');
            $cooldown[(string) $level] = $this->cooldownDaysIn($settings);
            $effects = JsonPath::arrayAt($settings, 'effects');
            $candy[(string) $level] = JsonValue::asInt($effects['sameTypeExtraCatchCandy'] ?? null) ?? 0;
            $candyXl[(string) $level] = JsonValue::asFloat($effects['sameTypeExtraCatchCandyXlChance'] ?? null);
            $dex = $this->templates->dexOf($id);

            if (null !== $dex) {
                $maxByDex[(string) $dex] = max($maxByDex[(string) $dex] ?? 0, $level);
            }
        }

        ksort($cooldown);
        ksort($candy);
        ksort($candyXl);
        ksort($maxByDex);

        return [
            'generatedAt' => date(\DATE_ATOM),
            'cooldownDays' => $cooldown,
            'extraCandy' => $candy,
            'extraCandyXlChance' => $candyXl,
            'movePowerMultipliers' => self::MOVE_POWER_MULTIPLIERS,
            'maxLevelByDex' => $maxByDex,
        ];
    }

    /**
     * @param array<array-key, mixed>|null $settings
     */
    private function cooldownDaysIn(?array $settings): int
    {
        $ms = JsonValue::asFloat(JsonPath::arrayAt($settings, 'cooldown')['durationMs'] ?? null);

        return (int) ($ms / 86_400_000);
    }

    /**
     * @return iterable<string, array<array-key, mixed>>
     */
    private function levelTemplates(): iterable
    {
        foreach (JsonValue::asArrayList($this->http->request('GET', self::GAME_MASTER_URL)->toArray()) as $template) {
            $id = JsonValue::asString($template['templateId'] ?? null);

            if (null !== $id && str_starts_with($id, MegaLevelTemplateId::PREFIX)) {
                yield $id => $template;
            }
        }
    }
}
