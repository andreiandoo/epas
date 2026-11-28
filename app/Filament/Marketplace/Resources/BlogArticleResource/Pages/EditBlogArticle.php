<?php

namespace App\Filament\Marketplace\Resources\BlogArticleResource\Pages;

use App\Filament\Marketplace\Resources\BlogArticleResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Filament\Notifications\Notification;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;

class EditBlogArticle extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    use HasMarketplaceContext;

    protected static string $resource = BlogArticleResource::class;

    protected function recordChromeTitle(): string
    {
        $title = $this->record?->getTranslation('title', 'ro') ?: $this->record?->getTranslation('title', 'en');

        return filled($title) ? html_entity_decode(strip_tags((string) $title), ENT_QUOTES | ENT_HTML5, 'UTF-8') : (string) parent::getTitle();
    }

    protected function recordChromePills(): array
    {
        $pills = [match ($this->record->status) {
            'published' => [__('Publicat'), 'ok'],
            'scheduled' => [__('Programat'), 'warn'],
            'archived' => [__('Arhivat'), 'bad'],
            default => [__('Ciornă'), 'mute'],
        }];
        if ($this->record->is_featured) {
            $pills[] = [__('Featured'), 'info'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $cat = $r->category?->name;
        $cat = is_array($cat) ? ($cat['ro'] ?? $cat['en'] ?? null) : $cat;

        return [
            $this->recordChromeCode($r->slug, '/'),
            $cat,
            $r->published_at ? __('Publicat') . ' ' . $r->published_at->format('d.m.Y') : null,
            (int) $r->view_count . ' ' . __('vizualizări'),
        ];
    }

    /** Public frontend URL of the guide on the marketplace domain, or null. */
    protected function frontendUrl(): ?string
    {
        $slug = $this->record->slug ?? null;
        if (! $slug) {
            return null;
        }

        $domain = static::getMarketplaceClient()?->domain;
        $domain = preg_replace('#^https?://#i', '', trim((string) $domain));
        $domain = rtrim($domain, '/');
        if ($domain === '') {
            return null;
        }

        return 'https://' . $domain . '/ghiduri/' . $slug;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('view_frontend')
                ->label(__('Vizualizează'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => $this->frontendUrl(), shouldOpenInNewTab: true)
                ->visible(fn () => $this->record->status === 'published' && filled($this->frontendUrl())),

            Actions\Action::make('publish')
                ->label(__('Publish'))
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn () => $this->record->status !== 'published')
                ->requiresConfirmation()
                ->modalHeading(__('Publish Article'))
                ->modalDescription(__('Are you sure you want to publish this article? It will become visible to all visitors.'))
                ->action(function () {
                    $this->record->publish();
                    Notification::make()
                        ->success()
                        ->title(__('Article Published'))
                        ->body(__('The article is now live.'))
                        ->send();
                }),

            Actions\Action::make('unpublish')
                ->label(__('Unpublish'))
                ->icon('heroicon-o-eye-slash')
                ->color('gray')
                ->visible(fn () => $this->record->status === 'published')
                ->requiresConfirmation()
                ->modalHeading(__('Unpublish Article'))
                ->modalDescription(__('Are you sure you want to unpublish this article? It will no longer be visible to visitors.'))
                ->action(function () {
                    $this->record->unpublish();
                    Notification::make()
                        ->success()
                        ->title(__('Article Unpublished'))
                        ->body(__('The article has been moved to draft.'))
                        ->send();
                }),

            Actions\ActionGroup::make([Actions\DeleteAction::make()])
                ->label(__('Mai multe'))->icon('heroicon-m-ellipsis-horizontal')->color('gray')->button(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['updated_by'] = auth()->id();

        // Auto-calculate reading time if not set
        if (empty($data['reading_time_minutes'])) {
            $marketplace = static::getMarketplaceClient();
            $marketplaceLanguage = $marketplace->language ?? $marketplace->locale ?? 'en';
            $content = $data['content'][$marketplaceLanguage] ?? '';
            $wordCount = str_word_count(strip_tags($content));
            $data['reading_time_minutes'] = max(1, (int) ceil($wordCount / 200));
            $data['word_count'] = $wordCount;
        }

        return $data;
    }
}
