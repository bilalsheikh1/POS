<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number',
        'source',
        'status',
        'approval_status',
        'approval_comment',
        'reviewed_by',
        'reviewed_at',
        'payment_status',
        'payment_method',
        'branch_id',
        'customer_id',
        'created_by',
        'subtotal',
        'discount',
        'tax',
        'total',
        'paid_amount',
        'returned_amount',
        'contact_name',
        'contact_phone',
        'contact_email',
        'delivery_address',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'returned_amount' => 'decimal:2',
        ];
    }

    protected $attributes = [
        'approval_status' => 'pending',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function salesReturns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CustomerCreditTransaction::class);
    }

    public function getBalanceDueAttribute(): float
    {
        if ($this->status === 'cancelled') {
            return 0;
        }

        return max(0, round((float) $this->total - (float) $this->paid_amount - (float) $this->returned_amount, 2));
    }
}
