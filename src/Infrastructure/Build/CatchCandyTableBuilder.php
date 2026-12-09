<?php

declare(strict_types=1);

namespace App\Infrastructure\Build;

use App\Infrastructure\Json\JsonPath;
use App\Infrastructure\Json\JsonValue;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class CatchCandyTableBuilder
{
    private const string GAME_MASTER_URL = 'https://raw.githubusercontent.com/PokeMiners/game_masters/master/latest/latest.json';

    public function __construct(
        private HttpClientInterface $http,
    ) {}

    /**
     * @return array{generatedAt: string, guaranteedXlByDex: array<string, int>}
     */
    public function build(): array
    {
        $guaranteed = [];

        foreach (JsonValue::asArrayList($this->http->request('GET', self::GAME_MASTER_URL)->toArray()) as $template) {
            $matches = [];
            $id = JsonValue::asString($template['templateId'] ?? null) ?? '';

            if (1 !== preg_match('#^V(\d{4})_POKEMON_#', $id, $matches)) {
                continue;
            }

            $encounter = JsonPath::arrayAt(
                JsonPath::arrayAt(JsonPath::arrayAt($template, 'data'), 'pokemonSettings'),
                'encounter',
            );
            $xl = JsonValue::asInt($encounter['bonusXlCandyCaptureReward'] ?? null) ?? 0;
            $dex = (string) (int) ($matches[1] ?? '0');

            if ($xl > 0) {
                $guaranteed[$dex] = max($guaranteed[$dex] ?? 0, $xl);
            }
        }

        if ([] === $guaranteed) {
            throw new \RuntimeException('The game master no longer carries the Candy XL a catch guarantees.');
        }

        ksort($guaranteed, \SORT_NUMERIC);

        return ['generatedAt' => date(\DATE_ATOM), 'guaranteedXlByDex' => $guaranteed];
    }
}
