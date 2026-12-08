<?php

namespace Modules\NotificationCenter\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\NotificationCenter\Entities\NotificationDestination;
use Modules\NotificationCenter\Entities\NotificationGroup;
use Modules\NotificationCenter\Entities\NotificationRule;

/**
 * Phase 2: rule matching, validation and import of legacy notification_groups rows.
 * Nothing here sends messages; phase 3 runs match() in "shadow" next to the legacy sender.
 */
class RuleService
{
    public function __construct(
        protected NotificationEventRegistry $events,
        protected DestinationService $destinations
    ) {
    }

    // ------------------------------------------------------------------
    // Matching
    // ------------------------------------------------------------------

    /**
     * Which rules and destinations an event occurrence goes to.
     *
     * @param  array  $payload  normalized keys: location_id, from_location_id, to_location_id, amount
     * @return array{rules: array, destinations: array}  destinations are unique (a chat matched by
     *                                                    several rules is sent once; formats are OR-ed)
     */
    public function match(string $eventKey, int $businessId, array $payload): array
    {
        $rules = NotificationRule::forBusiness($businessId)
            ->active()
            ->forEvent($eventKey)
            ->with(['destinations' => fn ($q) => $q->where('nc_destinations.business_id', $businessId)->where('is_active', true)])
            ->orderBy('id')
            ->get()
            ->filter(fn (NotificationRule $r) => $this->conditionsMatch((array) $r->conditions, $payload));

        $destinations = [];
        foreach ($rules as $rule) {
            foreach ($rule->destinations as $d) {
                $key = $d->chat_id.'#'.$d->threadId();
                if (! isset($destinations[$key])) {
                    $destinations[$key] = [
                        'destination_id' => $d->id,
                        'name' => $d->name,
                        'chat_id' => $d->chat_id,
                        'message_thread_id' => $d->threadId(),
                        'send_text' => false,
                        'send_pdf' => false,
                        'rule_ids' => [],
                        'template_id' => null,
                        'bot_id' => $d->bot_id ?: null,
                    ];
                }
                // Same chat from several rules: the first rule (lowest id) with a template decides.
                $destinations[$key]['template_id'] = $destinations[$key]['template_id'] ?? ($rule->template_id ?: null);
                $destinations[$key]['send_text'] = $destinations[$key]['send_text'] || $rule->send_text;
                $destinations[$key]['send_pdf'] = $destinations[$key]['send_pdf'] || $rule->send_pdf;
                $destinations[$key]['rule_ids'][] = $rule->id;
            }
        }

        return [
            'rules' => $rules->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values()->all(),
            'destinations' => array_values($destinations),
        ];
    }

    /** Normalized match payload from a NotificationService::send() payload/options. */
    public static function payloadFrom(array $data, array $options = []): array
    {
        return array_filter([
            'location_id' => $options['location_id'] ?? $data['location_id'] ?? null,
            'from_location_id' => $data['from_location_id'] ?? null,
            'to_location_id' => $data['to_location_id'] ?? null,
            'amount' => $data['amount'] ?? null,
        ], fn ($v) => $v !== null && $v !== '' && is_scalar($v));
    }

    /**
     * Stock report targets from the rules of one business. A rule without a branch condition gets
     * the full report; with branches, one branch report per branch. Same chat + topic + branch from
     * several rules is sent once (formats OR-ed).
     *
     * @return array<int, object> {id:null, rule_ids, destination_id, business_id, chat_id, message_thread_id, location_id, send_text, send_pdf}
     */
    public function reportTargets(string $eventKey, int $businessId, ?int $onlyRuleId = null, bool $includeOwnTime = false): array
    {
        // The Settings-time run skips rules with their own time; those are sent by runRuleSchedules().
        $rules = NotificationRule::forBusiness($businessId)->active()->forEvent($eventKey)
            ->when($onlyRuleId, fn ($q) => $q->where('id', $onlyRuleId))
            ->when(! $onlyRuleId && ! $includeOwnTime, fn ($q) => $q->whereNull('schedule_time'))
            ->with(['destinations' => fn ($q) => $q->where('nc_destinations.business_id', $businessId)->where('is_active', true)])
            ->orderBy('id')->get();
        $validLocations = DB::table('business_locations')->where('business_id', $businessId)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $targets = [];
        foreach ($rules as $rule) {
            $locations = array_values(array_intersect(
                array_map('intval', (array) (((array) $rule->conditions)['location_ids'] ?? [])), $validLocations
            ));
            if (! $locations && ! empty(((array) $rule->conditions)['location_ids'])) {
                continue; // only deleted branches left: never widen to the full report
            }
            foreach ($rule->destinations as $d) {
                foreach ($locations ?: [null] as $loc) {
                    $key = mb_strtolower(trim((string) $d->chat_id)).'#'.(int) $d->threadId().'@'.($loc ?: 'all');
                    if (! isset($targets[$key])) {
                        $targets[$key] = (object) [
                            'id' => null, 'rule_ids' => [], 'destination_id' => $d->id, 'business_id' => $businessId, 'bot_id' => $d->bot_id ?: null,
                            'chat_id' => $d->chat_id, 'message_thread_id' => $d->threadId(), 'location_id' => $loc,
                            'send_text' => false, 'send_pdf' => false,
                        ];
                    }
                    $targets[$key]->send_text = $targets[$key]->send_text || (bool) $rule->send_text;
                    $targets[$key]->send_pdf = $targets[$key]->send_pdf || (bool) $rule->send_pdf;
                    $targets[$key]->rule_ids[] = $rule->id;
                }
            }
        }

        return array_values($targets);
    }

    public function conditionsMatch(array $conditions, array $payload): bool
    {
        foreach (NotificationEventRegistry::CONDITION_TYPES as $name => $def) {
            if (! array_key_exists($name, $conditions)) {
                continue;
            }
            $want = $conditions[$name];
            $value = $payload[$def['payload']] ?? null;

            if ($def['type'] === 'locations') {
                $ids = array_map('intval', (array) $want);
                if (empty($ids)) {
                    continue; // empty list = no restriction
                }
                if ($value === null || $value === '' || ! in_array((int) $value, $ids, true)) {
                    return false;
                }
            } elseif ($def['type'] === 'number') {
                if ($want === null || $want === '') {
                    continue;
                }
                if ($value === null || $value === '' || (float) $value < (float) $want) {
                    return false;
                }
            }
        }

        return true;
    }

    // ------------------------------------------------------------------
    // Validation / saving
    // ------------------------------------------------------------------

    /**
     * Keep only the conditions the event supports, normalized; branches must belong to the business.
     *
     * @throws ValidationException
     */
    public function normalizeConditions(string $eventKey, array $input, int $businessId): array
    {
        $event = $this->events->get($eventKey);
        if (! $event) {
            throw ValidationException::withMessages(['event_key' => 'Unknown event.']);
        }

        $validLocations = DB::table('business_locations')->where('business_id', $businessId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $out = [];

        foreach ($event['conditions'] as $name) {
            $def = NotificationEventRegistry::CONDITION_TYPES[$name];
            $raw = $input[$name] ?? null;

            if ($def['type'] === 'locations') {
                $ids = array_values(array_unique(array_filter(array_map('intval', (array) $raw))));
                $bad = array_diff($ids, $validLocations);
                if ($bad) {
                    throw ValidationException::withMessages(["conditions.$name" => 'Invalid branch selected.']);
                }
                if ($ids) {
                    sort($ids);
                    $out[$name] = $ids;
                }
            } elseif ($def['type'] === 'number') {
                if ($raw !== null && $raw !== '') {
                    if (! is_numeric($raw) || ! is_finite((float) $raw) || (float) $raw < 0 || (float) $raw > 1e12) {
                        throw ValidationException::withMessages(["conditions.$name" => 'Must be a positive number.']);
                    }
                    $out[$name] = (float) $raw;
                }
            }
        }

        return $out;
    }

    /** Destination ids that belong to the business (others are dropped). */
    public function ownedDestinationIds(array $ids, int $businessId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        return NotificationDestination::forBusiness($businessId)->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    // ------------------------------------------------------------------
    // Presentation
    // ------------------------------------------------------------------

    public function listFor(int $businessId): array
    {
        $locations = DB::table('business_locations')->where('business_id', $businessId)->pluck('name', 'id');

        return NotificationRule::forBusiness($businessId)
            ->with(['destinations' => fn ($q) => $q->where('nc_destinations.business_id', $businessId)])
            ->orderBy('event_key')->orderBy('name')
            ->get()
            ->map(fn ($r) => $this->present($r, $locations))
            ->all();
    }

    public function present(NotificationRule $r, $locations = null): array
    {
        $locations = $locations ?? DB::table('business_locations')->where('business_id', $r->business_id)->pluck('name', 'id');
        $event = $this->events->get($r->event_key);
        $conditions = (array) $r->conditions;

        $summary = [];
        foreach ($conditions as $name => $value) {
            $def = NotificationEventRegistry::CONDITION_TYPES[$name] ?? null;
            if (! $def) {
                continue;
            }
            $summary[] = $def['label'].': '.($def['type'] === 'locations'
                ? implode(', ', array_map(fn ($id) => $locations[$id] ?? ('#'.$id), (array) $value))
                : number_format((float) $value, 2));
        }

        return [
            'id' => $r->id,
            'name' => $r->name,
            'event_key' => $r->event_key,
            'event_label' => $event['label'] ?? $r->event_key.' (unknown event)',
            'event_known' => (bool) $event,
            'conditions' => (object) $conditions,
            'conditions_summary' => $summary ? implode(' · ', $summary) : ($event['empty_conditions_hint'] ?? 'No conditions'),
            'template_id' => $r->template_id,
            'schedule_time' => $r->schedule_time,
            'schedule_weekday' => $r->schedule_weekday,
            'schedule_summary' => $r->schedule_time
                ? (($r->schedule_weekday ? ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$r->schedule_weekday].' ' : '').$r->schedule_time)
                : null,
            'send_text' => $r->send_text,
            'send_pdf' => $r->send_pdf,
            'is_active' => $r->is_active,
            'note' => $r->note,
            'legacy_group_id' => $r->legacy_group_id,
            'destinations' => $r->destinations->map(fn ($d) => [
                'id' => $d->id, 'name' => $d->name, 'chat_id' => $d->chat_id, 'is_active' => $d->is_active,
            ])->values()->all(),
        ];
    }

    // ------------------------------------------------------------------
    // Legacy import (1 legacy row → 1 rule, idempotent via legacy_group_id)
    // ------------------------------------------------------------------

    /**
     * Mirrors the legacy routing in NotificationService::resolveRecipients():
     *  - stock_transfer + direction "from" → from_location_ids [location]
     *  - stock_transfer + direction "to"   → to_location_ids   [location]
     *  - stock_transfer without from/to    → never matched by legacy → imported INACTIVE
     *  - other modules                      → location_ids [location] (none = all)
     *
     * @return array{created:int, skipped:int, inactive:int, destinations_created:int}
     */
    public function importLegacy(int $businessId, ?int $userId = null): array
    {
        $dest = $this->destinations->importFromLegacyGroups($businessId, $userId);

        $destByChat = NotificationDestination::forBusiness($businessId)
            ->where('message_thread_id', 0)
            ->get(['id', 'chat_id'])
            ->mapWithKeys(fn ($d) => [mb_strtolower(trim((string) $d->chat_id)) => $d->id]);
        $validLocations = DB::table('business_locations')->where('business_id', $businessId)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $nameFallback = $this->legacyNameFallback($businessId);

        $created = 0;
        $skipped = 0;
        $inactive = 0;

        foreach (NotificationGroup::where('business_id', $businessId)->orderBy('id')->get() as $g) {
            $destinationId = $destByChat[mb_strtolower(trim((string) $g->chat_id))] ?? null;

            $existing = NotificationRule::forBusiness($businessId)->where('legacy_group_id', $g->id)->first();
            if ($existing) {
                // Settings are kept; only re-attach the destination if it was deleted (cascade) and recreated.
                if ($destinationId && ! $existing->destinations()->exists()) {
                    $existing->destinations()->sync([$destinationId]);
                }
                $skipped++;

                continue;
            }
            if (! $destinationId || ! $this->events->has((string) $g->module_type)) {
                $skipped++;

                continue;
            }

            $location = $g->location_id && in_array((int) $g->location_id, $validLocations, true) ? [(int) $g->location_id] : [];
            $active = (bool) $g->active;
            $note = 'Imported from legacy group #'.$g->id;

            if ($g->module_type === 'stock_transfer') {
                // Branches without their own From/To group that legacy routed here by name.
                $extra = $nameFallback[$g->id] ?? [];
                if ($extra) {
                    $location = array_values(array_unique(array_merge($location, $extra)));
                    sort($location);
                    $note .= ' — also covers '.count($extra).' branch(es) the legacy sender matched by name.';
                }

                if ($g->direction === 'from') {
                    $conditions = $location ? ['from_location_ids' => $location] : [];
                } elseif ($g->direction === 'to') {
                    $conditions = $location ? ['to_location_ids' => $location] : [];
                } else {
                    $conditions = $location ? ['from_location_ids' => $location] : [];
                    $active = false;
                    $note .= ' — legacy never sent to it (Group was not From/To). Review before activating.';
                }
                if (! $location) {
                    // Legacy never sent to a From/To group without a resolvable branch: an empty
                    // condition would mean "every transfer", so keep it switched off for review.
                    $active = false;
                    $note .= $g->location_id
                        ? ' — branch #'.$g->location_id.' not found in this business.'
                        : ' — no branch: legacy never matched it.';
                }
            } else {
                $conditions = $location ? ['location_ids' => $location] : [];
                if ($g->location_id && ! $location) {
                    // Its branch no longer exists: an empty condition would mean "all branches".
                    $active = false;
                    $note .= ' — branch #'.$g->location_id.' not found in this business; switched off so it does not get every branch.';
                }
            }

            try {
                DB::transaction(function () use ($businessId, $g, $conditions, $active, $note, $userId, $destinationId) {
                    $rule = NotificationRule::create([
                        'business_id' => $businessId,
                        'name' => $g->name ?: ('Legacy #'.$g->id),
                        'event_key' => $g->module_type,
                        'conditions' => $conditions,
                        'send_text' => (bool) $g->send_text,
                        'send_pdf' => (bool) $g->send_pdf,
                        'is_active' => $active,
                        'note' => $note,
                        'legacy_group_id' => $g->id,
                        'created_by' => $userId,
                    ]);
                    $rule->destinations()->sync([$destinationId]);
                });
                $created++;
                $active ?: $inactive++;
            } catch (\Illuminate\Database\QueryException $e) {
                if (($e->errorInfo[0] ?? null) === '23000') { // concurrent import already created it
                    $skipped++;

                    continue;
                }
                throw $e;
            }
        }

        return ['created' => $created, 'skipped' => $skipped, 'inactive' => $inactive, 'destinations_created' => $dest['created']];
    }

    /**
     * Reproduce the legacy fallback: when no active From/To group has a branch's id, the legacy
     * sender looks groups up by NAME (NotificationGroup::scopeForLocationName — LIKE in both
     * directions), so e.g. "វីអាយភី-ទុកសិន" goes to the "វីអាយភី" group. Uses the same SQL scope,
     * limited to this business's groups.
     *
     * @return array<int, int[]> legacy group id => extra branch ids
     */
    protected function legacyNameFallback(int $businessId): array
    {
        $extra = [];
        $branches = DB::table('business_locations')->where('business_id', $businessId)->pluck('name', 'id');

        foreach (['from', 'to'] as $direction) {
            $base = fn () => NotificationGroup::active()->forModule('stock_transfer')->forDirection($direction);

            foreach ($branches as $branchId => $branchName) {
                if ($base()->forLocation($branchId)->where('business_id', $businessId)->exists()) {
                    continue; // matched by id, no fallback
                }
                foreach ($base()->forLocationName((string) $branchName)->where('business_id', $businessId)->pluck('id') as $groupId) {
                    $extra[$groupId][] = (int) $branchId;
                }
            }
        }

        return $extra;
    }
}
