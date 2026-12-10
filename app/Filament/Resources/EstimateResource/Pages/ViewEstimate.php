<?php

namespace App\Filament\Resources\EstimateResource\Pages;

use App\Enums\EstimateStatus;
use App\Filament\Resources\EstimateResource;
use App\Filament\Resources\ProjectResource;
use App\Models\Estimate;
use App\Services\EstimateService;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * @property Estimate $record
 */
class ViewEstimate extends ViewRecord
{
    protected static string $resource = EstimateResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'مقايسة '.$this->record->number;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->record->project?->name.' · '.$this->record->status->getLabel();
    }

    protected function getHeaderActions(): array
    {
        $canApprove = fn (): bool => (bool) auth()->user()?->can('approve_estimates');

        return [
            Actions\Action::make('send')
                ->label('إرسال للعميل')
                ->icon('heroicon-o-paper-airplane')
                ->color('warning')
                ->visible(fn () => $canApprove() && $this->record->status === EstimateStatus::Issued)
                ->requiresConfirmation()
                ->modalHeading('إرسال المقايسة للعميل')
                ->modalDescription('بعد الإرسال الأرقام بتتقفل ومش هتقدر تعدّل نسب المخاطرة. العميل هيشوفها في البوابة ويوافق أو يطلب تعديل.')
                ->modalSubmitActionLabel('إرسال')
                ->action(function () {
                    app(EstimateService::class)->send($this->record);
                    $this->record->refresh();

                    Notification::make()->title('اتبعتت للعميل')->success()->send();
                }),

            Actions\Action::make('decide')
                ->label('تسجيل قرار العميل')
                ->icon('heroicon-o-hand-raised')
                ->color('success')
                ->visible(fn () => $canApprove() && $this->record->status === EstimateStatus::Sent)
                ->modalDescription('لو العميل وافق أو رد عليك بره البوابة (تليفون، واتساب، ورق)، سجّل قراره هنا نيابة عنه.')
                ->form([
                    Forms\Components\Radio::make('decision')
                        ->label('القرار')
                        ->options([
                            EstimateStatus::Approved->value => 'موافق',
                            EstimateStatus::RevisionRequested->value => 'طالب تعديل',
                            EstimateStatus::Rejected->value => 'رافض',
                        ])
                        ->required()
                        ->live(),
                    Forms\Components\Textarea::make('note')
                        ->label('الملاحظات / التعديلات المطلوبة')
                        ->rows(3)
                        ->required(fn (Get $get) => in_array($get('decision'), ['revision_requested', 'rejected'], true)),
                ])
                ->action(function (array $data) {
                    app(EstimateService::class)->decide(
                        $this->record,
                        EstimateStatus::from($data['decision']),
                        auth()->user(),
                        $data['note'] ?? null,
                        request()->ip(),
                    );
                    $this->record->refresh();

                    Notification::make()->title('اتسجل القرار: '.$this->record->status->getLabel())->success()->send();
                }),

            Actions\Action::make('new_version')
                ->label('نسخة جديدة')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn () => auth()->user()?->can('create_estimates')
                    && in_array($this->record->status, [EstimateStatus::RevisionRequested, EstimateStatus::Rejected, EstimateStatus::Issued], true))
                ->tooltip('عدّل بنود المشروع وكمياتها، وبعدين اصدر نسخة جديدة من تاب المقايسات')
                ->url(fn () => ProjectResource::getUrl('view', ['record' => $this->record->project_id])),

            Actions\ActionGroup::make([
                Actions\Action::make('print')
                    ->label('نسخة العميل')
                    ->icon('heroicon-o-printer')
                    ->url(fn () => route('estimates.print', $this->record), shouldOpenInNewTab: true),
                Actions\Action::make('print_internal')
                    ->label('نسخة داخلية (بالمخاطرة)')
                    ->icon('heroicon-o-lock-closed')
                    ->visible(fn () => auth()->user()?->can('create_estimates'))
                    ->url(fn () => route('estimates.print', ['estimate' => $this->record, 'internal' => 1]), shouldOpenInNewTab: true),
            ])
                ->label('طباعة / PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->button(),
        ];
    }
}
