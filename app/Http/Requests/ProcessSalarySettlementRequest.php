<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProcessSalarySettlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'staff_id' => ['required', 'exists:staff,id'],
            'settlement_type' => ['required', 'in:monthly,resignation_prorated'],
            'month_year' => ['required', 'date_format:Y-m'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'last_working_date' => ['required_if:settlement_type,resignation_prorated', 'nullable', 'date'],
            'unpaid_leaves' => ['nullable', 'integer', 'min:0'],
            'apply_leave_cutoff' => ['required', 'boolean'],
            'advance_adjusted' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:cash,bank_transfer,cheque,online'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
