<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Property extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'property_code',
        'property_name',
        'project_name',
        'property_type',
        'location',
        'size_sqft',
        'bedrooms',
        'min_down_payment_percentage',
        'approved_installment_months',
        'price',
        'status',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'size_sqft' => 'decimal:2',
            'price' => 'decimal:2',
            'deleted_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(PropertyImage::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
