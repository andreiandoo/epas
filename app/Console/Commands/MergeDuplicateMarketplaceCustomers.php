<?php

namespace App\Console\Commands;

use App\Models\MarketplaceCustomer;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Clients that are the same person but were saved under emails differing only in
 * capitals or spaces ("Ion@x.ro" / "ion@x.ro"). Login picked one of them at random,
 * so the client did not see the tickets bought on the other.
 *
 * Moves everything onto one account (the one with a password, then the one already in
 * lowercase, then the one that logged in, then more orders, then the oldest) and saves
 * its email in lowercase; keeps the duplicate
 * as a soft-deleted row with a placeholder email, then lowercases the remaining emails.
 *
 * Dry run by default; --apply writes.
 */
class MergeDuplicateMarketplaceCustomers extends Command
{
    protected $signature = 'customers:merge-email-duplicates
        {--marketplace= : only this marketplace client id}
        {--email= : only this email (any case)}
        {--apply : write the changes (otherwise only shows what would happen)}
        {--skip-lowercase : do not lowercase the remaining emails}';

    protected $description = 'Merge marketplace clients whose emails differ only in case/spaces, then lowercase all emails';

    /** Profile fields copied onto the kept account when it has them empty. */
    private const FILL_FIELDS = ['first_name', 'last_name', 'phone', 'birth_date', 'gender', 'address', 'city', 'state', 'postal_code', 'country', 'avatar', 'locale'];

    public function handle(): int
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->error('Runs only on PostgreSQL.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $this->info($apply ? 'APPLY mode' : 'DRY RUN (add --apply to write)');

        $refs = $this->referenceColumns();
        $this->line('Columns that point to a client: ' . count($refs));

        $groups = DB::table('marketplace_customers')
            ->selectRaw('marketplace_client_id, LOWER(TRIM(email)) AS norm, COUNT(*) AS n')
            ->whereNull('deleted_at')
            ->when($this->option('marketplace'), fn ($q, $m) => $q->where('marketplace_client_id', (int) $m))
            ->when($this->option('email'), fn ($q, $e) => $q->whereRaw('LOWER(TRIM(email)) = ?', [MarketplaceCustomer::normalizeEmail($e)]))
            ->groupByRaw('marketplace_client_id, LOWER(TRIM(email))')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        $this->info('Duplicate groups: ' . $groups->count());

        $merged = 0;
        foreach ($groups as $g) {
            $rows = MarketplaceCustomer::where('marketplace_client_id', $g->marketplace_client_id)
                ->whereRaw('LOWER(TRIM(email)) = ?', [$g->norm])
                ->get()
                ->sortBy([
                    // The account with a password wins; between equals, the one already in lowercase.
                    // Either way the kept email is saved in lowercase below.
                    fn ($a, $b) => (int) ! ($a->password || $a->wp_password_hash) <=> (int) ! ($b->password || $b->wp_password_hash),
                    fn ($a, $b) => (int) ($a->email !== $g->norm) <=> (int) ($b->email !== $g->norm),
                    fn ($a, $b) => (int) ! $a->last_login_at <=> (int) ! $b->last_login_at,
                    fn ($a, $b) => (int) $b->total_orders <=> (int) $a->total_orders,
                    fn ($a, $b) => $a->id <=> $b->id,
                ])
                ->values();

            $keeper = $rows->first();
            $this->line('');
            $this->line("[mkt {$g->marketplace_client_id}] {$g->norm}: keep #{$keeper->id} <{$keeper->email}>");

            foreach ($rows->slice(1) as $dupe) {
                try {
                    $moved = $this->mergeOne($keeper, $dupe, $refs, $apply);
                } catch (\Throwable $e) {
                    $this->error("   #{$dupe->id}: not merged, " . $e->getMessage());

                    continue;
                }
                $summary = collect($moved)->map(fn ($n, $k) => "{$k}={$n}")->implode(', ');
                $this->line("   #{$dupe->id} <{$dupe->email}> -> #{$keeper->id}" . ($summary ? "  ({$summary})" : '  (nothing linked)'));
                $merged++;
            }
        }

        $this->info('');
        $this->info(($apply ? 'Merged' : 'Would merge') . ": {$merged} account(s)");

        if (! $this->option('skip-lowercase')) {
            $this->lowercaseRemaining($apply);
        }

        return self::SUCCESS;
    }

    /**
     * @return array<string, int> rows moved per table.column
     */
    private function mergeOne(MarketplaceCustomer $keeper, MarketplaceCustomer $dupe, array $refs, bool $apply): array
    {
        $moved = [];

        $work = function () use ($keeper, $dupe, $refs, $apply, &$moved) {
            // Balance rows are added onto the kept account's row instead of moved,
            // otherwise points would sit on a second row and XP would be dropped.
            if ($apply) {
                $this->addUpBalances($keeper, $dupe);
            }

            foreach ($refs as [$table, $column]) {
                $count = DB::table($table)->where($column, $dupe->id)->count();
                if ($count === 0) {
                    continue;
                }
                $moved["{$table}.{$column}"] = $count;
                if ($apply) {
                    $this->moveRows($table, $column, $dupe->id, $keeper->id);
                }
            }

            $tokens = DB::table('personal_access_tokens')
                ->where('tokenable_type', MarketplaceCustomer::class)
                ->where('tokenable_id', $dupe->id);
            if (($n = $tokens->count()) > 0) {
                $moved['sessions'] = $n;
                if ($apply) {
                    $tokens->update(['tokenable_id' => $keeper->id]);
                }
            }

            if (! $apply) {
                return;
            }

            $fill = [];
            foreach (self::FILL_FIELDS as $f) {
                if (blank($keeper->getRawOriginal($f)) && filled($dupe->getRawOriginal($f))) {
                    $fill[$f] = $dupe->getRawOriginal($f);
                }
            }
            if (! $keeper->email_verified_at && $dupe->email_verified_at) {
                $fill['email_verified_at'] = $dupe->getRawOriginal('email_verified_at');
            }
            // The kept (lowercase) account may be the guest one: it takes over the login of the other.
            $keeperCanLogIn = $keeper->getRawOriginal('password') || $keeper->getRawOriginal('wp_password_hash');
            $dupeCanLogIn = $dupe->getRawOriginal('password') || $dupe->getRawOriginal('wp_password_hash');
            if (! $keeperCanLogIn && $dupeCanLogIn) {
                foreach (['password', 'wp_password_hash', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'] as $f) {
                    $fill[$f] = $dupe->getRawOriginal($f);
                }
            }
            if ($dupe->last_login_at && (! $keeper->last_login_at || $dupe->last_login_at->gt($keeper->last_login_at))) {
                $fill['last_login_at'] = $dupe->getRawOriginal('last_login_at');
            }
            $fill['email'] = MarketplaceCustomer::normalizeEmail($keeper->email);

            // The duplicate frees its email first, so the keeper can take the lowercase form.
            $settings = (array) ($dupe->settings ?? []);
            $settings['merged_into'] = $keeper->id;
            $settings['merged_email'] = $dupe->email;
            $settings['merged_at'] = now()->toIso8601String();
            DB::table('marketplace_customers')->where('id', $dupe->id)->update([
                'email' => "merged-{$dupe->id}-into-{$keeper->id}@merged.invalid",
                'settings' => json_encode($settings),
                'status' => 'suspended',
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('marketplace_customers')->where('id', $keeper->id)->update($fill + ['updated_at' => now()]);

            $keeper->refresh()->updateStats();

            activity('marketplace')
                ->performedOn($keeper)
                ->withProperties(['merged_customer_id' => $dupe->id, 'merged_email' => $dupe->email, 'moved' => $moved])
                ->log('Client unificat cu duplicatul #' . $dupe->id);
        };

        $apply ? DB::transaction($work) : $work();

        return $moved;
    }

    /** Loyalty points and XP of the duplicate added onto the kept account's rows. */
    private function addUpBalances(MarketplaceCustomer $keeper, MarketplaceCustomer $dupe): void
    {
        foreach (\App\Models\Gamification\CustomerPoints::where('marketplace_customer_id', $dupe->id)->get() as $from) {
            $to = \App\Models\Gamification\CustomerPoints::where('marketplace_customer_id', $keeper->id)
                ->where('marketplace_client_id', $from->marketplace_client_id)
                ->first();
            if (! $to) {
                continue;
            }
            foreach (['total_earned', 'total_spent', 'total_expired', 'current_balance', 'pending_points', 'tier_points', 'referral_count', 'referral_points_earned'] as $f) {
                $to->{$f} = (int) $to->{$f} + (int) $from->{$f};
            }
            foreach (['last_earned_at', 'last_spent_at'] as $f) {
                if ($from->{$f} && (! $to->{$f} || $from->{$f}->gt($to->{$f}))) {
                    $to->{$f} = $from->{$f};
                }
            }
            $to->save();
            $from->delete();
        }

        foreach (\App\Models\Gamification\CustomerExperience::where('marketplace_customer_id', $dupe->id)->get() as $from) {
            $to = \App\Models\Gamification\CustomerExperience::where('marketplace_customer_id', $keeper->id)
                ->where('marketplace_client_id', $from->marketplace_client_id)
                ->first();
            if (! $to) {
                continue;
            }
            foreach (['total_badges_earned', 'events_attended', 'reviews_submitted', 'referrals_converted'] as $f) {
                $to->{$f} = (int) $to->{$f} + (int) $from->{$f};
            }
            if ($from->last_xp_earned_at && (! $to->last_xp_earned_at || $from->last_xp_earned_at->gt($to->last_xp_earned_at))) {
                $to->last_xp_earned_at = $from->last_xp_earned_at;
            }
            // Same level-up walk as CustomerExperience::addXp().
            $xp = (int) $from->total_xp;
            $to->total_xp = (int) $to->total_xp + $xp;
            $to->xp_in_current_level = (int) $to->xp_in_current_level + $xp;
            $config = $to->getConfig();
            while ($to->xp_in_current_level >= $to->xp_to_next_level && $to->current_level < $config->max_level) {
                $to->xp_in_current_level -= $to->xp_to_next_level;
                $to->current_level++;
                $to->xp_to_next_level = $config->getXpRequiredForLevel($to->current_level + 1);
                $to->current_level_group = $config->getLevelGroup($to->current_level)['name'] ?? $to->current_level_group;
            }
            $to->save();
            $from->delete();
        }
    }

    /**
     * Moves the rows in one go; where a unique key already holds the kept client
     * (e.g. the same favourite saved on both accounts) the duplicate row is dropped.
     */
    private function moveRows(string $table, string $column, int $from, int $to): void
    {
        try {
            DB::transaction(fn () => DB::table($table)->where($column, $from)->update([$column => $to]));

            return;
        } catch (QueryException $e) {
            if ($e->getCode() !== '23505') {
                throw $e;
            }
        }

        $ctids = DB::table($table)->where($column, $from)->selectRaw('ctid::text AS c')->pluck('c');
        foreach ($ctids as $ctid) {
            try {
                DB::transaction(fn () => DB::table($table)->whereRaw('ctid = ?::tid', [$ctid])->update([$column => $to]));
            } catch (QueryException $e) {
                if ($e->getCode() !== '23505') {
                    throw $e;
                }
                DB::table($table)->whereRaw('ctid = ?::tid', [$ctid])->delete();
            }
        }
    }

    /**
     * Every column that holds a client id: real foreign keys to marketplace_customers,
     * plus the columns named marketplace_customer_id or known to hold one without a key.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function referenceColumns(): array
    {
        $fk = DB::select("
            SELECT DISTINCT kcu.table_name AS t, kcu.column_name AS c
            FROM information_schema.table_constraints tc
            JOIN information_schema.key_column_usage kcu
              ON kcu.constraint_name = tc.constraint_name AND kcu.table_schema = tc.table_schema
            JOIN information_schema.constraint_column_usage ccu
              ON ccu.constraint_name = tc.constraint_name AND ccu.table_schema = tc.table_schema
            WHERE tc.constraint_type = 'FOREIGN KEY'
              AND tc.table_schema = current_schema()
              AND ccu.table_name = 'marketplace_customers' AND ccu.column_name = 'id'
        ");

        $named = DB::select("
            SELECT c.table_name AS t, c.column_name AS c
            FROM information_schema.columns c
            JOIN information_schema.tables t
              ON t.table_name = c.table_name AND t.table_schema = c.table_schema AND t.table_type = 'BASE TABLE'
            WHERE c.table_schema = current_schema()
              AND (c.column_name = 'marketplace_customer_id'
                   OR (c.table_name = 'tickets' AND c.column_name = 'current_owner_customer_id')
                   OR (c.table_name = 'short_shares' AND c.column_name = 'sharer_customer_id'))
        ");

        $out = [];
        foreach (array_merge($fk, $named) as $r) {
            if ($r->t === 'marketplace_customers' && $r->c === 'id') {
                continue;
            }
            $out["{$r->t}.{$r->c}"] = [$r->t, $r->c];
        }
        ksort($out);

        return array_values($out);
    }

    private function lowercaseRemaining(bool $apply): void
    {
        $rows = DB::table('marketplace_customers')
            ->whereNull('deleted_at')
            ->whereRaw('email <> LOWER(TRIM(email))')
            ->when($this->option('marketplace'), fn ($q, $m) => $q->where('marketplace_client_id', (int) $m))
            ->when($this->option('email'), fn ($q, $e) => $q->whereRaw('LOWER(TRIM(email)) = ?', [MarketplaceCustomer::normalizeEmail($e)]))
            ->select('id', 'marketplace_client_id', 'email')
            ->orderBy('id')
            ->get();

        $done = 0;
        $blocked = [];
        foreach ($rows as $r) {
            $norm = MarketplaceCustomer::normalizeEmail($r->email);
            $holder = DB::table('marketplace_customers')
                ->where('marketplace_client_id', $r->marketplace_client_id)
                ->where('email', $norm)
                ->where('id', '<>', $r->id)
                ->first(['id', 'deleted_at']);
            if ($holder) {
                // In a dry run the duplicates are not merged yet, so they still hold the lowercase form.
                if ($holder->deleted_at || $apply) {
                    $blocked[] = "#{$r->id} <{$r->email}> (" . ($holder->deleted_at ? 'deleted' : 'active') . " #{$holder->id})";
                }

                continue;
            }
            if ($apply) {
                DB::table('marketplace_customers')->where('id', $r->id)->update(['email' => $norm]);
            }
            $done++;
        }

        $this->info(($apply ? 'Lowercased' : 'Would lowercase') . ": {$done} email(s)");
        if ($blocked) {
            $this->warn('Skipped (the lowercase form is already used by another account): ' . count($blocked));
            foreach (array_slice($blocked, 0, 30) as $b) {
                $this->line('   ' . $b);
            }
        }
    }
}
