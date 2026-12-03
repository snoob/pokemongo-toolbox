<?php

declare(strict_types=1);

namespace App\Application\Inventory;

/**
 * Where a kept Pokémon stands on the line of the one being added: the same form, a form
 * that can become it, or one it can become.
 */
enum Kinship
{
    /** The same form. */
    case Same;

    /** The kept form can become the added one: Dratini kept, Dragonair added. */
    case Below;

    /** The added form can become the kept one: Dragonite kept, Dratini added. */
    case Above;
}
