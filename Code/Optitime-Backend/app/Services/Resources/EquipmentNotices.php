<?php

namespace App\Services\Resources;

use App\Models\Equipment;
use App\Models\EquipmentLoan;
use App\Models\User;
use App\Services\NotificationDispatchService;
use Illuminate\Support\Collection;

/**
 * What a borrower hears about the equipment in their hands (`equipment_loan`):
 * handed to them (`lent`), not said to be received days after it was
 * (`unconfirmed`), another date to bring it back (`extended`), due tomorrow
 * (`due`), late (`overdue`), and taken back (`returned`), passed on to
 * somebody else (`passed_on`) or given up as lost while it was theirs (`lost`). Units one person is to bring back on the same
 * day go in one notice. Whoever handed a late one over hears of it too, the
 * first time. Somebody with no account hears nothing.
 */
final class EquipmentNotices
{
    /** Where a person sees what is in their hands. */
    private const OWN = '/me/equipment';

    /** Tags a notice names; the rest are counted. */
    private const NAMED = 6;

    public function __construct(private readonly NotificationDispatchService $dispatch) {}

    /** @param  list<string>  $ids  units just lent */
    public function lent(array $ids, User $by): void
    {
        $loans = EquipmentLoan::query()->open()->whereIn('equipment_id', $ids)->with('equipment:id,asset_tag,name_ar,name_en')->get();
        $this->tell($loans, 'lent', 'medium', $by);
    }

    /** @param  Collection<int, EquipmentLoan>  $loans */
    public function returned(Collection $loans, string $condition, User $by): void
    {
        $lost = $condition === 'missing';
        $this->tell($loans, $lost ? 'lost' : 'returned', $lost ? 'medium' : 'low', $by);
    }

    /**
     * @param  Collection<int, EquipmentLoan>  $loans  as they were
     * @param  array{name: string, name_en: string}  $to  whose they are now
     */
    public function passedOn(Collection $loans, array $to, User $by): void
    {
        $this->tell($loans, 'passed_on', 'low', $by, ['borrower' => $to['name'], 'borrower_en' => $to['name_en']]);
    }

    /** @param  Collection<int, EquipmentLoan>  $loans */
    public function extended(Collection $loans, ?string $due, User $by): void
    {
        $this->tell($loans->each(fn (EquipmentLoan $loan) => $loan->due_on = $due), 'extended', 'medium', $by);
    }

    /**
     * @param  Collection<int, EquipmentLoan>  $loans
     * @param  string  $outcome  unconfirmed | due | overdue
     */
    public function remind(Collection $loans, string $outcome): void
    {
        $this->tell($loans, $outcome, $outcome === 'unconfirmed' ? 'medium' : 'high');
        if ($outcome !== 'overdue') {
            return;
        }
        $first = $loans->filter(fn (EquipmentLoan $loan) => $loan->given_by !== null && ($loan->reminded_on === null || $loan->reminded_on->lte($loan->due_on)));
        $first->loadMissing('borrower:id,full_name,name_en');
        foreach ($first->groupBy(fn (EquipmentLoan $loan) => implode('|', [$loan->given_by, $loan->borrower_name, $loan->due_on->toDateString()])) as $late) {
            $one = $late->first();
            if ((string) $one->given_by === (string) $one->borrower_id) {
                continue;
            }
            $route = '/admin/equipment'.($late->count() === 1 ? '?tag='.rawurlencode((string) $one->equipment?->asset_tag) : '?side=units&reason=overdue');
            $this->send([(string) $one->given_by], 'keeper_overdue', 'medium', $this->payload($late) + [
                'borrower' => (string) $one->borrower_name,
                'borrower_en' => $one->borrowerInEnglish(),
                'route' => $route,
                'link' => $route,
            ]);
        }
    }

    /**
     * @param  Collection<int, EquipmentLoan>  $loans
     * @param  array<string, string>  $more  what else the notice tells
     */
    private function tell(Collection $loans, string $outcome, string $priority, ?User $by = null, array $more = []): void
    {
        $loans->loadMissing('equipment:id,asset_tag,name_ar,name_en');
        // What is asked of them is the same whatever day each is due.
        $theirs = $loans->whereNotNull('borrower_id')->groupBy(fn (EquipmentLoan $loan) => $loan->borrower_id
            .($outcome === 'unconfirmed' ? '' : '|'.$loan->due_on?->toDateString()));
        foreach ($theirs as $own) {
            $borrower = (string) $own->first()->borrower_id;
            // What somebody writes in their own name they know already.
            if ($borrower === (string) $by?->id) {
                continue;
            }
            $this->send([$borrower], $outcome, $priority, $this->payload($own) + $more + [
                'by' => (string) ($by?->full_name ?? ''),
                'by_en' => (string) ($by?->name_en ?: $by?->full_name ?: ''),
                'route' => self::OWN,
                'link' => self::OWN,
            ]);
        }
    }

    /** @param  array<string, mixed>  $payload */
    private function send(array $to, string $outcome, string $priority, array $payload): void
    {
        $what = $payload['count'] === 1 ? $payload['what_en'].' ('.$payload['tags'][0].')' : $payload['count'].' devices';
        $due = $payload['due_on'] ?? null;
        [$title, $message] = match ($outcome) {
            'lent' => ['Equipment in your hands', $due ? "{$what}: handed to you until {$due}." : "{$what}: handed to you."],
            'unconfirmed' => ['Confirm what you received', "{$what}: not confirmed as received yet."],
            'extended' => ['A new return date', $due ? "{$what}: due back on {$due}." : "{$what}: yours until asked for."],
            'due' => ['Equipment due back tomorrow', "{$what}: due back tomorrow."],
            'overdue' => ['Equipment is late', "{$what}: due back on {$due}."],
            'keeper_overdue' => ['Equipment you handed out is late', "{$what}, with {$payload['borrower_en']}: due back on {$due}."],
            'passed_on' => ['Equipment passed on', "{$what}: with {$payload['borrower_en']} now, and no longer with you."],
            'lost' => ['Equipment recorded as lost', "{$what}: recorded as lost while with you."],
            default => ['Equipment returned', "{$what}: taken back from you."],
        };
        $this->dispatch->notifyUsers($to, $title, $message, 'equipment_loan', $priority, ['outcome' => $outcome] + $payload);
    }

    /**
     * @param  Collection<int, EquipmentLoan>  $loans
     * @return array<string, mixed>
     */
    private function payload(Collection $loans): array
    {
        $units = $loans->map(fn (EquipmentLoan $loan) => $loan->equipment)->filter()->sortBy('asset_tag')->values();
        $first = $units->first();

        return [
            'count' => $loans->count(),
            'tags' => $units->take(self::NAMED)->map(fn (Equipment $unit) => (string) $unit->asset_tag)->all(),
            'what_ar' => (string) ($first?->name_ar ?: $first?->name_en),
            'what_en' => (string) ($first?->name_en ?: $first?->name_ar),
            'due_on' => $loans->first()->due_on?->toDateString(),
        ];
    }
}
