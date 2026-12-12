<?php

namespace App\Services\Statements;

use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Services\AccountStatementService;
use App\Support\Excel\ExcelExport;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * One account statement ready to print or to export: its heading, summary figures and lines.
 * The statement pages, the printable page and the Excel file all read from here.
 */
class StatementDocument
{
    /**
     * @param  list<array{0: string, 1: string, 2?: ?string}>  $cards  label, value, note
     * @param  list<array{title: string, project: string, amount: float}>  $pending
     */
    private function __construct(
        public readonly string $title,
        public readonly string $subtitle,
        public readonly array $statement,
        public readonly array $cards,
        public readonly string $debitLabel,
        public readonly string $creditLabel,
        public readonly bool $showProject,
        public readonly bool $balanceOwed,
        public readonly array $pending = [],
        public readonly ?string $note = null,
    ) {}

    public static function canViewStatements(?User $user): bool
    {
        return (bool) $user?->can('view_payments') && $user->can('view_expenses') && $user->can('view_project_financials');
    }

    public static function project(Project $project, ?CarbonImmutable $from, ?CarbonImmutable $to): self
    {
        $s = app(AccountStatementService::class)->project($project, $from, $to);
        $money = fn (float $v) => number_format($v, 2);

        $cards = array_values(array_filter([
            $s['opening'] != 0 ? ['رصيد أول المدة', $money($s['opening'])] : null,
            ['وارد (مدين)', $money($s['debit']), 'دفعات العميل (سندات القبض)'],
            ['منصرف (دائن)', $money($s['credit']), 'المصروفات المعتمدة + نسبة الإشراف'],
            ['الرصيد', $money(abs($s['closing'])).' ج.م', $s['closing'] < 0 ? 'عجز: اتصرف أكتر من اللي العميل دفعه' : 'متبقي من فلوس العميل (رصيد العهدة)'],
            ['أتعاب الإشراف', $money($s['fees']), 'على المصروفات المعتمدة'],
            $s['design_fees'] > 0 ? ['رسوم تصميم متحصّلة', $money($s['design_fees']), 'إيراد للشركة، مش داخل في الرصيد'] : null,
        ]));

        return new self(
            title: 'كشف حساب المشروع: '.$project->name,
            subtitle: self::subtitle(['العميل: '.($project->client?->name ?? '—'), 'كود: '.$project->project_code], $from, $to),
            statement: $s,
            cards: $cards,
            debitLabel: 'مدين (وارد)',
            creditLabel: 'دائن (منصرف)',
            showProject: false,
            balanceOwed: false,
            note: $s['pending_expenses'] > 0 ? "فيه {$s['pending_expenses']} مصروف مستني مراجعة، ومش داخل في الكشف لحد ما يتعتمد." : null,
        );
    }

    /** @param  array<int, string>  $visibleProjects  id => name, the client's projects the user may see */
    public static function client(Client $client, array $visibleProjects, ?int $projectId, ?CarbonImmutable $from, ?CarbonImmutable $to): self
    {
        $ids = $projectId !== null && isset($visibleProjects[$projectId]) ? [$projectId] : array_keys($visibleProjects);
        $s = app(AccountStatementService::class)->client($client, $ids, $from, $to);
        $money = fn (float $v) => number_format($v, 2);
        $closing = $s['closing'];

        $cards = array_values(array_filter([
            $s['opening'] != 0 ? ['رصيد أول المدة', self::owed($s['opening'])] : null,
            ['مدين (مستحق على العميل)', $money($s['debit']), 'مصروفات + إشراف + قيمة تعاقد + رسوم مراحل'],
            ['دائن (اللي دفعه العميل)', $money($s['credit']), 'دفعات + تحصيل رسوم مراحل'],
            ['الرصيد', $money(abs($closing)).' ج.م', $closing > 0 ? 'مستحق على العميل' : ($closing < 0 ? 'رصيد للعميل عندنا (عهدة لسه متصرفتش)' : 'متسوّي')],
        ]));

        return new self(
            title: 'كشف حساب العميل: '.$client->name,
            subtitle: self::subtitle(array_filter([
                $client->phone,
                count($ids) === 1 ? 'مشروع: '.$visibleProjects[$ids[0]] : 'كل المشاريع ('.count($ids).')',
            ]), $from, $to),
            statement: $s,
            cards: $cards,
            debitLabel: 'مدين (عليه)',
            creditLabel: 'دائن (له)',
            showProject: count($ids) > 1,
            balanceOwed: true,
            pending: $s['pending'],
        );
    }

    /** A running balance as text: plain, or "عليه / له" on a client statement. */
    public function balance(float $value): string
    {
        return $this->balanceOwed ? self::owed($value) : number_format($value, 2);
    }

    public function excel(string $filename): BinaryFileResponse
    {
        $s = $this->statement;
        $headings = array_values(array_filter(['التاريخ', 'النوع', 'البيان', $this->showProject ? 'المشروع' : null, 'المرجع', $this->debitLabel, $this->creditLabel, 'الرصيد']));
        $row = fn (array $cells) => array_values(array_filter($cells, fn ($key) => $key !== 'project' || $this->showProject, ARRAY_FILTER_USE_KEY));

        $rows = [];
        if ($s['opening'] != 0) {
            $rows[] = $row(['date' => null, 'kind' => 'رصيد أول المدة', 'description' => null, 'project' => null, 'reference' => null, 'debit' => null, 'credit' => null, 'balance' => $s['opening']]);
        }
        foreach ($s['lines'] as $line) {
            $rows[] = $row([
                'date' => $line['date'], 'kind' => $line['kind'], 'description' => $line['description'], 'project' => $line['project'],
                'reference' => $line['reference'], 'debit' => $line['debit'] ?: null, 'credit' => $line['credit'] ?: null, 'balance' => $line['balance'],
            ]);
        }

        $totals = $row(['date' => 'الإجمالي', 'kind' => null, 'description' => null, 'project' => null, 'reference' => null,
            'debit' => $s['debit'], 'credit' => $s['credit'], 'balance' => $s['closing']]);

        $sheets = [[
            'title' => 'كشف الحساب',
            'meta' => array_merge([$this->title, $this->subtitle], array_map(fn (array $card) => $card[0].': '.$card[1], $this->cards)),
            'headings' => $headings,
            'rows' => $rows,
            'totals' => $totals,
        ]];

        if ($this->pending !== []) {
            $sheets[] = [
                'title' => 'دفعات مراحل مستحقة',
                'headings' => ['الدفعة', 'المشروع', 'المبلغ'],
                'rows' => array_map(fn (array $p) => [$p['title'], $p['project'], $p['amount']], $this->pending),
                'totals' => ['الإجمالي', null, round(array_sum(array_column($this->pending, 'amount')), 2)],
            ];
        }

        return ExcelExport::download($filename, $sheets);
    }

    private static function owed(float $value): string
    {
        return $value == 0 ? '0.00' : number_format(abs($value), 2).($value > 0 ? ' عليه' : ' له');
    }

    /** @param  list<string>  $parts */
    private static function subtitle(array $parts, ?CarbonImmutable $from, ?CarbonImmutable $to): string
    {
        $period = trim(($from ? 'من '.$from->format('d/m/Y').' ' : '').($to ? 'لحد '.$to->format('d/m/Y') : ''));

        return implode(' — ', array_filter([...$parts, $period ?: 'كل الفترات', 'اتطبع '.now()->format('d/m/Y')]));
    }
}
