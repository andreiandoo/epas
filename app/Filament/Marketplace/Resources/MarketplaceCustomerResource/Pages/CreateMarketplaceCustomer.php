<?php

namespace App\Filament\Marketplace\Resources\MarketplaceCustomerResource\Pages;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\MarketplaceCustomerResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMarketplaceCustomer extends CreateRecord
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    use HasMarketplaceContext;

    protected static string $resource = MarketplaceCustomerResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $marketplace = $this->getMarketplaceClient();
        $data['marketplace_client_id'] = $marketplace->id;
        $data['status'] = $data['status'] ?? 'active';

        // The password fields are not dehydrated, so read the raw form state.
        // The model's 'hashed' cast hashes it on save. Optional: no password = guest-style customer.
        $plain = $this->data['new_password'] ?? null;
        if (is_string($plain) && $plain !== '') {
            $data['password'] = $plain;
            $data['wp_password_hash'] = null;
        }
        unset($data['new_password'], $data['new_password_confirmation']);

        return $data;
    }
}
