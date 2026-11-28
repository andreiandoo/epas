<?php

namespace App\Filament\Marketplace\Resources\TaxRegistryResource\Pages;

use App\Filament\Marketplace\Resources\TaxRegistryResource;
use App\Models\MarketplaceTaxRegistry;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListTaxRegistries extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = TaxRegistryResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): \Illuminate\Contracts\Support\Htmlable|string
    {
        return $this->listHeading(__('Registre fiscale'));
    }

    public function getTabs(): array
    {
        $count = fn (?bool $active = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($active !== null, fn ($q) => $q->where('is_active', $active))
            ->count();
        $tab = \Filament\Schemas\Components\Tabs\Tab::class;

        return [
            'all' => $tab::make(__('Toate'))->badge($count()),
            'active' => $tab::make(__('Active'))
                ->modifyQueryUsing(fn ($query) => $query->where('is_active', true))
                ->badge($count(true))
                ->badgeColor('success'),
            'inactive' => $tab::make(__('Inactive'))
                ->modifyQueryUsing(fn ($query) => $query->where('is_active', false))
                ->badge($count(false)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([
                Actions\Action::make('reports')
                    ->label(__('Rapoarte'))
                    ->icon('heroicon-o-table-cells')
                    ->url(\App\Filament\Marketplace\Pages\TaxRegistryReports::getUrl()),
                $this->downloadTemplateAction(),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button(),

            $this->importCsvAction(),

            Actions\CreateAction::make()
                ->label(__('Registru nou'))
                ->icon('heroicon-m-plus'),
        ];
    }

    protected function downloadTemplateAction(): Actions\Action
    {
        return
            Actions\Action::make('downloadTemplate')
                ->label(__('Descarcă Template CSV'))
                ->icon('heroicon-o-arrow-down-tray')
                ->action(function (): StreamedResponse {
                    return response()->streamDownload(function () {
                        $header = ['name', 'subname', 'country', 'county', 'city', 'commune', 'address', 'directions', 'phone', 'email', 'email2', 'website_url', 'cif', 'iban', 'siruta_code', 'is_active'];
                        $example = ['SC Exemplu SRL', 'Departament Vanzari', 'Romania', 'București', 'București', '', 'Str. Exemplu nr. 1', 'Etaj 2, intrarea B', '0721000000', 'contact@exemplu.ro', 'financiar@exemplu.ro', 'https://exemplu.ro', 'RO12345678', 'RO49AAAA1B31007593840000', '123456', '1'];

                        $out = fopen('php://output', 'w');
                        // UTF-8 BOM for Excel compatibility
                        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
                        // PHP 8.4 deprecates the implicit $escape default —
                        // pass the historical args explicitly so the template
                        // download stays warning-free.
                        fputcsv($out, $header, ',', '"', '\\');
                        fputcsv($out, $example, ',', '"', '\\');
                        fclose($out);
                    }, 'tax-registry-template.csv', [
                        'Content-Type' => 'text/csv; charset=UTF-8',
                    ]);
                });
    }

    protected function importCsvAction(): Actions\Action
    {
        return
            Actions\Action::make('importCsv')
                ->label(__('Import CSV'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('info')
                ->form([
                    Forms\Components\FileUpload::make('csv_file')
                        ->label(__('Fișier CSV'))
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])
                        ->required()
                        ->disk('local')
                        ->directory('temp-imports')
                        ->helperText(__('Coloane acceptate: name, subname, country, county, city, commune, address, directions, phone, email, email2, website_url, cif, iban, siruta_code, is_active. Câmpul CIF este folosit ca identificator unic.')),

                    Forms\Components\Toggle::make('overwrite')
                        ->label(__('Suprascrie înregistrările existente (pe baza CIF)'))
                        ->default(true)
                        ->helperText(__('Dacă este activ, intrările existente cu același CIF vor fi actualizate cu datele din CSV.')),
                ])
                ->action(function (array $data): void {
                    $this->importCsvData($data);
                });
    }

    protected function importCsvData(array $data): void
    {
        $marketplace = TaxRegistryResource::getMarketplaceClient();
        if (!$marketplace) {
            Notification::make()->title(__('Marketplace nu a fost găsit.'))->danger()->send();
            return;
        }

        $csvFile = $data['csv_file'] ?? null;
        if (is_array($csvFile)) {
            $csvFile = reset($csvFile);
        }
        if (! is_string($csvFile) || $csvFile === '') {
            Notification::make()->title(__('Nu a fost încărcat niciun fișier CSV.'))->danger()->send();
            return;
        }

        $filePath = storage_path('app/private/' . $csvFile);
        if (!file_exists($filePath)) {
            // Try without 'private/' prefix
            $filePath = storage_path('app/' . $csvFile);
        }

        if (!file_exists($filePath)) {
            Notification::make()->title(__('Fișierul CSV nu a fost găsit.'))->danger()->send();
            return;
        }

        $overwrite = $data['overwrite'] ?? true;

        $handle = fopen($filePath, 'r');
        if (!$handle) {
            Notification::make()->title(__('Nu s-a putut deschide fișierul CSV.'))->danger()->send();
            return;
        }

        // Read header row
        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if (!$header) {
            fclose($handle);
            Notification::make()->title(__('Fișierul CSV este gol.'))->danger()->send();
            return;
        }

        // Clean BOM from first column header
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        $header = array_map('trim', array_map('strtolower', $header));

        $allowedColumns = ['name', 'subname', 'country', 'county', 'city', 'commune', 'address', 'directions', 'phone', 'email', 'email2', 'website_url', 'cif', 'iban', 'siruta_code', 'is_active'];
        $headerMap = [];
        foreach ($header as $index => $col) {
            if (in_array($col, $allowedColumns)) {
                $headerMap[$col] = $index;
            }
        }

        if (!isset($headerMap['cif'])) {
            fclose($handle);
            Notification::make()
                ->title(__('Coloana CIF lipsește din fișierul CSV.'))
                ->body('Coloanele găsite: ' . implode(', ', $header))
                ->danger()
                ->send();
            return;
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $lineNumber = 1;

        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $lineNumber++;

            // Skip empty rows
            if (empty(array_filter($row))) {
                continue;
            }

            $getValue = fn (string $col) => isset($headerMap[$col]) ? trim($row[$headerMap[$col]] ?? '') : '';

            $cif = $getValue('cif');
            if (empty($cif)) {
                $skipped++;
                continue;
            }

            $rowData = [
                'marketplace_client_id' => $marketplace->id,
                'name' => $getValue('name') ?: null,
                'subname' => $getValue('subname') ?: null,
                'country' => $getValue('country') ?: 'Romania',
                'county' => $getValue('county') ?: null,
                'city' => $getValue('city') ?: null,
                'commune' => $getValue('commune') ?: null,
                'address' => $getValue('address') ?: null,
                'directions' => $getValue('directions') ?: null,
                'phone' => $getValue('phone') ?: null,
                'email' => $getValue('email') ?: null,
                'email2' => $getValue('email2') ?: null,
                'website_url' => $getValue('website_url') ?: null,
                'cif' => $cif,
                'iban' => $getValue('iban') ?: null,
                'siruta_code' => $getValue('siruta_code') ?: null,
                'is_active' => in_array(strtolower($getValue('is_active')), ['1', 'true', 'yes', 'da'], true),
            ];

            // Check if entry with this CIF exists for this marketplace
            $existing = MarketplaceTaxRegistry::where('marketplace_client_id', $marketplace->id)
                ->where('cif', $cif)
                ->first();

            if ($existing) {
                if ($overwrite) {
                    $existing->update($rowData);
                    $updated++;
                } else {
                    $skipped++;
                }
            } else {
                MarketplaceTaxRegistry::create($rowData);
                $created++;
            }
        }

        fclose($handle);

        // Clean up the uploaded file
        @unlink($filePath);

        Notification::make()
            ->title(__('Import finalizat'))
            ->body("Create: {$created} | Actualizate: {$updated} | Ignorate: {$skipped}")
            ->success()
            ->send();

        Log::channel('marketplace')->info('Tax Registry CSV import completed', [
            'marketplace_id' => $marketplace->id,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
    }
}
