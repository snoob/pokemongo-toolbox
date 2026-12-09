<?php

declare(strict_types=1);

namespace App\Infrastructure\Candy;

use App\Domain\Candy\Port\CatchCandyTable;
use App\Domain\Pokemon\Model\DexNumber;
use App\Infrastructure\Json\JsonPath;
use App\Infrastructure\Json\JsonValue;

final class JsonFileCatchCandyTable implements CatchCandyTable
{
    /** @var array<string, int>|null */
    private ?array $guaranteed = null;

    public function __construct(
        private readonly string $file,
    ) {}

    #[\Override]
    public function guaranteedXlFor(DexNumber $dex): int
    {
        return $this->load()[(string) $dex->value] ?? 0;
    }

    /**
     * @return array<string, int>
     */
    private function load(): array
    {
        if (null !== $this->guaranteed) {
            return $this->guaranteed;
        }

        if (!is_file($this->file)) {
            throw new \RuntimeException(\sprintf(
                'Catch candy file "%s" is missing; run "bin/console app:data:build".',
                $this->file,
            ));
        }

        $source = JsonPath::arrayAt(
            json_decode((string) file_get_contents($this->file), true, flags: \JSON_THROW_ON_ERROR),
            'guaranteedXlByDex',
        );
        $guaranteed = [];

        foreach (array_map(JsonValue::asInt(...), $source ?? []) as $dex => $xl) {
            if (null === $xl) {
                continue;
            }

            $guaranteed[(string) $dex] = $xl;
        }

        return $this->guaranteed = $guaranteed;
    }
}
