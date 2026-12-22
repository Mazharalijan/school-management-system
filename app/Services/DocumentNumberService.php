<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class DocumentNumberService
{
    /**
     * A unique placeholder for a number column until the record has an id.
     */
    public static function placeholder(): string
    {
        return 'TMP-'.Str::uuid()->toString();
    }

    /**
     * Assign a collision-free document number derived from the record's primary key,
     * e.g. REC-202612-00042. Call it right after creating the record.
     */
    public static function assign(Model $model, string $column, string $prefix, ?string $period = null, int $padding = 5): string
    {
        $number = sprintf('%s-%s-%s', $prefix, $period ?? now()->format('Ym'), str_pad((string) $model->getKey(), $padding, '0', STR_PAD_LEFT));

        $model->forceFill([$column => $number])->save();

        return $number;
    }

    /**
     * Receipt number for an on-the-spot collection (fine, paper fee). A record collected
     * again after a reversal gets an `-R{n}` suffix so no receipt number is ever reused.
     */
    public static function collectionNumber(Model $model, string $prefix, string $paidDate, int $reversalCount): string
    {
        $number = sprintf('%s-%s-%s', $prefix, date('Ym', strtotime($paidDate)), str_pad((string) $model->getKey(), 5, '0', STR_PAD_LEFT));

        return $reversalCount > 0 ? "{$number}-R{$reversalCount}" : $number;
    }
}
