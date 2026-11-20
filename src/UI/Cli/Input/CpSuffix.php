<?php

declare(strict_types=1);

namespace App\UI\Cli\Input;

use App\Domain\Pvp\Model\Cp;

/**
 * Reads the CP written after the IVs it checks, "1/x/14@1478": a CP belongs to one
 * Pokémon, so it travels with its spread rather than in an option shared by them all.
 * The same notation serves every command that reads IVs, a rank included ("6@815").
 * A "cp" before the number is accepted ("6@cp815"), as the game prints it.
 */
final readonly class CpSuffix
{
    public const string SEPARATOR = '@';

    /**
     * The IVs or rank as typed, and the CP after them if any.
     *
     * @return array{string, ?Cp}
     */
    public static function split(string $value): array
    {
        $at = strpos($value, self::SEPARATOR);

        if (false === $at) {
            return [$value, null];
        }

        $ivs = trim(substr($value, 0, $at));

        if ('' === $ivs) {
            throw new \InvalidArgumentException(\sprintf('A CP checks IVs: type them before it, e.g. 1/x/14@%s.', substr(
                $value,
                $at + 1,
            )));
        }

        return [$ivs, self::parse(substr($value, $at + 1))];
    }

    public static function parse(string $value): Cp
    {
        $number = trim($value);
        $number = str_starts_with(strtolower($number), 'cp') ? substr($number, 2) : $number;

        if (1 !== preg_match('/^\d{1,5}$/', $number) || (int) $number < Cp::FLOOR) {
            throw new \InvalidArgumentException(\sprintf(
                'Cannot read a CP from "%s"; expected a number of at least %d after "@" or "@cp".',
                $value,
                Cp::FLOOR,
            ));
        }

        return new Cp((int) $number);
    }
}
