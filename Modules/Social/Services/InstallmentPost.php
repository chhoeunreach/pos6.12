<?php

namespace Modules\Social\Services;

class InstallmentPost
{
    public const TYPE = 'installment';

    public static function rules(): array
    {
        $amount = ['required', 'numeric', 'regex:/\A\d{1,14}(?:\.\d{1,2})?\z/'];

        return [
            'price' => [...$amount, 'gt:0'],
            'currency' => ['nullable', 'in:USD,usd'],
            'down_payment' => [...$amount, 'lte:price'],
            'monthly_12' => [...$amount, 'gt:0'],
            'monthly_6' => [...$amount, 'gt:0'],
            'monthly_3' => [...$amount, 'gt:0'],
        ];
    }

    public static function content(array $payload): string
    {
        $price = self::formatAmount($payload['price']);
        $downPayment = self::formatAmount($payload['down_payment']);
        $monthly12 = self::formatAmount($payload['monthly_12']);
        $monthly6 = self::formatAmount($payload['monthly_6']);
        $monthly3 = self::formatAmount($payload['monthly_3']);

        return implode("\n", [
            "តម្លៃ {$price}\$",
            '',
            "កក់មុន {$downPayment} \$",
            "12ខែ បង់ ១ខែ/ {$monthly12}\$",
            "6ខែ បង់ ១ខែ / {$monthly6}\$",
            "3ខែ បង់ 1ខែ / {$monthly3}\$",
        ]);
    }

    /**
     * @return array<int, array{months: int, monthly_payment: float}>
     */
    public static function plans(array $payload): array
    {
        $plans = [];
        foreach ([12, 6, 3] as $months) {
            $key = "monthly_{$months}";
            if (isset($payload[$key]) && (float)$payload[$key] > 0) {
                $plans[] = [
                    'months' => $months,
                    'monthly_payment' => round((float)$payload[$key], 2),
                ];
            }
        }

        return $plans;
    }

    public static function lowestMonthly(array $payload): ?float
    {
        $plans = self::plans($payload);
        if ($plans === []) {
            return null;
        }

        return min(array_column($plans, 'monthly_payment'));
    }

    private static function formatAmount(string|int|float $amount): string
    {
        [$whole, $fraction] = array_pad(explode('.', (string)$amount, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';

        return (int)$fraction === 0 ? $whole : $whole . '.' . str_pad($fraction, 2, '0');
    }
}
