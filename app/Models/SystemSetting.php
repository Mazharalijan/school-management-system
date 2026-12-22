<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class SystemSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_name',
        'school_tagline',
        'logo_path',
        'registration_number',
        'current_session_year',
        'currency_symbol',
        'currency_code',
        'timezone',
        'date_format',
        'phone',
        'alt_phone',
        'email',
        'website',
        'address',
        'invoice_prefix',
        'receipt_footer_note',
        'include_fines_in_financial_flow',
        'dashboard_theme',
        'theme_mode',
    ];

    protected $casts = [
        'include_fines_in_financial_flow' => 'boolean',
    ];

    protected $appends = ['logo_url'];

    /**
     * The academic session in use, always in "YYYY-YYYY" form (e.g. "2026-2027").
     */
    public static function currentSessionYear(): string
    {
        $configured = static::query()->value('current_session_year');

        if (! empty($configured)) {
            return $configured;
        }

        $year = (int) date('Y');

        return $year.'-'.($year + 1);
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::url($this->logo_path) : null;
    }
}
