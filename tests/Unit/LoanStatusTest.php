<?php

namespace Tests\Unit;

use Modules\LoanManagement\Support\LoanStatus;
use PHPUnit\Framework\TestCase;

/**
 * Each loan status has exactly one meaning, and every stored value maps to exactly one status.
 */
class LoanStatusTest extends TestCase
{
    public function testEveryStoredValueBelongsToExactlyOneStatus(): void
    {
        $seen = [];
        foreach (LoanStatus::RAW as $canonical => $values) {
            foreach ($values as $value) {
                $this->assertArrayNotHasKey($value, $seen, "'$value' means two statuses");
                $seen[$value] = $canonical;
            }
        }
        $this->assertSame(LoanStatus::ALL, array_keys(LoanStatus::RAW));
        $this->assertSame(LoanStatus::ALL, array_keys(LoanStatus::LABELS));
        $this->assertSame(LoanStatus::ALL, array_keys(LoanStatus::MANUAL_TRANSITIONS));
    }

    public function testOpenClosedAndNotStartedGroupsDoNotOverlapAndCoverEverything(): void
    {
        $open = LoanStatus::openValues();
        $closed = LoanStatus::closedValues();
        $notStarted = LoanStatus::notStartedValues();
        $this->assertSame([], array_intersect($open, $closed));
        $this->assertSame([], array_intersect($open, $notStarted));
        $this->assertSame([], array_intersect($closed, $notStarted));

        $all = array_merge(...array_values(LoanStatus::RAW));
        sort($all);
        $groups = array_merge($open, $closed, $notStarted);
        sort($groups);
        $this->assertSame($all, $groups);
    }

    public function testLegacyValuesReadAsTheirCanonicalStatus(): void
    {
        $this->assertSame('completed', LoanStatus::normalize('closed'));
        $this->assertSame('completed', LoanStatus::normalize(' Completed '));
        $this->assertSame('active', LoanStatus::normalize('confirmed'));
        $this->assertSame('active', LoanStatus::normalize('overdue'));
        $this->assertSame('cancelled', LoanStatus::normalize('canceled'));
        $this->assertSame('pending', LoanStatus::normalize(''));
        $this->assertSame('pending', LoanStatus::normalize(null));
    }

    public function testClosedLoansCannotBeReopenedOrClosedFromTheMenu(): void
    {
        foreach (['completed', 'closed', 'written_off', 'rejected', 'cancelled'] as $terminal) {
            $this->assertTrue(LoanStatus::isTerminal($terminal), $terminal);
            $this->assertFalse(LoanStatus::canManuallyChange($terminal, 'active'), $terminal);
        }
        foreach (LoanStatus::ALL as $from) {
            $this->assertFalse(LoanStatus::canManuallyChange($from, 'written_off'), 'write-off has its own action');
        }
        $this->assertFalse(LoanStatus::canManuallyChange('draft', 'active'), 'a draft must be submitted for approval first');
        $this->assertTrue(LoanStatus::canManuallyChange('pending', 'active'));
        $this->assertTrue(LoanStatus::canManuallyChange('confirmed', 'completed'));
    }

    public function testMenuOffersCurrentStatusPlusAllowedNextOnes(): void
    {
        $this->assertSame(['active', 'completed', 'cancelled'], array_keys(LoanStatus::manualOptions('confirmed')));
        $this->assertSame(['completed'], array_keys(LoanStatus::manualOptions('closed')));
        $this->assertSame('បានបិទ / Completed', LoanStatus::label('closed'));
        $this->assertSame('កំពុងបង់', LoanStatus::label('active', false));
    }

    public function testUnknownStoredValueIsLockedNotTreatedAsPending(): void
    {
        $this->assertFalse(LoanStatus::isKnown('approvd'));
        $this->assertTrue(LoanStatus::isKnown(''));
        $this->assertTrue(LoanStatus::isTerminal('approvd'));
        $this->assertFalse(LoanStatus::canManuallyChange('approvd', 'active'));
        $this->assertCount(1, LoanStatus::manualOptions('approvd'));
        $this->assertStringContainsString('approvd', LoanStatus::label('approvd'));
    }

    public function testOneBucketScaleWithNoGaps(): void
    {
        $cases = [-3 => 'current', 0 => 'current', 1 => '1_7', 7 => '1_7', 8 => '8_30', 30 => '8_30', 31 => '31_60',
            60 => '31_60', 61 => '61_90', 90 => '61_90', 91 => '91_180', 180 => '91_180', 181 => '181_360',
            360 => '181_360', 361 => '360_plus', 5000 => '360_plus'];
        foreach ($cases as $days => $bucket) {
            $this->assertSame($bucket, LoanStatus::bucket($days), "$days days");
        }
    }

    public function testLegacyBucketFiltersStillFindRewrittenLoans(): void
    {
        $this->assertSame(['180_plus', '181_360', '360_plus'], LoanStatus::bucketFilterValues('180_plus'));
        $this->assertContains('180_plus', LoanStatus::bucketFilterValues('90_plus'));
        $this->assertSame(['1_7'], LoanStatus::bucketFilterValues('1_7'), 'a precise bucket never matches a broader legacy one');
        $this->assertSame(array_keys(LoanStatus::BUCKETS), array_keys(LoanStatus::bucketOptions()));
    }
}
