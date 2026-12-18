<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Mark events as ended when their effective end datetime has passed (every 5 minutes)
Schedule::command('events:mark-ended')
    ->everyFiveMinutes()
    ->timezone('Europe/Bucharest');

// Carduri cadou: livrările programate, reamintirea de expirare, marcarea expirării
Schedule::command('gift-cards:process-scheduled')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Keep the marketplace dashboard warm. The heavy month-commission build is
// ~1,400 queries / ~3s per marketplace; caching it lazily means whichever user
// request hits the expired key eats that cost. Recomputing it in the background
// every 10 minutes (TTL 1200s > interval, so it never lapses between runs) keeps
// every dashboard load fast. withoutOverlapping() guards against a slow run
// stacking on the next tick.
Schedule::command('dashboard:warm')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->timezone('Europe/Bucharest');

// Predicția lunii la finalul zilei de ieri, salvată ca să se poată verifica
// ulterior (linia „Predicție verificare” din dashboard citește de aici).
Schedule::command('marketplace:forecast-snapshot')
    ->dailyAt('00:15')
    ->withoutOverlapping()
    ->timezone('Europe/Bucharest');

// Refresh dynamic contact lists nightly so newsletter targeting stays
// accurate without admins clicking the per-list "Sync" button. Daily
// 03:00 Europe/Bucharest is the off-peak window the rest of the
// nightly maintenance runs in. The command iterates only is_active +
// list_type=dynamic rows and uses syncWithoutDetaching so existing
// subscribers (including manual carry-overs from Option B drift
// preservation) are preserved.
Schedule::command('contact-lists:sync')
    ->dailyAt('03:00')
    ->timezone('Europe/Bucharest');

// Recompute intent landing-page aggregates (cheapest_price_cents, next_session_at,
// has_session_today/_tomorrow/_this_weekend). Hourly is enough — temporal flags
// shift at most once per day at midnight; pricing updates flow through earlier
// on demand if an organizer edits ticket types (a future observer can short-circuit).
Schedule::command('events:refresh-intent-aggregates')
    ->hourly()
    ->timezone('Europe/Bucharest');

// Same pattern for the Activities module. Real-time updates flow through
// ActivityVariantObserver; this scheduled run is a fallback so cheapest_price_cents
// can't drift if a raw DB::update or bulk import bypasses the observer.
// (Activated marketplaces only; the command iterates Activity::query() which is
// empty for marketplaces that haven't enabled the microservice — zero work there.)
Schedule::command('activities:refresh-intent-aggregates')
    ->hourly()
    ->timezone('Europe/Bucharest');

// Hourly quota_sold reconciliation. Same "safety net" pattern as the intent
// aggregators above: application code (OrdersController, PosController,
// InvitationsController, VenueOwnerOrdersController, TenantOrderController)
// increments quota_sold at checkout, and observer-less paths (bulk generate,
// legacy imports, manual DB fixes) can silently skew the counter. This run
// fixes UNDER-count auto (SAFE — active tickets are real rows, raising
// quota_sold to that count only prevents future oversell; can never cause
// one). OVER-count is only REPORTED — RISKY imports are never touched.
// Emails only when there is actually drift, so 24 clean hours a day stay
// silent. Runs at :05 so it doesn't collide with the top-of-hour crons
// above. withoutOverlapping guards against slow runs stacking.
Schedule::command('tickets:audit-quota-sold --notify=nastase.ai@gmail.com')
    ->hourlyAt(5)
    ->withoutOverlapping()
    ->timezone('Europe/Bucharest');

// Demo-urile de template (demo-*.tics.ro): comenzile, clienții și codurile
// folosite de vizitatori se șterg în fiecare noapte. Doar tenanții demo
// (tenant_site_demos + demo_checkout), niciodată tenantul 60 (config).
Schedule::command('demo:reset')
    ->dailyAt('04:15')
    ->withoutOverlapping()
    ->timezone('Europe/Bucharest');

// Expire ticket type sale discounts when sales_end_at passes (every minute)
Schedule::command('ticket-types:expire-sales')
    ->everyMinute()
    ->timezone('Europe/Bucharest');

// Biletele din comenzile TEST- (link de test) se anuleaza dupa 24h.
Schedule::command('tickets:cancel-test-orders')
    ->hourlyAt(23)
    ->withoutOverlapping()
    ->timezone('Europe/Bucharest');

// Expire pending orders that have passed their expires_at time (every 2 minutes)
Schedule::command('orders:expire-pending')
    ->everyTwoMinutes()
    ->withoutOverlapping()
    ->timezone('Europe/Bucharest');

// Marketplace loyalty points: credit the points of orders whose activity has taken place, birthday bonuses, expiry.
// Idempotent; does nothing for marketplaces without automatic rewards switched on.
Schedule::command('loyalty:process')
    ->hourlyAt(17)
    ->withoutOverlapping()
    ->timezone('Europe/Bucharest');

// Daily sweep for expired Ad Tracking service orders. Marks them
// completed and tears down organizer pixel toggles no longer covered by
// another active order. Idempotent and side-effect-free against orders
// that have already expired in a prior run.
Schedule::command('tracking:expire-services')
    ->dailyAt('03:30')
    ->timezone('Europe/Bucharest');

// Schedule automatic invoice generation for tenants
Schedule::command('invoices:generate-tenant')
    ->dailyAt('02:00')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Tenant invoices generated successfully');
    })
    ->onFailure(function () {
        \Log::error('Failed to generate tenant invoices');
    });

// Schedule overdue invoice reminders (daily at 9 AM)
Schedule::command('invoices:send-overdue-reminders')
    ->dailyAt('09:00')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Overdue invoice reminders sent successfully');
    })
    ->onFailure(function () {
        \Log::error('Failed to send overdue invoice reminders');
    });

// Rebuild stale event_seating_layouts.json_geometry snapshots. Detects
// duplicate seat_uid entries (the canary signal that the snapshot has
// drifted from the seating_layouts DB after a row rename / regen) and
// regenerates only those. --stale-only keeps this cheap on every run
// since the check is a small JSON scan, not a DB rebuild.
Schedule::command('seating:refresh-snapshots --stale-only')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->timezone('Europe/Bucharest');

// Eveniment plin / eliberat: golește cache-ul paginii pe AmBilet
Schedule::command('events:bust-full-cache')
    ->everyMinute()
    ->withoutOverlapping();

// seating:release-expired-holds is scheduled once, in the Seating Module section below.

// Release expired activity slot holds (every minute)
// Frees pending_payment activity bookings whose held_until has passed so
// the slot capacity is returned to the available pool for the next shopper.
Schedule::command('activities:release-expired-holds')
    ->everyMinute()
    ->withoutOverlapping()
    ->onSuccess(function () {
        // Silent success - only logs when holds were actually released
    });

// Clean up expired pending marketplace orders (every 2 minutes)
Schedule::command('marketplace:cleanup-expired-orders')
    ->everyTwoMinutes()
    ->withoutOverlapping()
    ->onSuccess(function () {
        // Silent success
    });

// Backstop reconcile for orders stuck in a terminal status (expired /
// cancelled / refunded / failed) that still carry pending|valid tickets —
// i.e. their stock/seat release never ran. The Order::saved observer now
// handles all four in real time, but this catches stragglers where the
// observer didn't fire (direct DB writes, observer exceptions, historical
// rows). Critically it covers 'failed', which the older observer omitted and
// which no other scheduled job swept, so failed-payment reservations used to
// linger and inflate quota_sold indefinitely. Idempotent + floored decrements.
Schedule::command('orders:reconcile-expired')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        // Silent success — the command logs only when it actually fixes rows
    });

// Nightly self-heal for organizer balances. available_balance/pending_balance
// are still maintained incrementally (reserveBalanceForPayout /
// recordPayoutCompleted / returnPendingBalance), and a single missed or
// double-applied call corrupts them permanently — that is how 323 of 326
// organizers ended up drifting by ~5.7M, with organizer 586 showing available
// 94k / pending -39k against a real 30.8k / 33.7k.
//
// This does NOT create, approve or pay anything: it recomputes two columns from
// source data (SalesBreakdownService net + payout sums) via
// MarketplaceOrganizer::recomputeBalances and writes them only where they
// drifted. Worst case it is a no-op. Running it nightly means any future drift
// self-corrects within a day instead of accumulating for months.
Schedule::command('balances:reconcile --fix')
    ->dailyAt('04:30')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->onFailure(function () {
        \Log::error('Nightly organizer balance reconcile (balances:reconcile --fix) failed');
    });

// Daily full database backup (pg_dump custom format) at 03:00. The command
// prunes local dumps older than backup.retention.daily (default 7) days, so
// storage never grows unbounded. Encryption/compression default off (see
// config/backup.php); the -Fc dump is already zlib-compressed. Runs as the
// site user via the scheduler, so storage/backups is writable by it.
// --keep-local: with remote storage on, the newest dump also stays on the server (BACKUP_RETENTION_DAILY decides how many).
Schedule::command('db:backup --verify --keep-local')
    ->dailyAt('03:00')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->onFailure(function () {
        \Log::error('Daily database backup (db:backup) failed');
    });

// Chatul intern nu intră în backup-ul zilnic; mesajele text se salvează separat, săptămânal.
Schedule::command('db:backup-team-chat')
    ->weeklyOn(0, '03:40')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->onFailure(function () {
        \Log::error('Weekly team chat backup (db:backup-team-chat) failed');
    });

// Daily at 04:30: drop rendered invitation PDFs for events that ended more
// than 1 day ago (plus deleted/orphan batches). They are regenerable on
// demand and had grown to 18 GB.
Schedule::command('invitations:prune-pdfs --days=1 --force')
    ->dailyAt('04:30')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->onFailure(function () {
        \Log::error('Invitation PDF prune (invitations:prune-pdfs) failed');
    });

// Schedule invoice status transition from 'new' to 'outstanding' (daily at 1 AM)
Schedule::command('invoices:transition-new --grace-days=3')
    ->dailyAt('01:00')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Invoice status transitions completed successfully');
    })
    ->onFailure(function () {
        \Log::error('Failed to transition invoice statuses');
    });

/*
|--------------------------------------------------------------------------
| Changelog Auto-Update
|--------------------------------------------------------------------------
*/

// Update changelog every 5 minutes (for real-time updates)
Schedule::command('changelog:update')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->onSuccess(function () {
        \Log::info('Changelog updated successfully');
    });

/*
|--------------------------------------------------------------------------
| Facebook CAPI Health Check
|--------------------------------------------------------------------------
| Hourly probe of each active facebook_capi_connection over the last 6h.
| Sends one alert per failure incident to super-admins of the affected
| marketplace (via mail + in-app notifications) and a recovery confirmation
| when events start flowing again. State stored on the connection row
| (last_health_status / last_alerted_at) so re-runs are idempotent.
*/
Schedule::command('capi:health-check')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();

// Regenerate CHANGELOG.md daily
Schedule::command('changelog:generate-md')
    ->dailyAt('03:00')
    ->timezone('Europe/Bucharest');

/*
|--------------------------------------------------------------------------
| Microservices Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Live Chat: auto-close inactive conversations, cleanup stale presence,
// and purge old transcripts (GDPR retention). All no-ops when no chat rows
// exist, so they are safe on marketplaces without the microservice.
Schedule::command('chat:close-inactive')
    ->everyMinute()
    ->withoutOverlapping();
Schedule::command('chat:cleanup-presence')
    ->everyMinute()
    ->withoutOverlapping();
Schedule::command('chat:purge-transcripts')
    ->dailyAt('04:00')
    ->withoutOverlapping();

// Chatul intern: atașamentele se șterg după 30 de zile (cele marcate „Păstrează”, după un an).
Schedule::command('team-chat:purge-attachments')
    ->dailyAt('04:30')
    ->withoutOverlapping();

// Notificări marketplace (operatori + organizatori): doar ultimele 3 zile.
Schedule::command('marketplace-notifications:prune --days=3 --organizer-days=3')
    ->dailyAt('04:20')
    ->withoutOverlapping();

// WhatsApp: Process scheduled reminders (every 10 minutes)
Schedule::call(function () {
    $service = app(\App\Services\WhatsApp\WhatsAppService::class);
    $result = $service->processScheduledReminders(50);
    \Log::info('WhatsApp reminders processed', $result);
})->everyTenMinutes();

// eFactura: Process queue (every 5 minutes)
Schedule::call(function () {
    $service = app(\App\Services\EFactura\EFacturaService::class);
    $result = $service->processQueue(10);
    \Log::info('eFactura queue processed', $result);
})->everyFiveMinutes();

// eFactura: Poll pending submissions (every 10 minutes)
Schedule::call(function () {
    $service = app(\App\Services\EFactura\EFacturaService::class);
    $result = $service->pollPending(20);
    \Log::info('eFactura polling completed', $result);
})->everyTenMinutes();

// Tenant microservices: Check expirations and send alerts (daily at 8 AM)
Schedule::call(function () {
    $expiringSoon = \DB::table('tenant_microservices')
        ->where('status', 'active')
        ->whereBetween('expires_at', [now(), now()->addDays(7)])
        ->get();

    $notificationService = app(\App\Services\NotificationService::class);

    foreach ($expiringSoon as $subscription) {
        \Log::info('Microservice expiring soon', [
            'tenant_id' => $subscription->tenant_id,
            'microservice_id' => $subscription->microservice_id,
            'expires_at' => $subscription->expires_at,
        ]);

        // Send notification to tenant
        $notificationService->notifyMicroserviceExpiring(
            $subscription->tenant_id,
            (array) $subscription
        );
    }
})->dailyAt('08:00')->timezone('Europe/Bucharest');

// Tenant microservices: Auto-suspend expired subscriptions (daily at midnight)
Schedule::call(function () {
    $expired = \DB::table('tenant_microservices')
        ->where('status', 'active')
        ->where('expires_at', '<', now())
        ->get();

    $notificationService = app(\App\Services\NotificationService::class);

    foreach ($expired as $subscription) {
        \DB::table('tenant_microservices')
            ->where('id', $subscription->id)
            ->update(['status' => 'suspended']);

        \Log::info('Microservice auto-suspended', [
            'tenant_id' => $subscription->tenant_id,
            'microservice_id' => $subscription->microservice_id,
        ]);

        // Send notification to tenant
        $notificationService->notifyMicroserviceSuspended(
            $subscription->tenant_id,
            (array) $subscription
        );
    }
})->daily()->timezone('Europe/Bucharest');

// Webhooks: Retry failed deliveries (every 10 minutes)
Schedule::call(function () {
    $webhookService = app(\App\Services\Webhooks\WebhookService::class);
    $result = $webhookService->processRetries();
    \Log::info('Webhook retries processed', $result);
})->everyTenMinutes();

// Metrics: Daily cleanup of old metrics (daily at 3 AM)
Schedule::call(function () {
    $metricsService = app(\App\Services\Metrics\MetricsService::class);
    $deleted = $metricsService->cleanup();
    \Log::info('Metrics cleanup completed', ['deleted' => $deleted]);
})->dailyAt('03:00')->timezone('Europe/Bucharest');

// Health: Monitor system health and send alerts (every 5 minutes)
Schedule::call(function () {
    $healthService = app(\App\Services\Health\HealthCheckService::class);
    $health = $healthService->checkAll();

    if ($health['status'] === 'unhealthy') {
        \Log::critical('System health check failed', $health);

        // Send alert notification
        $alertService = app(\App\Services\Alerts\AlertService::class);
        $alertService->sendHealthAlert($health);
    } elseif ($health['status'] === 'degraded') {
        \Log::warning('System health degraded', $health);
    }
})->everyFiveMinutes();

// Services Status: Log service status for uptime tracking (every 5 minutes)
Schedule::command('services:check-status')
    ->everyFiveMinutes()
    ->onSuccess(function () {
        \Log::info('Services status check completed');
    })
    ->onFailure(function () {
        \Log::error('Failed to check services status');
    });

// Services Status: Prune logs older than 90 days, nightly at 03:30
// Without pruning, services:check-status (every 5min × ~13 services)
// adds ~10k rows/day, bloating service_status_logs to 1M+ rows in 90
// days. App code only reads the last 30 days via scopeLast30Days, so
// 90 days is generous audit buffer. Batched DELETE keeps WAL pressure
// low and avoids blocking the table.
Schedule::command('services:prune-status-logs --days=90')
    ->dailyAt('03:30')
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Failed to prune service status logs');
    });

// Cache: Warm up global caches (every hour)
Schedule::call(function () {
    if (config('microservices.cache.enabled', true)) {
        $cacheService = app(\App\Services\Cache\MicroservicesCacheService::class);
        $cacheService->warmGlobalCache();
        \Log::info('Global cache warmed');
    }
})->hourly();

// Audit: Cleanup old audit logs (daily at 4 AM)
Schedule::call(function () {
    $auditService = app(\App\Services\Audit\AuditService::class);
    $retentionDays = config('microservices.audit.retention_days', 365);
    $deleted = $auditService->cleanup($retentionDays);
    \Log::info('Audit logs cleanup completed', ['deleted' => $deleted]);
})->dailyAt('04:00')->timezone('Europe/Bucharest');

// API Usage: Cleanup old usage records (weekly on Sunday at 5 AM)
Schedule::call(function () {
    if (config('microservices.api.track_detailed_usage', false)) {
        $apiKeyService = app(\App\Services\Api\TenantApiKeyService::class);
        $retentionDays = config('microservices.api.usage_retention_days', 90);
        $deleted = $apiKeyService->cleanupUsage($retentionDays);
        \Log::info('API usage cleanup completed', ['deleted' => $deleted]);
    }
})->weeklyOn(0, '05:00')->timezone('Europe/Bucharest');

/*
|--------------------------------------------------------------------------
| Promo Codes Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Promo Codes: Auto-expire codes (every hour)
Schedule::command('promo:expire')
    ->hourly()
    ->onSuccess(function () {
        \Log::info('Promo codes expiration check completed');
    })
    ->onFailure(function () {
        \Log::error('Failed to expire promo codes');
    });

// Promo Codes: Alert for codes expiring soon (daily at 9 AM)
Schedule::command('promo:alert-expiring --days=7')
    ->dailyAt('09:00')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Promo code expiration alerts sent');
    })
    ->onFailure(function () {
        \Log::error('Failed to send promo code alerts');
    });

// Promo Codes: Cleanup old usage records (weekly on Sunday at 6 AM)
Schedule::command('promo:cleanup --days=365')
    ->weeklyOn(0, '06:00')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Promo code cleanup completed');
    })
    ->onFailure(function () {
        \Log::error('Failed to cleanup promo code records');
    });

/*
|--------------------------------------------------------------------------
| Platform Tracking Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Process pending platform conversions (every 5 minutes)
Schedule::job(new \App\Jobs\ProcessPlatformConversionsJob)
    ->everyFiveMinutes()
    ->onSuccess(function () {
        \Log::info('Platform conversions processing completed');
    })
    ->onFailure(function () {
        \Log::error('Failed to process platform conversions');
    });

// Refresh token alerts for expiring platform ad accounts (daily at 8 AM)
Schedule::call(function () {
    $expiringSoon = \App\Models\Platform\PlatformAdAccount::active()
        ->whereNotNull('token_expires_at')
        ->where('token_expires_at', '<=', now()->addDays(3))
        ->get();

    foreach ($expiringSoon as $account) {
        \Log::warning('Platform ad account token expiring', [
            'account_id' => $account->id,
            'platform' => $account->platform,
            'expires_at' => $account->token_expires_at,
        ]);
    }
})->dailyAt('08:00')->timezone('Europe/Bucharest');

// Clean up old platform tracking sessions (daily at 4:30 AM).
// core_sessions doesn't have a last_activity_at column — its timing
// fields are started_at (required) + ended_at (nullable). Anchor the
// cleanup on started_at so half-closed sessions still age out.
Schedule::call(function () {
    $deleted = \App\Models\Platform\CoreSession::where('started_at', '<', now()->subDays(90))
        ->delete();
    \Log::info('Old platform tracking sessions cleaned up', ['deleted' => $deleted]);
})->dailyAt('04:30')->timezone('Europe/Bucharest');

// Retry failed conversions (every 15 minutes)
Schedule::job(new \App\Jobs\RetryFailedConversionsJob)
    ->everyFifteenMinutes()
    ->onSuccess(function () {
        \Log::info('Failed conversions retry completed');
    })
    ->onFailure(function () {
        \Log::error('Failed conversions retry job failed');
    });

// Calculate RFM scores for customers (daily at 2 AM)
Schedule::job(new \App\Jobs\CalculateRfmScoresJob)
    ->dailyAt('02:00')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('RFM score calculation completed');
    })
    ->onFailure(function () {
        \Log::error('RFM score calculation failed');
    });

// Sync audiences that need syncing (every hour)
Schedule::call(function () {
    $audiences = \App\Models\Platform\PlatformAudience::active()
        ->needsSync()
        ->get();

    $trackingService = app(\App\Services\Platform\PlatformTrackingService::class);

    foreach ($audiences as $audience) {
        try {
            $trackingService->syncAudience($audience);
            \Log::info('Audience auto-synced', ['audience_id' => $audience->id]);
        } catch (\Exception $e) {
            \Log::error('Audience auto-sync failed', [
                'audience_id' => $audience->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
})->hourly();

/*
|--------------------------------------------------------------------------
| Platform Analytics Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Calculate cohort retention metrics (daily at 3 AM)
Schedule::job(new \App\Jobs\CalculateCohortMetricsJob('month', 12, 12))
    ->dailyAt('03:00')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Monthly cohort metrics calculation completed');
    })
    ->onFailure(function () {
        \Log::error('Monthly cohort metrics calculation failed');
    });

// Calculate weekly cohort metrics (every Monday at 3:30 AM)
Schedule::job(new \App\Jobs\CalculateCohortMetricsJob('week', 12, 12))
    ->weeklyOn(1, '03:30')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Weekly cohort metrics calculation completed');
    })
    ->onFailure(function () {
        \Log::error('Weekly cohort metrics calculation failed');
    });

// Calculate customer health scores (daily at 2:30 AM)
Schedule::call(function () {
    $cacheService = app(\App\Services\Platform\AnalyticsCacheService::class);
    $cacheService->calculateAllHealthScores();
    \Log::info('Customer health scores calculated');
})->dailyAt('02:30')->timezone('Europe/Bucharest');

// Calculate churn predictions for at-risk customers (daily at 4 AM)
Schedule::call(function () {
    $churnService = app(\App\Services\Platform\ChurnPredictionService::class);
    $result = $churnService->updateCustomerChurnScores(500);
    \Log::info('Churn predictions calculated', ['updated' => $result['updated'], 'errors' => $result['errors']]);
})->dailyAt('04:00')->timezone('Europe/Bucharest');

// Detect duplicate customers (daily at 5 AM)
Schedule::call(function () {
    $duplicateService = app(\App\Services\Platform\DuplicateDetectionService::class);

    // Find high-confidence duplicates
    $duplicates = $duplicateService->findAllDuplicates(0.85, 100);

    if ($duplicates->count() > 0) {
        \Log::info('Potential duplicate customers detected', [
            'count' => $duplicates->count(),
        ]);
    }
})->dailyAt('05:00')->timezone('Europe/Bucharest');

// Auto-merge definite duplicates (weekly on Sunday at 5:30 AM)
Schedule::call(function () {
    $duplicateService = app(\App\Services\Platform\DuplicateDetectionService::class);
    $result = $duplicateService->autoMergeHighConfidenceDuplicates();
    \Log::info('Auto-merge duplicates completed', $result);
})->weeklyOn(0, '05:30')->timezone('Europe/Bucharest');

// Process GDPR requests (every 30 minutes)
Schedule::call(function () {
    $pendingRequests = \App\Models\Platform\GdprRequest::pending()
        ->orderBy('requested_at')
        ->limit(10)
        ->get();

    foreach ($pendingRequests as $request) {
        try {
            $request->process();
            \Log::info('GDPR request processed', [
                'id' => $request->id,
                'type' => $request->request_type,
            ]);
        } catch (\Exception $e) {
            \Log::error('GDPR request processing failed', [
                'id' => $request->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
})->everyThirtyMinutes();

// Data retention cleanup (daily at 5:30 AM)
Schedule::call(function () {
    $policies = \App\Models\Platform\DataRetentionPolicy::active()->get();

    foreach ($policies as $policy) {
        $cutoffDate = $policy->getCutoffDate();
        $deleted = 0;

        switch ($policy->data_type) {
            case 'sessions':
                $deleted = \App\Models\Platform\CoreSession::where('started_at', '<', $cutoffDate)->delete();
                break;
            case 'events':
                $deleted = \App\Models\Platform\CoreCustomerEvent::where('created_at', '<', $cutoffDate)->delete();
                break;
            case 'conversions':
                $deleted = \App\Models\Platform\PlatformConversion::where('conversion_time', '<', $cutoffDate)->delete();
                break;
        }

        if ($deleted > 0) {
            $policy->recordCleanup($deleted);
            \Log::info('Data retention cleanup completed', [
                'data_type' => $policy->data_type,
                'deleted' => $deleted,
            ]);
        }
    }
})->dailyAt('05:30')->timezone('Europe/Bucharest');

// Warm analytics cache (every 2 hours)
Schedule::call(function () {
    $cacheService = app(\App\Services\Platform\AnalyticsCacheService::class);
    $cacheService->warmUp();
    \Log::info('Analytics cache warmed');
})->everyTwoHours();

/*
|--------------------------------------------------------------------------
| Exchange Rates Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Fetch daily exchange rates (daily at 7 AM)
Schedule::command('exchange-rates:fetch')
    ->dailyAt('07:00')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Exchange rates fetched successfully');
    })
    ->onFailure(function () {
        \Log::error('Failed to fetch exchange rates');
    });

// The euro value of each product's cheapest price follows the rate fetched above (activities module)
Schedule::command('activities:refresh-eur-prices')
    ->dailyAt('07:20')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Artist Social Stats Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Update artist social media stats (Monday and Thursday at 3 AM)
Schedule::command('artists:update-social-stats')
    ->weekly()->days([1, 4])->at('03:00')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Artist social stats updated successfully');
    })
    ->onFailure(function () {
        \Log::error('Failed to update artist social stats');
    });

/*
|--------------------------------------------------------------------------
| Activity Log Cleanup
|--------------------------------------------------------------------------
*/

// Cleanup old tenant activity logs (daily at 3:30 AM - keep 10 days)
Schedule::command('activitylog:cleanup --days=10')
    ->dailyAt('03:30')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Tenant activity logs cleanup completed');
    })
    ->onFailure(function () {
        \Log::error('Failed to cleanup tenant activity logs');
    });

/*
|--------------------------------------------------------------------------
| Event Analytics Aggregation Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Process real-time analytics (every minute)
// This processes raw tracking events into hourly buckets for dashboard display
Schedule::command('analytics:process-realtime --minutes=5')
    ->everyMinute()
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::debug('Real-time analytics processing completed');
    })
    ->onFailure(function () {
        \Log::error('Failed to process real-time analytics');
    });

// Aggregate hourly data into daily summaries (hourly at :05)
// This ensures hourly data is aggregated into daily buckets
Schedule::command('analytics:aggregate --type=daily')
    ->hourlyAt(5)
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::info('Daily analytics aggregation completed');
    })
    ->onFailure(function () {
        \Log::error('Failed to aggregate daily analytics');
    });

// Full daily aggregation (daily at 1:00 AM for previous day)
Schedule::command('analytics:aggregate --type=daily')
    ->dailyAt('01:00')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::info('Full daily analytics aggregation completed');
    })
    ->onFailure(function () {
        \Log::error('Failed to complete full daily analytics aggregation');
    });

// Aggregate daily data into weekly summaries (every Monday at 2:00 AM)
Schedule::command('analytics:aggregate --type=weekly')
    ->weeklyOn(1, '02:00')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::info('Weekly analytics aggregation completed');
    })
    ->onFailure(function () {
        \Log::error('Failed to aggregate weekly analytics');
    });

// Aggregate daily data into monthly summaries (1st of month at 3:00 AM)
Schedule::command('analytics:aggregate --type=monthly')
    ->monthlyOn(1, '03:00')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::info('Monthly analytics aggregation completed');
    })
    ->onFailure(function () {
        \Log::error('Failed to aggregate monthly analytics');
    });

// Recalculate milestone metrics (every 30 minutes)
// This updates ROI, CAC, ROAS for ad campaign milestones
Schedule::call(function () {
    $service = app(\App\Services\Analytics\MilestoneAttributionService::class);

    // Get all active events with ad campaigns
    $events = \App\Models\Event::whereHas('milestones', function ($q) {
        $q->whereIn('type', \App\Models\EventMilestone::AD_CAMPAIGN_TYPES)
          ->where(function ($inner) {
              $inner->whereNull('end_date')
                    ->orWhere('end_date', '>=', now()->subDays(7)); // Include recently ended
          });
    })->get();

    foreach ($events as $event) {
        foreach ($event->milestones()->whereIn('type', \App\Models\EventMilestone::AD_CAMPAIGN_TYPES)->get() as $milestone) {
            $service->updateMilestoneMetrics($milestone);
        }
    }

    \Log::info('Milestone metrics recalculated', ['events_processed' => $events->count()]);
})->everyThirtyMinutes();

/*
|--------------------------------------------------------------------------
| Event Analytics Reports & Goals Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Process scheduled analytics reports (every 5 minutes)
// Checks for due report schedules and sends them to recipients
Schedule::command('analytics:process-reports --type=reports')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::info('Scheduled analytics reports processed');
    })
    ->onFailure(function () {
        \Log::error('Failed to process scheduled analytics reports');
    });

// Process goal alerts (every 15 minutes)
// Checks goal progress and sends threshold notifications
Schedule::command('analytics:process-reports --type=goals')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::info('Goal alerts processed');
    })
    ->onFailure(function () {
        \Log::error('Failed to process goal alerts');
    });

// Cleanup old export files (daily at 4:00 AM)
Schedule::command('analytics:process-reports --type=cleanup')
    ->dailyAt('04:00')
    ->timezone('Europe/Bucharest')
    ->onSuccess(function () {
        \Log::info('Old analytics export files cleaned up');
    })
    ->onFailure(function () {
        \Log::error('Failed to cleanup analytics export files');
    });

/*
|--------------------------------------------------------------------------
| Seating Module Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Release expired seat holds (every minute)
// This is the fallback cleanup for when Redis is disabled or as a safety net
Schedule::command('seating:release-expired-holds')
    ->everyMinute()
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::debug('Expired seat holds released');
    })
    ->onFailure(function () {
        \Log::error('Failed to release expired seat holds');
    });

// marketplace:cleanup-expired-orders already runs every 2 minutes (scheduled above); a second 5-minute entry
// only repeated the same pass.

// Deactivate expired event featuring service orders (daily at midnight)
Schedule::command('marketplace:deactivate-expired-featuring')
    ->daily()
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::info('Expired featuring orders deactivated');
    })
    ->onFailure(function () {
        \Log::error('Failed to deactivate expired featuring orders');
    });

/*
|--------------------------------------------------------------------------
| Ticket Type Auto-Deactivation
|--------------------------------------------------------------------------
*/

// Deactivate ticket types that have passed their active_until date (every minute)
// Note: active_until is stored in Europe/Bucharest time (from Filament DateTimePicker),
// so we must compare with now() in the same timezone
Schedule::call(function () {
    $now = now('Europe/Bucharest');
    $due = \Illuminate\Support\Facades\DB::table('ticket_types')
        ->where('status', 'active')
        ->whereNotNull('active_until')
        ->where('active_until', '<=', $now)
        ->get(['id', 'event_id', 'active_until']);
    $count = 0;
    foreach ($due as $row) {
        // Mass update on purpose (no model events, as before); the activity is written by hand.
        $updated = \App\Models\TicketType::where('id', $row->id)
            ->where('status', 'active')
            ->update(['status' => 'hidden']);
        if ($updated === 0) {
            continue;
        }
        $count++;
        \App\Support\AutomatedActivity::log(
            (new \App\Models\TicketType)->newFromBuilder(['id' => $row->id, 'event_id' => $row->event_id]),
            \App\Support\AutomatedActivity::TICKET_AVAILABILITY_ENDED,
            ['status' => 'active'],
            ['status' => 'hidden'],
            ['active_until' => $row->active_until],
            'tenant'
        );
    }
    if ($count > 0) {
        \Log::info("Auto-deactivated {$count} ticket types (active_until reached)");
    }
})->everyMinute()->name('ticket-types:deactivate-expired');

// Auto-activate ticket types whose scheduled_at datetime has arrived
Schedule::command('ticket-types:activate-scheduled')
    ->everyMinute()
    ->timezone('Europe/Bucharest')
    ->name('ticket-types:activate-scheduled');

// Auto-activate ticket types when the previous one (by sort_order) is sold out
Schedule::command('ticket-types:autostart-sold-out')
    ->everyMinute()
    ->timezone('Europe/Bucharest')
    ->name('ticket-types:autostart-sold-out');

/*
|--------------------------------------------------------------------------
| Marketplace Auto-Deconts
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| SMS Campaigns Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Send scheduled SMS campaigns that are due (every minute)
Schedule::command('sms:send-scheduled-campaigns')
    ->everyMinute()
    ->withoutOverlapping();

// Auto-generate deconts DISABLED — payouts are created only manually by admins
// or on request by organizers. Re-enable by uncommenting if policy changes.
// Schedule::command('marketplace:generate-auto-deconts --days-after=3')
//     ->dailyAt('06:00')
//     ->timezone('Europe/Bucharest')
//     ->withoutOverlapping()
//     ->onSuccess(function () {
//         \Log::info('Auto-deconts generation completed');
//     })
//     ->onFailure(function () {
//         \Log::error('Failed to generate auto-deconts');
//     });

/*
|--------------------------------------------------------------------------
| Materialized Views Refresh
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| Cashless Module Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Aggregate cashless report snapshots (every 5 minutes during active festivals)
Schedule::job(new \App\Jobs\AggregateCashlessReportsJob)
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::debug('Cashless report snapshots aggregated');
    });

// Calculate vendor finance summaries (daily at 1:30 AM)
Schedule::call(function () {
    $yesterday = now()->subDay()->toDateString();
    $editions = \App\Models\FestivalEdition::where('status', 'active')->get();

    foreach ($editions as $edition) {
        \App\Jobs\CalculateVendorFinanceSummaryJob::dispatch($edition->id, $yesterday);
    }

    \Log::info('Vendor finance summaries dispatched', ['editions' => $editions->count()]);
})->dailyAt('01:30')->timezone('Europe/Bucharest');

// Calculate customer profiles (every 15 minutes during active festivals)
Schedule::call(function () {
    $editions = \App\Models\FestivalEdition::where('status', 'active')->get();

    foreach ($editions as $edition) {
        \App\Jobs\CalculateCustomerProfilesJob::dispatch($edition->id);
    }
})->everyFifteenMinutes()->name('cashless-customer-profiles')->withoutOverlapping();

// GDPR: Anonymize old cashless data (monthly on 1st at 5 AM)
Schedule::call(function () {
    $service = app(\App\Services\Cashless\GdprService::class);
    $result = $service->anonymizeOldData(24);
    \Log::info('Cashless GDPR anonymization completed', $result);
})->monthlyOn(1, '05:00')->timezone('Europe/Bucharest');

// Reset daily spending limits (midnight)
Schedule::job(new \App\Jobs\ResetDailySpendingLimitsJob)
    ->dailyAt('00:00')
    ->timezone('Europe/Bucharest')
    ->name('cashless-reset-spending-limits');

// Allocate daily credits for staff/artist/sponsor (every day at 08:00)
Schedule::call(function () {
    $editions = \App\Models\FestivalEdition::where('status', 'active')->get();
    foreach ($editions as $edition) {
        \App\Jobs\AllocateDailyCreditJob::dispatch($edition->id);
    }
})->dailyAt('08:00')->timezone('Europe/Bucharest')->name('cashless-daily-credit');

// Retry failed webhook deliveries (every 5 minutes)
Schedule::call(function () {
    $service = app(\App\Services\Cashless\CashlessWebhookService::class);
    $result = $service->processRetries();
    if ($result['retried'] > 0) {
        \Log::info('Cashless webhook retries processed', $result);
    }
})->everyFiveMinutes()->name('cashless-webhook-retries');

// Expire pending inventory transfer requests (every 30 minutes)
Schedule::call(function () {
    \App\Models\Cashless\InventoryTransferRequest::where('status', 'pending')
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->update(['status' => 'expired']);
})->everyThirtyMinutes()->name('cashless-expire-transfers');

// Refresh materialized views every 5 minutes (PostgreSQL only)
Schedule::command('views:refresh')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onSuccess(function () {
        \Log::debug('Materialized views refreshed');
    })
    ->onFailure(function () {
        \Log::error('Failed to refresh materialized views');
    });


// Prune system_errors per retention policy (config/system_errors.php)
Schedule::command("system-errors:prune")
    ->dailyAt("03:00")
    ->withoutOverlapping()
    ->name("system-errors-prune");

/*
|--------------------------------------------------------------------------
| Extended Artist (microservice per cont artist)
|--------------------------------------------------------------------------
*/

// Mark expired trials (daily at 02:30)
Schedule::command('extended-artist:expire-trials')
    ->dailyAt('02:30')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Booking: expire stale requests (>14 zile fără răspuns) — daily la 03:30
Schedule::command('bookings:expire-stale')
    ->dailyAt('03:30')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Expire/rebill self-purchase subscriptions whose paid period ended (daily at 02:35)
Schedule::command('extended-artist:rebill-expired')
    ->dailyAt('02:35')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Push customer audience segments to Meta for organizers that subscribed
// (E4 — Audience-as-a-Service). Dispatches one job per active subscription.
Schedule::command('audiences:sync-meta')
    ->dailyAt('04:15')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Pull Meta Ads Marketing API insights for every CAPI-active organizer
// (E5 — ROAS reporting). Dispatches one job per active connection.
Schedule::command('ads:sync-meta-insights --days=7')
    ->dailyAt('05:00')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Email deliverability — keep email_suppressed in sync with Brevo + DNS
|--------------------------------------------------------------------------
| Added 2026-06-19 after Brevo blocked the marketplace sending account
| over an accumulated list of 79 spam-trap hits / 74 invalid-MX addresses.
| The initial backfill flagged ~1371 customers; these jobs keep that
| flag fresh so we never accumulate a sending-reputation hole again.
*/

// Pull Brevo's blocked/bounced/spam/unsubscribed feed every morning and
// flag the matching marketplace_customers. --no-overwrite preserves a
// stronger reason set by an earlier sweep (hard_bounce > complaint >
// blocked > unsubscribed). --since reaches 4 days back so we cover the
// previous day with safety margin in case a run is skipped. Reads
// BREVO_API_KEY from .env — make sure the key has SMTP + Statistics
// read permission.
Schedule::command('customers:fetch-brevo-suppressions', [
        '--marketplace=1',
        '--no-overwrite',
        '--since=' . now()->subDays(4)->format('Y-m-d'),
    ])
    ->dailyAt('05:30')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->runInBackground();

// MX audit — DNS-checks every customer email domain and flags rows
// whose domain has no MX record. Offline (no API quota), runs weekly
// so signups with typo'd domains (gmail.con etc.) get caught within
// 7 days. Report-only for now: with --apply a DNS outage during the
// run would flag valid customers in bulk (audit JOB-008). Re-enable
// --apply only once the command skips domains on resolver errors.
Schedule::command('customers:audit-email-mx', [
        '--marketplace=1',
    ])
    ->weeklyOn(1, '04:30') // Monday 04:30
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->runInBackground();


// ─────────────────────────────────────────────────────────────────────────
// Shorts (docs/plans/shorts.md)
// ─────────────────────────────────────────────────────────────────────────

// Rolls short_events up into the denormalised counters on `shorts`. Every five
// minutes: the feed reads those counters, and stats that lag by an hour make a
// short look dead right when it is taking off. The job recomputes from scratch
// per short, so an overlapping or repeated run cannot double-count.
Schedule::job(new \App\Jobs\Shorts\AggregateShortStatsJob)
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Fires the "tickets are live" reminders. Every minute, because a drop is a
// moment — a reminder an hour late arrives after the good tickets are gone.
Schedule::job(new \App\Jobs\Shorts\FireDropRemindersJob)
    ->everyMinute()
    ->withoutOverlapping();

// Seeds the feed from the YouTube channels of artists who have an upcoming
// event. Weekly, and only for artists actually playing soon: the Data API has a
// daily quota, and pulling for the whole roster would burn it on shorts nobody
// is going to curate. Everything lands as draft.
Schedule::call(function () {
    \App\Models\Artist::query()
        ->whereNotNull('youtube_id')
        ->whereHas('events', fn ($q) => $q->whereDate('event_date', '>=', now()->toDateString()))
        ->pluck('id')
        // 50, nu 10 (implicitul): se citesc ultimele incarcari de ORICE fel din
        // canal, iar filtrul de 60s vine dupa. Un artist care a pus recent zece
        // clipuri lungi n-ar fi dat niciun short, desi are pagina /shorts plina.
        // Nu costa nimic in plus: playlistItems e o unitate de cota indiferent
        // de maxResults, iar videos.list accepta 50 de id-uri intr-un apel.
        ->each(fn (int $id) => \App\Jobs\Shorts\PullChannelShortsJob::dispatch($id, 50));
})
    ->name('shorts:pull-artist-youtube')
    ->weeklyOn(2, '03:15') // Tuesday 03:15
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Trending score — velocity relative to baseline, not raw totals. Every 15
// minutes: fast enough that a short taking off surfaces the same session, cheap
// enough that it is two grouped counts over a bounded window.
Schedule::job(new \App\Jobs\Shorts\ComputeTrendingJob)
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Distils "who saw what" so the ranker's seen penalty survives the telemetry
// prune — otherwise a short reappears in someone's feed 90 days later purely
// because the evidence was deleted.
Schedule::job(new \App\Jobs\Shorts\SyncShortImpressionsJob)
    ->everyThirtyMinutes()
    ->withoutOverlapping();

// Yesterday's drop-off curve. Daily and idempotent — it replaces that day's rows.
Schedule::job(new \App\Jobs\Shorts\AggregateShortRetentionJob)
    ->dailyAt('03:40')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Prunes raw telemetry past its retention window. short_events is the fastest
// growing table in the feature and everything worth keeping is already rolled up.
Schedule::job(new \App\Jobs\Shorts\PruneShortEventsJob)
    ->dailyAt('04:10')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Behavioural nudges. Twice a day rather than hourly: this is re-engagement, not
// an alert, and the job enforces its own quiet hours and per-event cooldown.
Schedule::job(new \App\Jobs\Shorts\EvaluateBehaviouralTriggersJob)
    ->cron('0 11,18 * * *')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Daily per-short rollup for the organiser analytics page. Stored rather than
// queried live, because the raw telemetry it is built from gets pruned.
Schedule::job(new \App\Jobs\Shorts\AggregateShortAnalyticsJob)
    ->dailyAt('03:50')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Archives expired shorts (stories included) and external embeds whose source
// was deleted. Hourly: a broken frame in the middle of an infinite feed is
// invisible to us and obvious to the viewer, and nobody reports it.
Schedule::job(new \App\Jobs\Shorts\CheckShortHealthJob)
    ->hourly()
    ->withoutOverlapping();

// Bunny bandwidth guardrails. Every six hours: usage does not spike within an
// hour, and without this the first signal a feed went viral is the invoice.
Schedule::job(new \App\Jobs\Shorts\PollBunnyUsageJob)
    ->everySixHours()
    ->withoutOverlapping();

// Ends cover A/B tests that have enough sample. Daily — calling a winner early
// permanently discards the variant that might have been better.
Schedule::job(new \App\Jobs\Shorts\PickPosterWinnerJob)
    ->dailyAt('04:30')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Fills the feed from catalogue images: upcoming events, artists with a gig
// booked, and venues — anything with a picture and no short (B3).
//
// A nightly sweep rather than a model observer: an event is created long before
// its poster is uploaded, so an observer would fire on an empty record and never
// look again. The sweep is idempotent and capped per run, so a first pass over
// an existing catalogue catches up over several nights instead of queueing tens
// of thousands of jobs at once.
Schedule::command('shorts:generate')
    ->dailyAt('02:30')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping();

// Media-partner event feed (microservice media-partners). Recomputes what partners
// see on /api/partner/v1/events and records changes, including price, artist and
// availability changes that never touch events.updated_at, and deleted events.
Schedule::command('partners:refresh-event-feed')
    ->everyFiveMinutes()
    ->withoutOverlapping(30)
    ->runInBackground();

// Operations board (microservice `ops-board`): Monday summary for admins, and
// on working days the list of long-overdue items for super admins. Both can
// be switched off per marketplace from the board's settings.
Schedule::command('ops-board:digest')
    ->weeklyOn(1, '08:00')
    ->timezone('Europe/Bucharest');

Schedule::command('ops-board:digest --escalation')
    ->weekdays()
    ->at('08:30')
    ->timezone('Europe/Bucharest');

// tics.ro: pe ce alte platforme de ticketing se mai vând evenimentele viitoare (AmBilet).
// Fără TICS_INTERNAL_API_KEY comanda iese imediat.
Schedule::command('tics:sync-listings')
    ->hourlyAt(17)
    ->withoutOverlapping(30)
    ->runInBackground();

// Organizer fiscal documents: one notice per problem (cerere missing or
// outdated, impozit + PV due). Daily only to catch new problems — nothing
// already announced is sent again.
Schedule::command('organizer-documents:notify')
    ->dailyAt('09:00')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping(30);

// Termenele de păstrare din politica de confidențialitate (înscrieri netrimise 12 luni, jurnal emailuri 24 de luni)
Schedule::command('privacy:prune')
    ->dailyAt('04:20')
    ->withoutOverlapping()
    ->onOneServer();

// Paid online orders the browser never reported as a purchase (ad blockers, closed tab)
Schedule::command('analytics:backfill-purchases')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// "Comanda nu s-a finalizat" (expired at payment / refused by the bank); off until enabled in Settings
Schedule::command('orders:checkout-recovery')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Abonamente: consumul de la spectacolele trecute și expirările, ca rânduri de decontare
Schedule::command('passes:settle --apply')
    ->dailyAt('03:40')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->onOneServer();

// Abonamente cu intrări nefolosite: reamintire cu 30 și cu 7 zile înainte de expirare
Schedule::command('passes:remind --apply')
    ->dailyAt('10:00')
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping()
    ->onOneServer();
