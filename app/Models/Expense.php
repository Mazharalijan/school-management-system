<?php

namespace App\Models;

use App\Services\DocumentNumberService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Expense extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'expense_no',
        'expense_category_id',
        'title',
        'amount',
        'expense_date',
        'payment_method',
        'reference_no',
        'paid_to',
        'notes',
        'created_by',
        'status',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expense_date' => 'date:Y-m-d',
    ];

    /**
     * Expense numbers come from the record id (EXP-{expense month}-{id}), so two expenses
     * saved at the same moment can never collide on the unique column.
     */
    protected static function booted(): void
    {
        static::creating(function (Expense $expense) {
            if (empty($expense->expense_no)) {
                $expense->expense_no = DocumentNumberService::placeholder();
            }
        });

        static::created(function (Expense $expense) {
            if (str_starts_with((string) $expense->expense_no, 'TMP-')) {
                DocumentNumberService::assign($expense, 'expense_no', 'EXP', Carbon::parse($expense->expense_date ?? now())->format('Ym'));
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForPeriod(Builder $query, string $startDate, string $endDate): Builder
    {
        return $query->whereBetween('expense_date', [$startDate, $endDate]);
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', 'paid');
    }
}
