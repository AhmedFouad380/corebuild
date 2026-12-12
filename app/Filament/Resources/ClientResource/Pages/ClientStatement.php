<?php

namespace App\Filament\Resources\ClientResource\Pages;

use App\Filament\Resources\ClientResource;
use App\Models\Client;
use App\Models\Project;
use App\Services\Statements\StatementDocument;
use Carbon\CarbonImmutable;
use Filament\Actions;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Livewire\Attributes\Url;

/** كشف حساب العميل: what the client owes against what they paid, over all their projects or one. */
class ClientStatement extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ClientResource::class;

    protected static string $view = 'filament.statements.client-statement';

    #[Url]
    public ?string $project = null;

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::canViewStatements() && $this->projectOptions() !== [], 403);
    }

    public static function canViewStatements(): bool
    {
        return StatementDocument::canViewStatements(auth()->user());
    }

    public function getTitle(): string
    {
        return 'كشف حساب العميل: '.$this->getRecord()->name;
    }

    public function getBreadcrumbs(): array
    {
        return [
            ClientResource::getUrl() => 'العملاء',
            $this->getRecord()->name,
            'كشف الحساب',
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('print')->label('طباعة / PDF')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('statements.client', array_filter(['client' => $this->getRecord(), 'project' => $this->project, 'from' => $this->from, 'to' => $this->to, 'autoprint' => 1])), shouldOpenInNewTab: true),
            Actions\Action::make('excel')->label('تصدير Excel')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->url(fn () => route('statements.client', array_filter(['client' => $this->getRecord(), 'project' => $this->project, 'from' => $this->from, 'to' => $this->to, 'format' => 'xlsx']))),
        ];
    }

    /** @return array<int, string> the client's projects the user may see */
    public function projectOptions(): array
    {
        return Project::query()
            ->visibleTo(auth()->user())
            ->where('client_id', $this->getRecord()->getKey())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    protected function getViewData(): array
    {
        /** @var Client $client */
        $client = $this->getRecord();
        $options = $this->projectOptions();
        $document = StatementDocument::client($client, $options, filled($this->project) ? (int) $this->project : null, $this->date($this->from), $this->date($this->to));

        return [
            'document' => $document,
            'statement' => $document->statement,
            'client' => $client,
            'projects' => $options,
        ];
    }

    private function date(?string $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value)->startOfDay() : null;
    }
}
