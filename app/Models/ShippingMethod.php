<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ShippingMethod extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'carrier',
        'base_price',
        'estimated_days',
        'is_active',
    ];

    protected $casts = [
        'base_price' => 'decimal:2',
        'estimated_days' => 'integer',
        'is_active' => 'boolean',
    ];

    // Relationships
    public function shipments()
    {
        return $this->hasMany(Shipment::class);
    }

    // Helper Methods
    public function isActive(): bool
    {
        return $this->is_active;
    }

    public function getEstimatedDeliveryRange(): string
    {
        if ($this->estimated_days === 1) {
            return '1 jour';
        }

        return "{$this->estimated_days} jours";
    }
}