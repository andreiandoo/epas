<?php

namespace App\Console\Commands;

use App\Models\MarketplaceEmailTemplate;
use Illuminate\Console\Command;

/**
 * Antetul șabloanelor de email: din fundal vișiniu cu logo WebP (Gmail pune
 * negru în locul transparenței) în antet alb, cu logo PNG și linie roșie.
 * Fără --apply doar arată ce s-ar schimba.
 */
class EmailTemplatesWhiteHeaderCommand extends Command
{
    protected $signature = 'email-templates:white-header {--client= : Doar un marketplace (id)} {--apply : Scrie schimbările}';

    protected $description = 'Trece antetul șabloanelor de email pe fundal alb, cu logo PNG';

    /** Celula de antet: fundal colorat + doar imaginea logo-ului. */
    private const HEADER = '#<td style="background:[^"]*?;padding:24px 32px;text-align:center;?">\s*<img src="([^"]*?)/assets/images/ambilet[_-]logo\.webp"[^>]*?/?>\s*</td>#i';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $query = MarketplaceEmailTemplate::query()->where('body_html', 'like', '%ambilet%logo.webp%');
        if ($this->option('client')) {
            $query->where('marketplace_client_id', (int) $this->option('client'));
        }

        $changed = 0;
        $skipped = [];
        foreach ($query->orderBy('id')->get() as $tpl) {
            $html = (string) $tpl->body_html;
            $new = preg_replace_callback(self::HEADER, function ($m) use ($tpl) {
                $alt = e($tpl->marketplaceClient?->name ?? 'AmBilet.ro');

                return '<td style="background:#ffffff;padding:22px 32px;text-align:center;border-bottom:4px solid #A51C30;">'
                    . '<img src="' . $m[1] . '/assets/images/ambilet-logo-email.png" alt="' . $alt . '" width="100" height="45" style="display:inline-block;height:45px;width:100px;border:0;" />'
                    . '</td>';
            }, $html, -1, $count);

            if (!$count) {
                $skipped[] = "#{$tpl->id} {$tpl->slug}";
                continue;
            }
            $changed++;
            $this->line(($apply ? 'Schimbat' : 'De schimbat') . ": #{$tpl->id} [client {$tpl->marketplace_client_id}] {$tpl->slug} — {$tpl->name}");
            if ($apply) {
                $tpl->forceFill(['body_html' => $new])->save();
            }
        }

        $this->info(($apply ? 'Schimbate: ' : 'De schimbat: ') . $changed);
        if ($skipped) {
            $this->warn('Au logo-ul vechi, dar antetul arată altfel (rămân neatinse): ' . implode(', ', $skipped));
        }
        if (!$apply && $changed) {
            $this->comment('Rulează din nou cu --apply ca să scrii schimbările.');
        }

        return self::SUCCESS;
    }
}
