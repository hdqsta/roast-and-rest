<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

#[Fillable([
    'public_token',
    'order_number',
    'table_id',
    'customer_name',
    'notes',
    'subtotal',
    'tax_amount',
    'total_amount',
    'payment_status',
    'order_status',
    'needs_review',
    'expires_at',
    'paid_at',
    'payment_claimed_at',
    'receipt_printed_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'tax_amount' => 'integer',
            'total_amount' => 'integer',
            'payment_status' => PaymentStatus::class,
            'order_status' => OrderStatus::class,
            'needs_review' => 'boolean',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'payment_claimed_at' => 'datetime',
            'receipt_printed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Table, $this>
     */
    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * Scope for Bar dashboard: only paid orders that are active.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeForBar(Builder $query): Builder
    {
        return $query->where('payment_status', PaymentStatus::Paid)
            ->whereIn('order_status', [OrderStatus::Confirmed, OrderStatus::Preparing])
            ->oldest();
    }

    /**
     * Orders placed today (app timezone). A range instead of whereDate() so
     * MySQL can use the created_at index.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeCreatedToday(Builder $query): Builder
    {
        return $query->whereBetween('created_at', [today(), today()->endOfDay()]);
    }

    /**
     * Scope for orders needing review by cashier.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeNeedsReview(Builder $query): Builder
    {
        return $query->where('needs_review', true)->latest();
    }

    public function isPaid(): bool
    {
        return $this->payment_status === PaymentStatus::Paid;
    }

    /**
     * Held because the gateway settled a different amount than the order total.
     * A late payment is also under review, but that order is already paid.
     */
    public function hasAmountMismatch(): bool
    {
        return $this->needs_review && ! $this->isPaid();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * When the bar's wait starts: payment confirmation, or creation if paid_at is missing.
     */
    public function waitStartedAt(): Carbon
    {
        return $this->paid_at ?? $this->created_at;
    }

    /**
     * Whole minutes waited so far (Carbon 3 diffInMinutes() returns a float).
     */
    public function waitMinutes(): int
    {
        return max(0, (int) floor($this->waitStartedAt()->diffInMinutes(now())));
    }

    /**
     * Guest said they paid (manual QRIS) and the cashier has not decided yet.
     */
    public function isPaymentClaimed(): bool
    {
        return $this->payment_claimed_at !== null
            && $this->payment_status === PaymentStatus::Pending
            && $this->order_status === OrderStatus::PendingPayment;
    }

    /**
     * Claimed for longer than payment.manual.claim_overdue_minutes without confirmation.
     */
    public function isPaymentClaimOverdue(): bool
    {
        return $this->isPaymentClaimed()
            && $this->payment_claimed_at->diffInMinutes(now()) >= (int) config('payment.manual.claim_overdue_minutes');
    }

    public function getFormattedTotalAttribute(): string
    {
        return 'Rp '.number_format($this->total_amount, 0, ',', '.');
    }
}
