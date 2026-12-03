<?php

namespace App\Support;

use Illuminate\Support\Str;
use Spatie\Activitylog\Contracts\Activity;

/**
 * Marcheaza in istoric activitatile care tin de o cerere de modificari a
 * organizatorului (eveniment live, organizator fara allow_live_edits):
 *  - requested: organizatorul a trimis cererea (cu lista exacta a ce a cerut)
 *  - approved:  un operator a aprobat-o; scrierile facute la aprobare ii apartin
 *               organizatorului ca continut, operatorul doar a aprobat
 *  - rejected:  un operator a respins-o
 *
 * Autorul ramane cel logat (organizatorul la cerere, operatorul la aprobare);
 * modelele apeleaza tag() din tapActivity().
 */
class ChangeRequestActivity
{
    public const REQUESTED = 'requested';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected static ?string $current = null;

    protected static array $context = [];

    public static function run(string $action, array $context, callable $callback): mixed
    {
        [$previousAction, $previousContext] = [static::$current, static::$context];
        static::$current = $action;
        static::$context = $context + ['change_request_id' => (string) Str::uuid()];

        try {
            return $callback();
        } finally {
            static::$current = $previousAction;
            static::$context = $previousContext;
        }
    }

    public static function tag(Activity $activity): void
    {
        if (static::$current === null) {
            return;
        }

        $activity->properties = $activity->properties
            ->merge(static::$context)
            ->put('change_request', static::$current);
    }
}
