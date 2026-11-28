<?php

namespace App\Database;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\PostgresGrammar as BaseGrammar;

/**
 * Searches ignore diacritics: "stefan" also finds "Ștefan".
 *
 * Applies to ILIKE and to LIKE on an already lowercased expression (the form
 * Filament builds for table, select and global search). A plain LIKE is left
 * alone, so codes, slugs and prefix lookups keep their indexes.
 * Can be switched off with DB_SEARCH_UNACCENT=false.
 */
class PostgresGrammar extends BaseGrammar
{
    protected function whereBasic(Builder $query, $where)
    {
        if ($this->foldsDiacritics($where)) {
            return sprintf(
                'unaccent(%s::text) %s unaccent(%s)',
                $this->wrap($where['column']),
                $where['operator'],
                $this->parameter($where['value'])
            );
        }

        return parent::whereBasic($query, $where);
    }

    protected function foldsDiacritics(array $where): bool
    {
        $operator = strtolower((string) $where['operator']);
        if (! in_array($operator, ['like', 'ilike', 'not like', 'not ilike'], true)) {
            return false;
        }

        if (! config('database.search_unaccent', true)) {
            return false;
        }

        if (str_contains($operator, 'ilike')) {
            return true;
        }

        return $where['column'] instanceof Expression
            && str_starts_with(strtolower((string) $this->getValue($where['column'])), 'lower(');
    }
}
