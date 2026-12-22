<?php

namespace App\Services;

use App\Models\AssetAllocation;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryItem;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function getPaginatedItems(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = InventoryItem::with(['category', 'allocations.staff']);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('asset_code', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return $query->latest()->paginate($perPage)->withQueryString();
    }

    /**
     * Add stock. Prices are kept consistent (total = unit × quantity) and, unless told not to,
     * the purchase is booked as a paid operating expense so it reaches the ledger and P&L.
     *
     * @param  array<string, mixed>  $data
     */
    public function createItem(array $data, ?int $userId = null): InventoryItem
    {
        return DB::transaction(function () use ($data, $userId) {
            $quantity = (int) $data['quantity'];
            $unitPrice = (float) ($data['unit_price'] ?? 0);
            $totalPrice = (float) ($data['total_price'] ?? 0);

            if ($unitPrice <= 0 && $totalPrice > 0) {
                $unitPrice = round($totalPrice / max(1, $quantity), 2);
            }
            $totalPrice = round($unitPrice * $quantity, 2);

            $recordAsExpense = (bool) ($data['record_as_expense'] ?? true);
            $paymentMethod = $data['payment_method'] ?? 'cash';
            unset($data['record_as_expense'], $data['payment_method']);

            $item = InventoryItem::create([
                ...$data,
                'unit_price' => $unitPrice,
                'total_price' => $totalPrice,
                'available_quantity' => $quantity,
            ]);

            if ($recordAsExpense && $totalPrice > 0) {
                $category = ExpenseCategory::firstOrCreate(
                    ['code' => 'EXP-INVENTORY'],
                    ['name' => 'Inventory & Assets', 'description' => 'Purchases recorded from the inventory register', 'is_active' => true]
                );

                $expense = Expense::create([
                    'expense_category_id' => $category->id,
                    'title' => "Inventory purchase: {$item->name} ({$quantity} × ".number_format($unitPrice, 2).')',
                    'amount' => $totalPrice,
                    'expense_date' => $data['purchase_date'] ?? now()->toDateString(),
                    'payment_method' => $paymentMethod,
                    'reference_no' => $item->asset_code,
                    'notes' => 'Recorded automatically from inventory.',
                    'status' => 'paid',
                    'created_by' => $userId,
                ]);

                $item->update(['expense_id' => $expense->id]);
            }

            return $item;
        });
    }

    /**
     * Correct an item entered by mistake. Stock already allocated or written off stays
     * out of the available count, and the linked purchase expense follows the new total.
     *
     * @param  array{category_id: int, name: string, asset_code: string, type: string, quantity: int, unit_price: float|string, purchase_date?: string|null, notes?: string|null}  $data
     */
    public function updateItem(InventoryItem $item, array $data): InventoryItem
    {
        return DB::transaction(function () use ($item, $data) {
            $item = InventoryItem::whereKey($item->id)->lockForUpdate()->firstOrFail();

            $quantity = (int) $data['quantity'];
            $usedQuantity = (int) $item->quantity - (int) $item->available_quantity;

            if ($quantity < $usedQuantity) {
                throw ValidationException::withMessages([
                    'quantity' => "{$usedQuantity} unit(s) are already allocated or written off, so the quantity cannot be lower than that.",
                ]);
            }

            $unitPrice = round((float) $data['unit_price'], 2);
            $totalPrice = round($unitPrice * $quantity, 2);
            $available = $quantity - $usedQuantity;

            $item->update([
                ...$data,
                'quantity' => $quantity,
                'available_quantity' => $available,
                'unit_price' => $unitPrice,
                'total_price' => $totalPrice,
                'status' => $data['type'] === 'fixed_asset' && $available === 0 ? 'assigned' : ($item->status === 'assigned' && $available > 0 ? 'available' : $item->status),
            ]);

            if ($item->expense_id && $expense = Expense::find($item->expense_id)) {
                $expense->update([
                    'title' => "Inventory purchase: {$item->name} ({$quantity} × ".number_format($unitPrice, 2).')',
                    'amount' => $totalPrice,
                    'expense_date' => $item->purchase_date ?? $expense->expense_date,
                    'reference_no' => $item->asset_code,
                ]);
            }

            return $item;
        });
    }

    /**
     * Delete an item entered by mistake, with the purchase expense recorded for it.
     * Items that were ever allocated stay, since their history is part of the records.
     */
    public function deleteItem(InventoryItem $item): void
    {
        DB::transaction(function () use ($item) {
            if ($item->allocations()->exists()) {
                throw new Exception('This item has allocation history and cannot be deleted. Report the stock as lost or damaged instead.');
            }

            if ($item->expense_id) {
                Expense::whereKey($item->expense_id)->first()?->delete();
            }

            $item->delete();
        });
    }

    public function allocateAsset(array $data, int $userId): AssetAllocation
    {
        return DB::transaction(function () use ($data, $userId) {
            $item = InventoryItem::findOrFail($data['inventory_item_id']);

            if ($item->available_quantity < $data['quantity']) {
                throw new Exception('Insufficient available item stock for allocation.');
            }

            // Deduct available stock
            $item->decrement('available_quantity', $data['quantity']);

            if ($item->type === 'fixed_asset' && $item->available_quantity === 0) {
                $item->update(['status' => 'assigned']);
            }

            return AssetAllocation::create([
                'inventory_item_id' => $item->id,
                'staff_id' => $data['staff_id'] ?? null,
                'assigned_location' => $data['assigned_location'] ?? null,
                'quantity_allocated' => $data['quantity'],
                'allocated_date' => $data['allocated_date'],
                'status' => 'allocated',
                'allocation_notes' => $data['notes'] ?? null,
                'allocated_by' => $userId,
            ]);
        });
    }

    public function returnAsset(int $allocationId, ?string $returnDate = null): AssetAllocation
    {
        return DB::transaction(function () use ($allocationId, $returnDate) {
            $allocation = AssetAllocation::findOrFail($allocationId);

            if ($allocation->status === 'returned') {
                throw new Exception('Asset is already marked as returned.');
            }

            $allocation->update([
                'status' => 'returned',
                'return_date' => $returnDate ?? now()->toDateString(),
            ]);

            // Restore available inventory count
            $item = $allocation->item;
            $item->increment('available_quantity', $allocation->quantity_allocated);

            if ($item->status === 'assigned' && $item->available_quantity > 0) {
                $item->update(['status' => 'available']);
            }

            return $allocation;
        });
    }

    public function reportDamagedOrLost(array $data): void
    {
        DB::transaction(function () use ($data) {
            $item = InventoryItem::findOrFail($data['inventory_item_id']);

            if ($item->available_quantity < $data['quantity']) {
                throw new Exception('Quantity to write off exceeds available stock.');
            }

            // Permanently reduce total stock and available stock
            $item->decrement('quantity', $data['quantity']);
            // Stock value only; the purchase cash was already counted as an expense when bought
            $item->decrement('total_price', round((float) $item->unit_price * $data['quantity'], 2));
            $item->decrement('available_quantity', $data['quantity']);

            // Record entry in allocation history for audit trail
            AssetAllocation::create([
                'inventory_item_id' => $item->id,
                'quantity_allocated' => $data['quantity'],
                'allocated_date' => now()->toDateString(),
                'status' => 'damaged_loss',
                'allocation_notes' => "Stock written off: {$data['reason']}",
                'staff_id' => $data['staff_id'] ?? null,
                'allocated_by' => auth()->id() ?? 1,
            ]);
        });
    }
}
