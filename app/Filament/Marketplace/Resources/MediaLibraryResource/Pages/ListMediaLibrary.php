<?php

namespace App\Filament\Marketplace\Resources\MediaLibraryResource\Pages;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\MediaLibraryResource;
use App\Filament\Marketplace\Widgets\MediaLibraryStatsWidget;
use App\Models\MediaLibrary;
use App\Services\Media\ImageCompressionService;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ListMediaLibrary extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    use HasMarketplaceContext;

    protected static string $resource = MediaLibraryResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Media Library';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Media Library'));
    }

    public function getTabs(): array
    {
        $count = fn (?callable $mod = null) => function () use ($mod) {
            $query = static::getResource()::getEloquentQuery();
            if ($mod) {
                $mod($query);
            }

            return number_format($query->count(), 0, ',', '.');
        };
        $images = fn ($query) => $query->where('mime_type', 'like', 'image/%');
        $videos = fn ($query) => $query->where('mime_type', 'like', 'video/%');
        $docs = fn ($query) => $query->where(function ($q) {
            $q->whereNull('mime_type')
                ->orWhere(fn ($x) => $x->where('mime_type', 'not like', 'image/%')->where('mime_type', 'not like', 'video/%'));
        });

        return [
            'all' => \Filament\Schemas\Components\Tabs\Tab::make(__('Toate'))->badge($count()),
            'images' => \Filament\Schemas\Components\Tabs\Tab::make(__('Imagini'))
                ->modifyQueryUsing($images)
                ->badge($count($images)),
            'videos' => \Filament\Schemas\Components\Tabs\Tab::make(__('Video'))
                ->modifyQueryUsing($videos)
                ->badge($count($videos)),
            'docs' => \Filament\Schemas\Components\Tabs\Tab::make(__('Documente'))
                ->modifyQueryUsing($docs)
                ->badge($count($docs)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            // Upload Action
            Actions\Action::make('upload')
                ->label(__('Încarcă Fișiere'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->form([
                    \Filament\Forms\Components\FileUpload::make('files')
                        ->label(__('Selectează Fișiere'))
                        ->multiple()
                        ->disk('public')
                        ->directory(function () {
                            $marketplace = static::getMarketplaceClient();
                            $marketplaceId = $marketplace?->id ?? 'default';
                            return 'marketplace/' . $marketplaceId . '/uploads/' . now()->format('Y/m');
                        })
                        ->visibility('public')
                        ->maxSize(10240) // 10MB
                        ->acceptedFileTypes([
                            'image/*',
                            'video/*',
                            'application/pdf',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->helperText(__('Încarcă imagini, video-uri, PDF-uri sau documente (max 10MB fiecare)'))
                        ->storeFileNamesIn('original_filenames')
                        ->required(),

                    \Filament\Forms\Components\Hidden::make('original_filenames'),

                    \Filament\Forms\Components\Select::make('collection')
                        ->label(__('Colecție'))
                        ->options([
                            'uploads' => __('Încărcări Generale'),
                            'artists' => __('Artiști'),
                            'events' => __('Evenimente'),
                            'products' => __('Produse'),
                            'blog' => __('Blog'),
                            'gallery' => __('Galerie'),
                            'documents' => __('Documente'),
                        ])
                        ->default('uploads'),
                ])
                ->action(function (array $data) {
                    // Get marketplace fresh inside the action to ensure it's current
                    $marketplace = static::getMarketplaceClient();
                    $marketplaceId = $marketplace?->id;

                    // Check if authenticated user exists in the users table
                    // Marketplace users might not be in the main users table
                    $uploadedBy = null;
                    if (auth()->id()) {
                        $userExists = \App\Models\User::where('id', auth()->id())->exists();
                        if ($userExists) {
                            $uploadedBy = auth()->id();
                        }
                    }

                    $files = $data['files'] ?? [];
                    $originalFilenames = $data['original_filenames'] ?? [];
                    $collection = $data['collection'] ?? 'uploads';
                    $uploaded = 0;
                    $errors = [];

                    foreach ($files as $filePath) {
                        try {
                            // Get original filename if available
                            // storeFileNamesIn stores as [generated_path => original_name]
                            $originalFilename = $originalFilenames[$filePath] ?? null;

                            $media = MediaLibrary::createFromPath(
                                path: $filePath,
                                disk: 'public',
                                collection: $collection,
                                marketplaceClientId: $marketplaceId,
                                uploadedBy: $uploadedBy
                            );

                            // Update with original filename if available
                            if ($originalFilename && $media) {
                                $media->update(['original_filename' => $originalFilename]);
                            }

                            $uploaded++;
                        } catch (\Throwable $e) {
                            $errors[] = basename($filePath) . ': ' . $e->getMessage();
                            \Illuminate\Support\Facades\Log::warning("Failed to create media record for {$filePath}: " . $e->getMessage());
                        }
                    }

                    if ($uploaded > 0) {
                        Notification::make()
                            ->title(__('Fișiere Încărcate'))
                            ->body(__('S-au încărcat cu succes :count fișier(e) în biblioteca media.', ['count' => $uploaded]))
                            ->success()
                            ->send();
                    }

                    if (!empty($errors)) {
                        Notification::make()
                            ->title(__('Erori la încărcare'))
                            ->body(implode("\n", array_slice($errors, 0, 3)))
                            ->danger()
                            ->send();
                    }
                }),

            // Intretinere: actiunile rare, adunate intr-un meniu
            Actions\ActionGroup::make([
            Actions\Action::make('compress_images')
                ->label(__('Comprimă Imagini'))
                ->icon('heroicon-o-bolt')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading(__('Comprimă Toate Imaginile Necompresate'))
                ->modalDescription(__('Aceasta va comprima toate imaginile care nu au fost încă comprimate. Acest lucru poate dura ceva timp în funcție de numărul de imagini.'))
                ->modalIcon('heroicon-o-bolt')
                ->form([
                    \Filament\Forms\Components\TextInput::make('quality')
                        ->label(__('Calitate Compresie'))
                        ->numeric()
                        ->default(80)
                        ->minValue(1)
                        ->maxValue(100)
                        ->suffix('%')
                        ->helperText(__('O calitate mai mare înseamnă fișiere mai mari dar imagini mai clare.')),

                    \Filament\Forms\Components\TextInput::make('max_dimension')
                        ->label(__('Dimensiune Maximă (opțional)'))
                        ->numeric()
                        ->placeholder(__('ex: 1920'))
                        ->suffix('px')
                        ->helperText(__('Redimensionează imaginile mai mari decât această dimensiune.')),
                ])
                ->action(function (array $data) {
                    $marketplace = static::getMarketplaceClient();
                    $this->compressImages($marketplace?->id, $data);
                }),

            // Scan Storage Action
            Actions\Action::make('scan_storage')
                ->label(__('Scanează'))
                ->icon('heroicon-o-magnifying-glass')
                ->color('info')
                ->requiresConfirmation()
                ->modalHeading(__('Scanează Storage pentru Fișiere Media'))
                ->modalDescription(__('Aceasta va scana directorul de storage pentru fișiere media și va adăuga fișierele noi în bibliotecă. Fișierele existente vor fi ignorate.'))
                ->modalIcon('heroicon-o-magnifying-glass')
                ->action(function () {
                    $marketplace = static::getMarketplaceClient();
                    $this->scanStorageForMedia($marketplace?->id);
                }),

            // Cleanup Missing Files
            Actions\Action::make('cleanup')
                ->label(__('Curăță'))
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(__('Curăță Fișierele Lipsă'))
                ->modalDescription(__('Aceasta va elimina înregistrările din baza de date pentru fișierele care nu mai există pe disc.'))
                ->modalIcon('heroicon-o-exclamation-triangle')
                ->action(function () {
                    $marketplace = static::getMarketplaceClient();
                    $deleted = 0;

                    MediaLibrary::query()
                        ->where('marketplace_client_id', $marketplace?->id)
                        ->chunk(100, function ($records) use (&$deleted) {
                            foreach ($records as $record) {
                                if (!$record->existsOnDisk()) {
                                    $record->delete();
                                    $deleted++;
                                }
                            }
                        });

                    Notification::make()
                        ->title(__('Curățare Completă'))
                        ->body(__('S-au eliminat :count înregistrări orfane.', ['count' => $deleted]))
                        ->success()
                        ->send();
                }),
            ])
                ->label(__('Întreținere'))
                ->icon('heroicon-o-wrench-screwdriver')
                ->color('gray')
                ->button(),
        ];
    }

    /**
     * Compress uncompressed images in the library
     */
    protected function compressImages(?int $marketplaceId, array $options): void
    {
        $quality = (int) ($options['quality'] ?? 80);
        $maxDimension = !empty($options['max_dimension']) ? (int) $options['max_dimension'] : null;

        $service = new ImageCompressionService();
        $service->quality($quality);

        if ($maxDimension) {
            $service->maxDimension($maxDimension);
        }

        // Get uncompressed images
        $images = MediaLibrary::query()
            ->where('marketplace_client_id', $marketplaceId)
            ->where('mime_type', 'LIKE', 'image/%')
            ->where(function ($q) {
                $q->whereNull('metadata')
                    ->orWhereRaw(
                        DB::getDriverName() === 'pgsql'
                            ? "metadata->>'compressed_at' IS NULL"
                            : "JSON_EXTRACT(metadata, '$.compressed_at') IS NULL"
                    );
            })
            ->get();

        if ($images->isEmpty()) {
            Notification::make()
                ->title(__('Fără Imagini de Comprimat'))
                ->body(__('Toate imaginile au fost deja compresate.'))
                ->info()
                ->send();
            return;
        }

        $results = $service->compressMany($images);
        $stats = ImageCompressionService::getStatistics($results);

        Notification::make()
            ->title(__('Compresie Completă'))
            ->body(__('Procesate: :ok/:total. Spațiu salvat: :saved (:percent%)', ['ok' => $stats['successful'], 'total' => $stats['total_processed'], 'saved' => $stats['total_saved_human'], 'percent' => $stats['total_saved_percentage']]))
            ->success()
            ->send();
    }

    /**
     * Scan storage directory for media files
     */
    protected function scanStorageForMedia(?int $marketplaceId): void
    {
        $disk = Storage::disk('public');

        // Directories to scan - includes marketplace-specific and common directories
        $dirsToScan = [
            'marketplace/' . ($marketplaceId ?? 'default'),
            'events',
            'artists',
            'venues',
            'products',
            'blog',
            'gallery',
            'documents',
            'uploads',
            'images',
            'media',
        ];

        $files = [];
        foreach ($dirsToScan as $dir) {
            if ($disk->exists($dir)) {
                $files = array_merge($files, $disk->allFiles($dir));
            }
        }

        $added = 0;
        $claimed = 0;
        $skipped = 0;

        // Get existing paths with their marketplace_client_id
        $existingMedia = MediaLibrary::where('disk', 'public')
            ->select('id', 'path', 'marketplace_client_id')
            ->get()
            ->keyBy('path');

        foreach ($files as $filePath) {
            // Skip hidden files and system files
            if (str_starts_with(basename($filePath), '.')) {
                continue;
            }

            // Check if file already exists in library
            if (isset($existingMedia[$filePath])) {
                $existing = $existingMedia[$filePath];

                // If file has no marketplace_client_id, claim it for this marketplace
                if ($existing->marketplace_client_id === null && $marketplaceId !== null) {
                    $existing->update(['marketplace_client_id' => $marketplaceId]);
                    $claimed++;
                } else {
                    $skipped++;
                }
                continue;
            }

            // Check if it's a media file
            try {
                $mimeType = $disk->mimeType($filePath);

                // Only add images, videos, and documents
                $isMedia = str_starts_with($mimeType, 'image/')
                    || str_starts_with($mimeType, 'video/')
                    || in_array($mimeType, [
                        'application/pdf',
                        'application/msword',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'text/plain',
                        'text/csv',
                    ]);

                if (!$isMedia) {
                    continue;
                }

                // Detect collection from path
                $collection = $this->detectCollectionFromPath($filePath);

                MediaLibrary::createFromPath(
                    path: $filePath,
                    disk: 'public',
                    collection: $collection,
                    marketplaceClientId: $marketplaceId
                );
                $added++;
            } catch (\Throwable $e) {
                // Skip files that can't be processed
                \Illuminate\Support\Facades\Log::warning("Could not process file {$filePath}: " . $e->getMessage());
            }
        }

        $message = __('S-au adăugat :count fișier(e) noi.', ['count' => $added]);
        if ($claimed > 0) {
            $message .= ' ' . __('S-au revendicat :count fișier(e) orfane.', ['count' => $claimed]);
        }
        $message .= ' ' . __('S-au ignorat :count fișier(e) existente.', ['count' => $skipped]);

        Notification::make()
            ->title(__('Scanare Completă'))
            ->body($message)
            ->success()
            ->send();
    }

    /**
     * Detect collection name from file path
     */
    protected function detectCollectionFromPath(string $path): ?string
    {
        $pathLower = strtolower($path);

        if (str_contains($pathLower, '/events/') || str_starts_with($pathLower, 'events/')) {
            return 'events';
        }
        if (str_contains($pathLower, '/artists/') || str_starts_with($pathLower, 'artists/')) {
            return 'artists';
        }
        if (str_contains($pathLower, '/venues/') || str_starts_with($pathLower, 'venues/')) {
            return 'venues';
        }
        if (str_contains($pathLower, '/products/') || str_starts_with($pathLower, 'products/')) {
            return 'products';
        }
        if (str_contains($pathLower, '/blog/') || str_starts_with($pathLower, 'blog/')) {
            return 'blog';
        }
        if (str_contains($pathLower, '/gallery/') || str_starts_with($pathLower, 'gallery/')) {
            return 'gallery';
        }
        if (str_contains($pathLower, '/documents/') || str_starts_with($pathLower, 'documents/')) {
            return 'documents';
        }

        return 'uploads';
    }

    protected function getHeaderWidgets(): array
    {
        return [
            MediaLibraryStatsWidget::class,
        ];
    }
}
