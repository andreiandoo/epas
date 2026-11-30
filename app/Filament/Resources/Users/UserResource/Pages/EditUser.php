<?php

namespace App\Filament\Resources\Users\UserResource\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Hash;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = $this->guardRole($data, $this->record);

        if (!empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        return $data;
    }

    /** Admin and Super Admin roles can only be given by a super admin. */
    protected function guardRole(array $data, ?\App\Models\User $record = null): array
    {
        $actor = auth()->user();
        $newRole = $data['role'] ?? null;
        $privileged = ['super-admin', 'admin'];

        if ($newRole !== null && in_array($newRole, $privileged, true)
            && ($record === null || $record->role !== $newRole)
            && ! $actor?->isSuperAdmin()) {
            abort(403, 'Only a super admin can grant this role.');
        }

        // Nobody changes their own role from this form.
        if ($record !== null && (int) $record->id === (int) $actor?->id) {
            unset($data['role']);
        }

        return $data;
    }
}
