<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Who did what in the staff panel (Settings → System Logs). Append-only: there
 * is deliberately no endpoint that edits or deletes entries.
 */
class AuditLog extends Model
{
    public $timestamps = false; // only created_at

    protected $fillable = ['user_id', 'user_name', 'role', 'action', 'details', 'ip', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** action → label on the System Logs page. */
    const ACTIONS = [
        'login'    => 'User Login',
        'failed'   => 'Failed Login',
        'logout'   => 'User Logout',
        'validate' => 'Validated Report',
        'reject'   => 'Rejected Report',
        'assign'   => 'Assigned Report',
        'update'   => 'Status Updated',
        'priority' => 'Priority Changed',
        'photo'    => 'After Photo',
        'user'     => 'User Account',
        'password' => 'Password Changed',
        'office'   => 'Office Changed',
        'category' => 'Category Changed',
        'announcement' => 'Announcement',
        'settings' => 'Settings Changed',
        'export'   => 'Data Export',
    ];

    /**
     * Record an action by the signed-in staff user (or $user). Never put a
     * password or token in $details. A logging problem is reported but never
     * breaks the action itself.
     */
    public static function record(string $action, string $details, ?User $user = null, ?string $name = null): void
    {
        try {
            $actor = $user ?? request()->user();
            $actor = $actor instanceof User ? $actor : null;

            static::create([
                'user_id'    => $actor?->id,
                'user_name'  => Str::limit($actor?->name ?? $name ?? 'Unknown', 117),
                'role'       => $actor?->role,
                'action'     => $action,
                'details'    => Str::limit($details, 497),
                'ip'         => request()->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** The log entry for a report status change. */
    public static function recordStatus(CitizenReport $report): void
    {
        $ref = $report->reference_number;

        match ($report->status) {
            CitizenReport::STATUS_APPROVED => static::record('validate', "Approved report {$ref}"),
            CitizenReport::STATUS_REJECTED => static::record('reject', "Rejected report {$ref}"),
            default => static::record('update', "Report {$ref}: status set to {$report->status}"),
        };
    }

    public function toApiArray(): array
    {
        return [
            'id'      => $this->id,
            'at'      => $this->created_at?->toIso8601String(),
            'user'    => $this->user_name,
            'role'    => $this->role,
            'action'  => $this->action,
            'label'   => self::ACTIONS[$this->action] ?? $this->action,
            'details' => $this->details,
            'ip'      => $this->ip,
        ];
    }
}
