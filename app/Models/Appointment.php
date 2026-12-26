<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Enums\FlowStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Appointment extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['manage_token'];

    protected function casts(): array
    {
        return ['status' => AppointmentStatus::class, 'starts_at' => 'datetime', 'ends_at' => 'datetime',
            'cancelled_at' => 'datetime', 'consent_processing' => 'boolean', 'flow_status' => FlowStatus::class, 'flow_changed_at' => 'datetime'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(TeamMember::class, 'team_member_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(AppointmentSlot::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function consultation(): HasOne
    {
        return $this->hasOne(Consultation::class)->latestOfMany();
    }

    public function visit(): HasOne
    {
        return $this->hasOne(Visit::class);
    }

    public function flowEvents(): HasMany
    {
        return $this->hasMany(AppointmentFlowEvent::class)->latest('id');
    }
}
