<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Student extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'admission_number',
        'roll_number',
        'first_name',
        'last_name',
        'photo_path',
        'gender',
        'date_of_birth',
        'blood_group',
        'guardian_name',
        'guardian_relation',
        'guardian_phone',
        'father_cnic',
        'guardian_email',
        'address',
        'admission_date',
        'status',
    ];

    protected $casts = [
        'date_of_birth' => 'date:Y-m-d',
        'admission_date' => 'date:Y-m-d',
    ];

    protected $appends = ['full_name', 'photo_url'];

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? Storage::url($this->photo_path) : null;
    }

    /**
     * Get the current active enrollment for the student.
     */
    public function current_enrollment(): HasOne
    {
        return $this->hasOne(StudentEnrollment::class)->ofMany([
            'id' => 'max',
        ], function ($query) {
            $query->where('student_enrollments.is_current', true);
        });
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(FeeInvoice::class);
    }

    /**
     * The student's fee profile for the current academic session.
     */
    public function feeProfile(): HasOne
    {
        return $this->hasOne(StudentFeeProfile::class)
            ->where('session_year', SystemSetting::currentSessionYear());
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FeePayment::class);
    }

    public function documentPrints(): HasMany
    {
        return $this->hasMany(StudentDocumentPrint::class);
    }

    public function examResults(): HasMany
    {
        return $this->hasMany(ExamResult::class);
    }

    public function fines(): HasMany
    {
        return $this->hasMany(StudentFine::class);
    }

    public function paperFees(): HasMany
    {
        return $this->hasMany(ExamPaperFee::class);
    }
}
