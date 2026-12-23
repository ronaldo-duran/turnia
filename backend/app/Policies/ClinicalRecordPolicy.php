<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ClinicalRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Vets write and sign; owners and vets read. Reception and staff see nothing clinical. */
final class ClinicalRecordPolicy extends RolePolicy
{
    protected function readers(): array
    {
        return [UserRole::Owner, UserRole::Vet];
    }

    protected function writers(): array
    {
        return [UserRole::Vet];
    }

    public function viewAny(User $user): bool
    {
        return parent::viewAny($user) && $this->enabled($user);
    }

    public function create(User $user): bool
    {
        return parent::create($user) && $this->enabled($user);
    }

    /** Only the author edits a draft; nobody edits a signed record. */
    public function update(User $user, Model $model): bool
    {
        return parent::update($user, $model) && $model instanceof ClinicalRecord
            && ! $model->isSigned() && $model->author_user_id === $user->id;
    }

    public function sign(User $user, ClinicalRecord $record): bool
    {
        return $this->update($user, $record);
    }

    public function addAddendum(User $user, ClinicalRecord $record): bool
    {
        return $this->create($user) && $this->sameTenant($user, $record) && $record->isSigned();
    }

    private function enabled(User $user): bool
    {
        return $user->tenant?->hasClinicalRecords() ?? false;
    }
}
