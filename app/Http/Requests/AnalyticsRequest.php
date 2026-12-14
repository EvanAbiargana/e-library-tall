<?php

namespace App\Http\Requests;

use App\Support\LoanAnalytics;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Throwable;

class AnalyticsRequest extends FormRequest
{
    private const MAX_DAYS = 366;

    public function authorize(): bool
    {
        // Akses sudah dijaga middleware role:admin,petugas di route
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::in(['7', '30', '90', 'custom'])],
            'from' => ['nullable', 'date', 'required_if:period,custom'],
            'to' => [
                'bail',
                'nullable',
                'date',
                'required_if:period,custom',
                'after_or_equal:from',
                function (string $attribute, mixed $value, Closure $fail) {
                    try {
                        $days = CarbonImmutable::parse((string) $this->input('from'))
                            ->diffInDays(CarbonImmutable::parse((string) $value), true);
                    } catch (Throwable) {
                        return; // tanggal tidak valid sudah ditangani aturan lain
                    }

                    if ($days >= self::MAX_DAYS) {
                        $fail(__('Rentang tanggal maksimal :days hari.', ['days' => self::MAX_DAYS]));
                    }
                },
            ],
        ];
    }

    public function period(): string
    {
        return (string) ($this->validated('period') ?? '30');
    }

    public function analytics(): LoanAnalytics
    {
        if ($this->period() === 'custom') {
            return new LoanAnalytics(
                CarbonImmutable::parse((string) $this->validated('from'))->startOfDay(),
                CarbonImmutable::parse((string) $this->validated('to'))->endOfDay(),
            );
        }

        return LoanAnalytics::lastDays((int) $this->period());
    }
}
