<?php

namespace App\Models;

use App\Support\ReportPhoto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class CitizenReport extends Model
{
    protected $table = 'citizen_reports';

    protected $fillable = [
        'reference_number',
        'citizen_id',
        'category',
        'concern',
        'description',
        'street',
        'purok',
        'barangay',
        'city',
        'province',
        'landmark',
        'lat',
        'lng',
        'severity',
        'priority',
        'condition_tags',
        'photo_url',
        'photo_urls',
        'after_photo_url',
        'status',
        'assigned_office_id',
        'assigned_at',
        'resolved_at',
        'is_public',
    ];

    /** Photo addresses follow the address the device is using (ReportPhoto::publicUrl). */
    protected function photoUrl(): Attribute
    {
        return Attribute::get(fn (?string $value) => ReportPhoto::publicUrl($value));
    }

    protected function afterPhotoUrl(): Attribute
    {
        return Attribute::get(fn (?string $value) => ReportPhoto::publicUrl($value));
    }

    protected function casts(): array
    {
        return [
            'lat'         => 'float',
            'lng'         => 'float',
            'is_public'   => 'boolean',
            'photo_urls'      => 'array',
            'condition_tags'  => 'array',
            'assigned_at' => 'datetime',
            'resolved_at' => 'datetime',
            'created_at'  => 'datetime',
            'updated_at'  => 'datetime',
        ];
    }

    // ── Status constants (match Flutter app exactly) ───────────────────────
    const STATUS_SUBMITTED          = 'Submitted';
    const STATUS_PENDING_VALIDATION = 'Pending Validation';
    const STATUS_APPROVED           = 'Approved';
    const STATUS_ASSIGNED           = 'Assigned to Office';
    const STATUS_IN_PROGRESS        = 'In Progress';
    const STATUS_RESOLVED           = 'Resolved';
    const STATUS_REJECTED           = 'Rejected';

    const STATUS_ORDER = [
        self::STATUS_SUBMITTED,
        self::STATUS_PENDING_VALIDATION,
        self::STATUS_APPROVED,
        self::STATUS_ASSIGNED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_RESOLVED,
        self::STATUS_REJECTED,
    ];

    /**
     * Statuses an admin may reject from. Rejection is only possible before a
     * report is handed to an office — afterwards the fix is a reassignment,
     * not a rejection.
     */
    const REJECTABLE_STATUSES = [
        self::STATUS_SUBMITTED,
        self::STATUS_PENDING_VALIDATION,
    ];

    /**
     * Allowed status transitions (from → [to …]). Enforced by transitionTo(),
     * so no caller — API, Blade, office pages — can move a report backwards
     * or skip validation. 'Assigned to Office' additionally requires an
     * assigned office (set by the assign actions). Resolved/Rejected are final.
     */
    const TRANSITIONS = [
        self::STATUS_SUBMITTED          => [self::STATUS_PENDING_VALIDATION, self::STATUS_APPROVED, self::STATUS_REJECTED],
        self::STATUS_PENDING_VALIDATION => [self::STATUS_APPROVED, self::STATUS_REJECTED],
        self::STATUS_APPROVED           => [self::STATUS_ASSIGNED],
        self::STATUS_ASSIGNED           => [self::STATUS_IN_PROGRESS, self::STATUS_RESOLVED],
        self::STATUS_IN_PROGRESS        => [self::STATUS_RESOLVED],
        self::STATUS_RESOLVED           => [],
        self::STATUS_REJECTED           => [],
    ];

    /** Status → the Settings switch that controls its citizen notification. */
    const NOTIFY_SETTINGS = [
        self::STATUS_PENDING_VALIDATION => 'notify_pending',
        self::STATUS_APPROVED           => 'notify_validated',
        self::STATUS_REJECTED           => 'notify_validated',
        self::STATUS_ASSIGNED           => 'notify_assigned',
        self::STATUS_IN_PROGRESS        => 'notify_in_progress',
        self::STATUS_RESOLVED           => 'notify_resolved',
    ];

    /** The only report categories: CEO handles the first, CENRO the second. */
    const CATEGORIES = ['Infrastructure', 'Environment'];

    /** Statuses in which an office still has work to do. */
    const OFFICE_OPEN_STATUSES = [self::STATUS_ASSIGNED, self::STATUS_IN_PROGRESS];

    /** Same concern within this distance = possible duplicate. */
    const DUPLICATE_RADIUS_M = 100;

    /** Maximum citizen-submitted photos displayed/stored per report. */
    const MAX_PHOTOS = 3;

    /** Office role → government_offices.abbreviation. */
    const OFFICE_ROLES = ['ceo' => 'CEO', 'cenro' => 'CENRO'];

    /**
     * Official 26 barangays of Digos City (PSA 2020 / PhilAtlas). Single
     * source of truth for server-side validation; keep in sync with
     * AppStrings.barangays in the Flutter app.
     */
    const BARANGAYS = [
        'Aplaya', 'Balabag', 'Binaton', 'Cogon', 'Colorado', 'Dawis',
        'Dulangan', 'Goma', 'Igpit', 'Kapatagan', 'Kiagot', 'Lungag',
        'Mahayahay', 'Matti', 'Ruparan', 'San Agustin', 'San Jose',
        'San Miguel', 'San Roque', 'Sinawilan', 'Soong', 'Tiguman',
        'Tres de Mayo', 'Zone 1 (Pob.)', 'Zone 2 (Pob.)', 'Zone 3 (Pob.)',
    ];

    // ── Access scope ───────────────────────────────────────────────────────

    /**
     * Reports a staff user may see: office staff (ceo/cenro) only see reports
     * assigned to their own office; the super admin sees everything. Use it
     * for EVERY staff read (lists, detail, map, counts) — previously only the
     * list endpoint applied it, so office staff could open any report.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        $abbr = static::officeAbbreviationFor($user);

        if ($abbr !== null) {
            $query->whereHas('assignedOffice', fn ($q) => $q->where('abbreviation', $abbr));
        } elseif (! $user || $user->role !== 'super_admin') {
            $query->whereRaw('1 = 0'); // unknown role: nothing
        }

        return $query;
    }

    public static function officeAbbreviationFor(?User $user): ?string
    {
        return $user ? (self::OFFICE_ROLES[$user->role] ?? null) : null;
    }

    public function canTransitionTo(string $newStatus): bool
    {
        if (! in_array($newStatus, self::TRANSITIONS[$this->status] ?? [], true)) {
            return false;
        }

        return $newStatus !== self::STATUS_ASSIGNED || $this->assigned_office_id !== null;
    }

    /**
     * Status counts in ONE grouped query (was 7-8 COUNT queries per call, and
     * every dashboard missed a different status). Keys are stable for the
     * admin/Blade dashboards.
     */
    public static function statusCounts(?User $user = null): array
    {
        $query = static::query();
        if ($user) {
            $query->visibleTo($user);
        }

        $byStatus = $query->selectRaw('status, COUNT(*) AS c')->groupBy('status')->pluck('c', 'status');
        $get = fn (string $s) => (int) ($byStatus[$s] ?? 0);

        return [
            'total'              => (int) $byStatus->sum(),
            'submitted'          => $get(self::STATUS_SUBMITTED),
            'pending_validation' => $get(self::STATUS_PENDING_VALIDATION),
            'approved'           => $get(self::STATUS_APPROVED),
            'assigned'           => $get(self::STATUS_ASSIGNED),
            'in_progress'        => $get(self::STATUS_IN_PROGRESS),
            'resolved'           => $get(self::STATUS_RESOLVED),
            'rejected'           => $get(self::STATUS_REJECTED),
        ];
    }

    // ── Target time (Settings → General) ───────────────────────────────────

    /**
     * End of the due day in Philippine time: assigned on the 1st with a target
     * of 7 days = due on the 8th, until midnight.
     *
     * @param array{High: int, Medium: int, Low: int} $targets Setting::targetDays()
     */
    public function dueAt(array $targets): ?\Carbon\CarbonInterface
    {
        return $this->assigned_at?->copy()
            ->timezone(config('app.report_timezone', 'Asia/Manila'))
            ->addDays($targets[$this->priority] ?? $targets['Medium'])
            ->endOfDay();
    }

    /** Calendar days past due; 0 when not overdue. Only applies to pending reports. */
    public function overdueDays(array $targets): int
    {
        // Only Submitted / Pending Validation reports are considered overdue here.
        // Overdue = submitted more than 1 full day ago and still unreviewed.
        if (! in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_PENDING_VALIDATION], true)) {
            return 0;
        }

        if ($this->created_at === null) {
            return 0;
        }

        $tz = config('app.report_timezone', 'Asia/Manila');
        $days = (int) round(
            now($tz)->startOfDay()
                ->diffInDays($this->created_at->timezone($tz)->startOfDay())
        );

        return max(0, $days - 1); // overdue starting the 2nd day
    }

    // ── Possible duplicates ────────────────────────────────────────────────

    public function hasLocation(): bool
    {
        return $this->lat !== null && $this->lng !== null && ! ($this->lat == 0 && $this->lng == 0);
    }

    /**
     * The pin shown to the public (community map, no sign-in): moved 30-60 m
     * in a fixed direction, so a reporter's exact spot (often their house)
     * is not published. The move comes from the spot itself (rounded to
     * about 11 m) and the app's secret key, so every report from one spot
     * is moved the same way and averaging them gives nothing away; each
     * report then gets up to 8 m of its own so they do not sit exactly on
     * top of each other. The same on every load (the pin does not jump),
     * and it cannot be undone from the source code. Staff and the citizen's
     * own reports keep the exact point. [null, null] when there is no
     * location.
     *
     * @return array{0: ?float, 1: ?float}
     */
    public function publicPoint(): array
    {
        if (! $this->hasLocation()) {
            return [$this->lat, $this->lng];
        }

        $key = (string) config('app.key');
        $spot = sprintf('%.4f,%.4f', $this->lat, $this->lng);
        [$dLat, $dLng] = $this->offset(hash_hmac('sha256', 'public-pin:' . $spot, $key, true), 30, 60);
        [$sLat, $sLng] = $this->offset(hash_hmac('sha256', 'public-pin-spread:' . $this->id, $key, true), 0, 8);

        return [round($this->lat + $dLat + $sLat, 6), round($this->lng + $dLng + $sLng, 6)];
    }

    /**
     * A move of $min-$max metres in a direction taken from the hash bytes,
     * as [degrees of latitude, degrees of longitude] at this report's spot.
     *
     * @return array{0: float, 1: float}
     */
    private function offset(string $hash, float $min, float $max): array
    {
        $angle = (unpack('N', substr($hash, 0, 4))[1] / 0xFFFFFFFF) * 2 * M_PI;
        $metres = $min + (unpack('N', substr($hash, 4, 4))[1] / 0xFFFFFFFF) * ($max - $min);

        return [
            $metres * cos($angle) / 111_320,
            $metres * sin($angle) / (111_320 * max(0.01, cos(deg2rad($this->lat)))),
        ];
    }

    /** Distance in metres (haversine). Both reports need a location. */
    public function metresTo(self $other): float
    {
        [$a, $b] = [deg2rad($this->lat), deg2rad($other->lat)];
        $h = sin(($b - $a) / 2) ** 2 + cos($a) * cos($b) * sin(deg2rad($other->lng - $this->lng) / 2) ** 2;

        return 2 * 6371000 * asin(min(1, sqrt($h)));
    }

    /**
     * Up to 3 citizen-submitted photo URLs normalized for the current request host.
     *
     * @return array<int, string>
     */
    public function imageUrls(): array
    {
        $raw = [];
        if (is_array($this->photo_urls)) {
            $raw = $this->photo_urls;
        }
        $primary = $this->getRawOriginal('photo_url');
        if (is_string($primary) && $primary !== '') {
            array_unshift($raw, $primary);
        }

        $out = [];
        foreach ($raw as $item) {
            if (! is_string($item) || trim($item) === '') {
                continue;
            }
            $url = ReportPhoto::publicUrl(trim($item));
            if ($url && ! in_array($url, $out, true)) {
                $out[] = $url;
                if (count($out) >= self::MAX_PHOTOS) {
                    break;
                }
            }
        }

        return $out;
    }

    /** Complete incident address built from available fields without inventing data. */
    public function fullAddress(): string
    {
        $parts = array_filter([
            trim((string) $this->street),
            trim((string) $this->purok),
            trim((string) $this->barangay),
            trim((string) $this->city),
        ], fn (string $v) => $v !== '');

        return implode(', ', $parts);
    }

    /** Newly submitted reports (status Submitted or created within the last 24h while awaiting review). */
    public function isNewReport(): bool
    {
        if ($this->status === self::STATUS_SUBMITTED) {
            return true;
        }

        return $this->status === self::STATUS_PENDING_VALIDATION
            && $this->created_at !== null
            && $this->created_at->gte(now()->subHours(24));
    }

    /** Normalize an address component for compatible comparison across reports. */
    public static function normalizeAddressPart(?string $value, string $kind): string
    {
        $s = mb_strtolower(trim((string) $value));
        if ($s === '') {
            return '';
        }

        $s = preg_replace('/[.,#]+/u', ' ', $s) ?? $s;
        $s = preg_replace('/\s+/u', ' ', trim($s)) ?? $s;

        if ($kind === 'barangay') {
            $s = preg_replace('/^(?:barangay|brgy)\s+/u', '', $s) ?? $s;
        } elseif ($kind === 'purok') {
            $s = preg_replace('/^(?:purok|prk)\s+/u', '', $s) ?? $s;
        } elseif ($kind === 'street') {
            $map = [
                '/\bst\b/u'   => 'street',
                '/\bave\b/u'  => 'avenue',
                '/\brd\b/u'   => 'road',
                '/\bext\b/u'  => 'extension',
                '/\bblvd\b/u' => 'boulevard',
                '/\bdr\b/u'   => 'drive',
                '/\bln\b/u'   => 'lane',
            ];
            $s = preg_replace(array_keys($map), array_values($map), $s) ?? $s;
        }

        return preg_replace('/\s+/u', ' ', trim($s)) ?? $s;
    }

    /**
     * Check whether street, purok, and barangay are compatible using available data.
     * Missing fields on either side do not disqualify a nearby match.
     */
    public function isAddressCompatibleWith(self $other): bool
    {
        $b1 = self::normalizeAddressPart($this->barangay, 'barangay');
        $b2 = self::normalizeAddressPart($other->barangay, 'barangay');
        if ($b1 !== '' && $b2 !== '' && $b1 !== $b2) {
            return false;
        }

        $p1 = self::normalizeAddressPart($this->purok, 'purok');
        $p2 = self::normalizeAddressPart($other->purok, 'purok');
        if ($p1 !== '' && $p2 !== '' && $p1 !== $p2 && ! str_contains($p1, $p2) && ! str_contains($p2, $p1)) {
            return false;
        }

        $s1 = self::normalizeAddressPart($this->street, 'street');
        $s2 = self::normalizeAddressPart($other->street, 'street');
        if ($s1 !== '' && $s2 !== '' && $s1 !== $s2 && ! str_contains($s1, $s2) && ! str_contains($s2, $s1)) {
            return false;
        }

        return true;
    }

    public function isNearbyTo(self $other): bool
    {
        return $this->hasLocation()
            && $other->hasLocation()
            && $this->metresTo($other) <= self::DUPLICATE_RADIUS_M
            && $this->isAddressCompatibleWith($other);
    }

    public function isSimilarTo(self $other): bool
    {
        return $this->category === $other->category
            && mb_strtolower(trim($this->concern)) === mb_strtolower(trim($other->concern))
            && $this->isNearbyTo($other);
    }

    /**
     * Active reports within 100 m and compatible street/purok/barangay.
     * Distinguishes 'potential_duplicate' (same category & concern) from 'nearby'.
     *
     * @return \Illuminate\Support\Collection<int, array{report: self, distance: int, relation_type: string}>
     */
    public function relatedReports(bool $includeNearby = true): \Illuminate\Support\Collection
    {
        if (! $this->hasLocation()) {
            return collect();
        }

        // A box slightly larger than the radius hits cr_coords_idx; exact
        // Haversine + address compatibility is checked in memory below.
        $dLat = self::DUPLICATE_RADIUS_M / 110000;
        $dLng = $dLat / max(0.01, cos(deg2rad($this->lat)));

        $query = static::with(['assignedOffice', 'citizen'])
            ->whereKeyNot($this->getKey())
            ->where('status', self::STATUS_IN_PROGRESS)
            ->where('category', $this->category)
            ->whereBetween('lat', [$this->lat - $dLat, $this->lat + $dLat])
            ->whereBetween('lng', [$this->lng - $dLng, $this->lng + $dLng]);

        return $query->get()
            ->filter(fn (self $o) => $this->isNearbyTo($o))
            ->map(function (self $o) {
                $isDuplicate = $this->isSimilarTo($o);

                return [
                    'report'        => $o,
                    'distance'      => (int) round($this->metresTo($o)),
                    'relation_type' => $isDuplicate ? 'potential_duplicate' : 'nearby',
                ];
            })
            ->filter(fn (array $m) => $includeNearby || $m['relation_type'] === 'potential_duplicate')
            ->sortBy([
                fn (array $a, array $b) => ($a['relation_type'] === 'potential_duplicate' ? 0 : 1)
                    <=> ($b['relation_type'] === 'potential_duplicate' ? 0 : 1),
                fn (array $a, array $b) => $a['distance'] <=> $b['distance'],
            ])
            ->values();
    }

    /**
     * Unfinished reports of the same concern close to this one, nearest first.
     *
     * @return \Illuminate\Support\Collection<int, array{report: self, distance: int}>
     */
    public function possibleDuplicates(): \Illuminate\Support\Collection
    {
        return $this->relatedReports(false)
            ->map(fn (array $m) => ['report' => $m['report'], 'distance' => $m['distance']]);
    }

    // ── Relationships ──────────────────────────────────────────────────────

    public function citizen(): BelongsTo
    {
        return $this->belongsTo(Citizen::class, 'citizen_id');
    }

    public function assignedOffice(): BelongsTo
    {
        return $this->belongsTo(GovernmentOffice::class, 'assigned_office_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ReportActivity::class, 'citizen_report_id')
                    ->orderBy('created_at', 'asc');
    }

    public function citizenNotifications(): HasMany
    {
        return $this->hasMany(CitizenNotification::class, 'citizen_report_id');
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * Generate the next reference number in CW-YEAR-XXXXX format.
     * e.g. CW-2026-00125
     */
    public static function generateReferenceNumber(): string
    {
        // Placeholder only. The real number is assigned by
        // createWithReferenceNumber() from the row's auto-increment id. The
        // old "count this year's rows + 1" scheme collided under concurrent
        // submissions and after any delete (UNIQUE violation → HTTP 500).
        // 20 chars max (column is varchar(20)).
        return 'TMP-' . substr(bin2hex(random_bytes(8)), 0, 16);
    }

    /**
     * Insert a report and give it a unique, permanent reference number
     * derived from its auto-increment id: CW-{year}-{id, zero-padded to 5}.
     * Ids never repeat, so neither do reference numbers — no race, no
     * collision after deletes. Runs in a transaction so a report is never
     * left with its placeholder number.
     */
    public static function createWithReferenceNumber(array $attributes): static
    {
        return DB::transaction(function () use ($attributes) {
            $report = static::create(
                ['reference_number' => static::generateReferenceNumber()] + $attributes
            );

            $report->reference_number = sprintf('CW-%d-%05d', now()->year, $report->id);
            $report->save();

            return $report;
        });
    }

    /**
     * Log a status transition and notify the citizen.
     */
    /**
     * Move the report to $newStatus, log the activity and notify the citizen.
     *
     * Runs in one transaction with the row locked (SELECT … FOR UPDATE), so
     * two concurrent requests can't both apply a transition, and a failure
     * part-way never leaves a status change without its activity/notice.
     * Returns false (no-op) when the report is already in $newStatus; throws
     * InvalidArgumentException when TRANSITIONS doesn't allow the move.
     *
     * $extra lets a caller change other columns in the same locked write
     * (e.g. assign() sets assigned_office_id together with the status).
     */
    public function transitionTo(
        string $newStatus,
        ?string $description = null,
        ?string $officeName = null,
        array $extra = [],
    ): bool {
        return DB::transaction(function () use ($newStatus, $description, $officeName, $extra) {
            $locked = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $this->setRawAttributes($locked->getAttributes(), true);

            // Idempotency: already there — nothing to log, nothing to notify.
            if ($this->status === $newStatus) {
                return false;
            }

            $this->forceFill($extra);
            if (! $this->canTransitionTo($newStatus)) {
                throw new \InvalidArgumentException(
                    "A report cannot move from '{$locked->status}' to '{$newStatus}'."
                );
            }

            $updates = ['status' => $newStatus];

            // Accepted past validation → visible on the community map.
            if (in_array($newStatus, [self::STATUS_APPROVED, self::STATUS_ASSIGNED, self::STATUS_IN_PROGRESS, self::STATUS_RESOLVED], true)) {
                $updates['is_public'] = true;
            }
            // A rejected report must leave the community feed.
            if ($newStatus === self::STATUS_REJECTED) {
                $updates['is_public'] = false;
            }
            $updates['resolved_at'] = $newStatus === self::STATUS_RESOLVED ? now() : null;
            if ($newStatus === self::STATUS_ASSIGNED) {
                $updates['assigned_at'] = now();
            }

            $this->forceFill($updates)->save();

            $title = $newStatus;
            $desc  = $description ?? $this->defaultActivityDescription($newStatus, $officeName);

            ReportActivity::create([
                'citizen_report_id' => $this->id,
                'title'             => $title,
                'description'       => $desc,
                'status'            => $newStatus,
            ]);

            $switch = self::NOTIFY_SETTINGS[$newStatus] ?? null;
            if ($switch !== null && ! Setting::value($switch)) {
                return true; // this notification is turned off in Settings
            }

            CitizenNotification::send(
                citizenId:       $this->citizen_id,
                title:           $title,
                message:         $this->buildNotificationMessage($newStatus, $officeName, $description),
                type:            'status_update',
                reportId:        $this->id,
                referenceNumber: $this->reference_number,
                status:          $newStatus,
            );

            return true;
        });
    }

    private function defaultActivityDescription(string $status, ?string $officeName): string
    {
        return match ($status) {
            self::STATUS_SUBMITTED          => 'Your report has been successfully submitted.',
            self::STATUS_PENDING_VALIDATION => 'Your report is now waiting for validation by the administrator.',
            self::STATUS_APPROVED           => 'Your report has been approved and published to the community map.',
            self::STATUS_ASSIGNED           => 'Your report has been assigned to ' . ($officeName ?? 'a city office') . '.',
            self::STATUS_IN_PROGRESS        => 'Work is currently in progress.',
            self::STATUS_RESOLVED           => 'Your report has been resolved. Thank you for helping improve Digos City.',
            self::STATUS_REJECTED           => 'Your report was rejected by the administrator.',
            default                         => 'Status updated.',
        };
    }

    private function buildNotificationMessage(string $status, ?string $officeName, ?string $description = null): string
    {
        return match ($status) {
            self::STATUS_SUBMITTED          => "{$this->reference_number} has been submitted successfully.",
            self::STATUS_PENDING_VALIDATION => "{$this->reference_number} is now under review by the administrator.",
            self::STATUS_APPROVED           => "{$this->reference_number} has been approved and published to the community map.",
            self::STATUS_ASSIGNED           => "{$this->reference_number} has been assigned to " . ($officeName ?? 'a city office') . '.',
            self::STATUS_IN_PROGRESS        => "{$this->reference_number} — Work is now in progress.",
            self::STATUS_RESOLVED           => "{$this->reference_number} — {$this->concern} has been resolved.",
            // The admin's reason is the whole point of a rejection note.
            self::STATUS_REJECTED           => "{$this->reference_number} — Rejected. "
                . ($description !== null && $description !== ''
                    ? $description
                    : 'No reason was given by the administrator.'),
            default                         => "{$this->reference_number} status updated to {$status}.",
        };
    }

    /**
     * API response shape expected by the Flutter IncidentReport model.
     */
    public function toApiArray(): array
    {
        return [
            'id'              => (string) $this->id,
            'referenceNumber' => $this->reference_number,
            'category'        => $this->category,
            'issue'           => $this->concern,
            'description'     => $this->description ?? '',
            'barangay'        => $this->barangay,
            'status'          => $this->status,
            'severity'        => $this->severity,
            'priority'        => $this->priority ?? 'Medium',
            'submittedAt'     => $this->created_at?->toIso8601String(),
            'resolvedAt'      => $this->resolved_at?->toIso8601String(),
            'updatedAt'       => $this->updated_at?->toIso8601String(),
            'imageUrl'        => $this->imageUrls()[0] ?? $this->photo_url,
            'imageUrls'       => $this->imageUrls(),
            'afterImageUrl'   => $this->after_photo_url,
            'latitude'        => $this->lat,
            'longitude'       => $this->lng,
            'assignedOffice'  => $this->assignedOffice?->name,
            'street'          => $this->street,
            'purok'           => $this->purok,
            'city'            => $this->city,
            'province'        => $this->province,
            'landmark'        => $this->landmark,
            'fullAddress'     => $this->fullAddress(),
            'activityLog'     => $this->activities->map(fn($a) => $a->toApiArray())->values()->toArray(),
            // ── Citizen (reporter) info for admin panels ───────────────
            'citizen'         => $this->citizen ? [
                'fullName'    => $this->citizen->full_name,
                'phoneNumber' => $this->citizen->phone,
                'street'      => $this->citizen->street,
                'purok'       => $this->citizen->purok,
                'barangay'    => $this->citizen->barangay,
                'city'        => $this->citizen->city,
                'province'    => $this->citizen->province,
            ] : null,
        ];
    }

    /**
     * What the panel receives: toApiArray() plus internal details. Never send
     * this to the citizen app.
     */
    public function toStaffArray(?array $targets = null): array
    {
        $targets ??= Setting::targetDays();

        return $this->toApiArray() + [
            'assignmentNote' => $this->assignment_note,
            'assignedAt'     => $this->assigned_at?->toIso8601String(),
            'dueAt'          => $this->dueAt($targets)?->toIso8601String(),
            'overdueDays'    => $this->overdueDays($targets),
            'isNew'          => $this->isNewReport(),
            'isOverdue'      => $this->overdueDays($targets) > 0,
            'conditionTags'  => $this->condition_tags ?? [],
        ];
    }
}
