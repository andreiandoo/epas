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
 * Emails, codes, ids and terms without letters skip unaccent(): it costs a
 * function call per row and can't change the result there.
 * Can be switched off with DB_SEARCH_UNACCENT=false.
 */
class PostgresGrammar extends BaseGrammar
{
    /** Columns that never hold diacritics. */
    private const PLAIN_COLUMN = '/(^|_)(id|uuid|email|code|barcode|number|slug|phone|token|reference|iban|cui|cnp|sku|serial)$/';

    protected function whereBasic(Builder $query, $where)
    {
        if ($this->isTextSearch($where)) {
            $column = $this->wrap($where['column']);
            $value = $this->parameter($where['value']);

            if ($this->needsUnaccent($where)) {
                return sprintf('unaccent(%s::text) %s unaccent(%s)', $column, $where['operator'], $value);
            }

            // "ștefan" typed in an email search still finds stefan@...; one call per query.
            if (is_string($where['value']) && preg_match('/[^\x00-\x7F]/', $where['value'])) {
                return sprintf('%s::text %s unaccent(%s)', $column, $where['operator'], $value);
            }
        }

        // Laravel already casts LIKE columns to ::text on PostgreSQL.
        return parent::whereBasic($query, $where);
    }

    protected function isTextSearch(array $where): bool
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

    protected function needsUnaccent(array $where): bool
    {
        $value = $where['value'];
        if ($value instanceof Expression || ! is_scalar($value) || ! preg_match('/\p{L}/u', (string) $value)) {
            return false;
        }

        $name = $this->columnName($where['column']);

        return $name === null || ! preg_match(self::PLAIN_COLUMN, $name);
    }

    /** Last segment of the column: "orders.customer_email" and meta->buyer->email give the field name. */
    protected function columnName($column): ?string
    {
        if ($column instanceof Expression) {
            $sql = strtolower((string) $this->getValue($column));
            // lower("tickets"."code"::text) -> code; anything more complex stays unaccented
            if (! preg_match('/^lower\(\s*((?:"?\w+"?\.)*"?(\w+)"?)(?:::text)?\s*\)$/', $sql, $m)) {
                return null;
            }

            return $m[2];
        }

        $parts = preg_split('/->|\./', strtolower((string) $column));

        return trim((string) end($parts), "\"'` >");
    }
}
