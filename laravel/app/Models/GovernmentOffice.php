<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GovernmentOffice extends Model
{
    protected $table = 'government_offices';

    protected $fillable = [
        'name',
        'abbreviation',
        'phone',
        'email',
        'address',
        'handles',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active'  => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    // ── Relationships ──────────────────────────────────────────────────────

    public function reports(): HasMany
    {
        return $this->hasMany(CitizenReport::class, 'assigned_office_id');
    }

    /** Has a staff login role (ceo → CEO, cenro → CENRO)? */
    public function isStaffed(): bool
    {
        return in_array($this->abbreviation, CitizenReport::OFFICE_ROLES, true);
    }

    // Rules shared by the panel's API and the Blade admin: null = allowed,
    // otherwise the reason to show.

    public function openReports(): int
    {
        return $this->reports()->whereIn('status', CitizenReport::OFFICE_OPEN_STATUSES)->count();
    }

    public function deactivationRefusal(): ?string
    {
        $open = $this->openReports();

        return $open === 0 ? null
            : "{$this->abbreviation} still has {$open} unresolved report" . ($open === 1 ? '' : 's') . '. Resolve them first.';
    }

    public function codeRefusal(?string $code): ?string
    {
        // The code ties a staffed office to its login role and its reports.
        if ($this->isStaffed() && $code !== null && $code !== $this->abbreviation) {
            return 'The code of an office with a staff login cannot be changed.';
        }
        // …and no other office may take that code over.
        if (! $this->isStaffed() && in_array($code, CitizenReport::OFFICE_ROLES, true)) {
            return 'That code belongs to an office with a staff login.';
        }

        return null;
    }

    /** Can reports be assigned to it? */
    public function isAssignable(): bool
    {
        return $this->is_active && $this->isStaffed();
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * Returns handles as an array — the Flutter app expects List<String>.
     * e.g. 'Infrastructure' → ['Infrastructure']
     *      'Both'           → ['Infrastructure', 'Environment']
     */
    public function getHandlesListAttribute(): array
    {
        return match ($this->handles) {
            'Infrastructure' => ['Infrastructure'],
            'Environment'    => ['Environment'],
            'Both'           => ['Infrastructure', 'Environment'],
            default          => [],
        };
    }

    /**
     * Build the API response shape expected by the Flutter GovernmentOffice model.
     */
    public function toApiArray(): array
    {
        return [
            'id'            => (string) $this->id,
            'name'          => $this->name,
            'abbreviation'  => $this->abbreviation,
            'handles'       => $this->handles_list,
            'contactNumber' => $this->phone ?? '',
            'email'         => $this->email,
            'address'       => $this->address,
        ];
    }
}
