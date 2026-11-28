<?php

namespace App\Services\Reports;

use App\Models\AdminUser;
use App\Models\Competition;
use App\Models\Vote;
use App\Models\Voter;
use App\Support\PhoneNumber;
use Illuminate\Support\Carbon;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * CSV / Excel exports. Personal data is included only where the admin holds the
 * relevant permission (voters.export / voters.view_sensitive); otherwise it is masked.
 */
class ExportService
{
    public const TYPES = ['participants', 'daily', 'votes', 'voters', 'categories'];

    public function __construct(private readonly ReportService $reports) {}

    public function export(Competition $c, string $type, string $format, AdminUser $admin, array $filters = []): BinaryFileResponse
    {
        $sensitive = $admin->hasPermission('voters.view_sensitive');
        $tz = config('voting.display_timezone');
        $fmt = fn ($d) => $d ? Carbon::parse($d)->setTimezone($tz)->format('Y-m-d H:i:s') : '';

        [$header, $rows] = match ($type) {
            'participants' => [
                ['Rank', 'Participant', 'Category', 'Valid votes', 'Invalidated votes', 'Votes today', 'Share %', 'Voting enabled'],
                (function () use ($c) {
                    foreach ($this->reports->participantsReport($c) as $r) {
                        yield [$r['rank'], $r['name'], $r['category'], $r['valid_votes'], $r['invalidated_votes'], $r['votes_today'], $r['percentage'], $r['voting_enabled'] ? 'Yes' : 'No'];
                    }
                })(),
            ],
            'categories' => [
                ['Category', 'Participants', 'Valid votes'],
                (function () use ($c) {
                    foreach ($this->reports->votesByCategory($c) as $r) {
                        yield [$r['category'], $r['participants'], $r['votes']];
                    }
                })(),
            ],
            'daily' => [
                ['Date', 'Valid votes', 'Invalidated votes'],
                (function () use ($c, $filters) {
                    foreach ($this->reports->votesByDate($c, $filters['from'] ?? null, $filters['to'] ?? null) as $r) {
                        yield [$r['date'], $r['votes'], $r['invalidated']];
                    }
                })(),
            ],
            'votes' => [
                ['Vote ID', 'Receipt', 'Participant', 'Category', 'Status', 'Voted at ('.$tz.')', 'Voter', 'Phone', 'Invalidation reason'],
                (function () use ($c, $filters, $sensitive, $fmt) {
                    $q = Vote::query()->where('competition_id', $c->id)->with('participant.category', 'voter')
                        ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                        ->when($filters['from'] ?? null, fn ($q, $f) => $q->where('voted_at', '>=', Carbon::parse($f, config('voting.display_timezone'))->startOfDay()->utc()))
                        ->when($filters['to'] ?? null, fn ($q, $t) => $q->where('voted_at', '<=', Carbon::parse($t, config('voting.display_timezone'))->endOfDay()->utc()))
                        ->orderBy('id');
                    foreach ($q->lazyById(1000) as $v) {
                        yield [
                            $v->id, $v->uuid, $v->participant?->name, $v->participant?->category?->name, $v->status->value,
                            $fmt($v->voted_at), $v->voter?->name,
                            $sensitive ? $v->voter?->phone : PhoneNumber::mask($v->voter?->phone),
                            $v->invalidation_reason,
                        ];
                    }
                })(),
            ],
            'voters' => [
                ['Voter ID', 'Name', 'Phone', 'Email', 'Phone verified', 'Registered at ('.$tz.')', 'Votes'],
                (function () use ($c, $sensitive, $fmt) {
                    $q = Voter::query()->whereHas('votes', fn ($q) => $q->where('competition_id', $c->id))
                        ->withCount(['votes' => fn ($q) => $q->where('competition_id', $c->id)])->orderBy('id');
                    foreach ($q->lazyById(1000) as $v) {
                        yield [
                            $v->id, $v->name,
                            $sensitive ? $v->phone : PhoneNumber::mask($v->phone),
                            $sensitive ? $v->email : null,
                            $v->phone_verified_at ? 'Yes' : 'No', $fmt($v->created_at), $v->votes_count,
                        ];
                    }
                })(),
            ],
        };

        $path = tempnam(sys_get_temp_dir(), 'abg-export-');
        $writer = $format === 'xlsx' ? new XlsxWriter : new CsvWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($header));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_map(fn ($v) => $this->safeCell($v), $row)));
        }
        $writer->close();

        $filename = sprintf('%s-%s-%s.%s', $c->slug, $type, now($tz)->format('Ymd-His'), $format === 'xlsx' ? 'xlsx' : 'csv');

        return response()->download($path, $filename, [
            'Content-Type' => $format === 'xlsx'
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : 'text/csv; charset=UTF-8',
        ])->deleteFileAfterSend();
    }

    /** Neutralises spreadsheet formula injection (=, @, +/- followed by non-digits, tab, CR). */
    private function safeCell(mixed $v): mixed
    {
        if ($v === null) {
            return '';
        }
        if (is_string($v) && $v !== '' && (in_array($v[0], ['=', '@', "\t", "\r"], true) || preg_match('/^[+-][^\d]/', $v))) {
            return "'".$v;
        }

        return $v;
    }
}
