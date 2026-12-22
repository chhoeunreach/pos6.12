<?php

namespace Modules\LoanManagement\Helpers;

final class AdminLoanReport
{
    public static function data(array $payload, array $filters): array
    {
        $adminRows = collect($payload['adminRows'] ?? [])->sortBy('year')->map(function ($row) {
            return [
                'id' => (string) $row['year'],
                'year' => (int) $row['year'],
                'registered' => [
                    'customers' => (int) ($row['registered']['customers'] ?? 0),
                    'loanAmount' => (float) ($row['registered']['loan_amount'] ?? 0),
                    'interest' => (float) ($row['registered']['interest'] ?? 0),
                    'totalInterest' => (float) ($row['registered']['total_interest'] ?? 0),
                ],
                'generalPaid' => [
                    'principalPaid' => (float) ($row['general_paid']['principal_paid'] ?? 0),
                    'interestPaid' => (float) ($row['general_paid']['interest_paid'] ?? 0),
                    'interestDeducted' => (float) ($row['general_paid']['interest_deducted'] ?? 0),
                    'penaltiesReceived' => (float) ($row['general_paid']['penalties_received'] ?? 0),
                ],
                'paidOff' => [
                    'settledCustomers' => (int) ($row['paid_off']['settled_customers'] ?? 0),
                    'settledPrincipal' => (float) ($row['paid_off']['settled_principal'] ?? 0),
                    'settledInterest' => (float) ($row['paid_off']['settled_interest'] ?? 0),
                    'settledPenalties' => (float) ($row['paid_off']['settled_penalties'] ?? 0),
                    'prepaymentDiscount' => (float) ($row['paid_off']['prepayment_discount'] ?? 0),
                ],
                'activeOngoing' => [
                    'activeCustomers' => (int) ($row['active']['active_customers'] ?? 0),
                    'activePrincipal' => (float) ($row['active']['active_principal'] ?? 0),
                    'activeMonthlyInterest' => (float) ($row['active']['active_monthly_interest'] ?? 0),
                    'activeTotalInterest' => (float) ($row['active']['active_total_interest'] ?? 0),
                ],
                'badDebt' => [
                    'badCustomers' => (int) ($row['bad_debt']['bad_customers'] ?? 0),
                    'badPrincipal' => (float) ($row['bad_debt']['bad_principal'] ?? 0),
                    'badInterest' => (float) ($row['bad_debt']['bad_interest'] ?? 0),
                    'badTotal' => (float) ($row['bad_debt']['bad_total'] ?? 0),
                ],
            ];
        })->values();
        $adminMonthlyRows = collect($payload['adminMonthlyRows'] ?? [])->sortBy(function ($row) {
            return sprintf('%04d-%02d', (int) $row['year'], (int) $row['month']);
        })->map(function ($row) {
            return [
                'id' => (string) ($row['id'] ?? sprintf('%04d-%02d', (int) $row['year'], (int) $row['month'])),
                'year' => (int) $row['year'],
                'month' => (int) $row['month'],
                'registered' => [
                    'customers' => (int) ($row['registered']['customers'] ?? 0),
                    'loanAmount' => (float) ($row['registered']['loan_amount'] ?? 0),
                    'interest' => (float) ($row['registered']['interest'] ?? 0),
                    'totalInterest' => (float) ($row['registered']['total_interest'] ?? 0),
                ],
                'generalPaid' => [
                    'principalPaid' => (float) ($row['general_paid']['principal_paid'] ?? 0),
                    'interestPaid' => (float) ($row['general_paid']['interest_paid'] ?? 0),
                    'interestDeducted' => (float) ($row['general_paid']['interest_deducted'] ?? 0),
                    'penaltiesReceived' => (float) ($row['general_paid']['penalties_received'] ?? 0),
                ],
                'paidOff' => [
                    'settledCustomers' => (int) ($row['paid_off']['settled_customers'] ?? 0),
                    'settledPrincipal' => (float) ($row['paid_off']['settled_principal'] ?? 0),
                    'settledInterest' => (float) ($row['paid_off']['settled_interest'] ?? 0),
                    'settledPenalties' => (float) ($row['paid_off']['settled_penalties'] ?? 0),
                    'prepaymentDiscount' => (float) ($row['paid_off']['prepayment_discount'] ?? 0),
                ],
                'activeOngoing' => [
                    'activeCustomers' => (int) ($row['active']['active_customers'] ?? 0),
                    'activePrincipal' => (float) ($row['active']['active_principal'] ?? 0),
                    'activeMonthlyInterest' => (float) ($row['active']['active_monthly_interest'] ?? 0),
                    'activeTotalInterest' => (float) ($row['active']['active_total_interest'] ?? 0),
                ],
                'badDebt' => [
                    'badCustomers' => (int) ($row['bad_debt']['bad_customers'] ?? 0),
                    'badPrincipal' => (float) ($row['bad_debt']['bad_principal'] ?? 0),
                    'badInterest' => (float) ($row['bad_debt']['bad_interest'] ?? 0),
                    'badTotal' => (float) ($row['bad_debt']['bad_total'] ?? 0),
                ],
            ];
        })->values();
        $adminLoanFilterPayload = [
            'start_year' => $filters['start_year'],
            'end_year' => $filters['end_year'],
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'location_id' => $filters['location_id'],
            'search' => $filters['search'],
        ];
        return compact('adminRows', 'adminMonthlyRows', 'adminLoanFilterPayload');
    }
}
