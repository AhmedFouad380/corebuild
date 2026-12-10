<?php

namespace App\Filament\Client\Resources\EstimateResource\Pages;

use App\Enums\EstimateStatus;
use App\Filament\Client\Resources\EstimateResource;
use App\Models\Estimate;
use App\Services\EstimateService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The client reads the estimate and answers it. The decision is stored with the time, the
 * user and the IP address.
 *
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
        return $this->record->status === EstimateStatus::Sent
            ? 'راجع البنود والأسعار، وبعدين وافق أو اطلب التعديلات اللي محتاجها.'
            : $this->record->status->getLabel();
    }

    protected function getHeaderActions(): array
    {
        $waiting = fn (): bool => $this->record->status === EstimateStatus::Sent;

        return [
            Actions\Action::make('approve')
                ->label('موافق على المقايسة')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible($waiting)
                ->requiresConfirmation()
                ->modalHeading('الموافقة على المقايسة')
                ->modalDescription(fn () => $this->record->isTransparent()
                    ? 'الحساب النهائي هيبقى بالمصروف الفعلي بالفواتير + نسبة الإشراف. احتياطي تقلب الأسعار بيتحصل مع الدفعات وأي جزء ما اتصرفش بيرجعلك.'
                    : 'السعر ثابت للبنود والكميات الموضحة، وأي إضافة بتبقى بأمر تغيير توافق عليه.')
                ->form([
                    Forms\Components\Checkbox::make('agree')
                        ->label('قريت البنود والشروط وموافق عليها')
                        ->accepted(),
                ])
                ->modalSubmitActionLabel('موافق')
                ->action(fn () => $this->decide(EstimateStatus::Approved, null)),

            Actions\Action::make('request_revision')
                ->label('طلب تعديل')
                ->icon('heroicon-o-pencil-square')
                ->color('info')
                ->visible($waiting)
                ->form([
                    Forms\Components\Textarea::make('note')
                        ->label('إيه التعديلات اللي محتاجها؟')
                        ->placeholder('مثال: عايز سيراميك المطبخ نوع تاني، وشيلوا بند الجبس من أوضة الأطفال')
                        ->rows(4)
                        ->required(),
                ])
                ->modalSubmitActionLabel('إرسال الطلب')
                ->action(fn (array $data) => $this->decide(EstimateStatus::RevisionRequested, $data['note'])),

            Actions\Action::make('reject')
                ->label('رفض')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->outlined()
                ->visible($waiting)
                ->form([
                    Forms\Components\Textarea::make('note')
                        ->label('سبب الرفض')
                        ->rows(3)
                        ->required(),
                ])
                ->modalSubmitActionLabel('رفض المقايسة')
                ->action(fn (array $data) => $this->decide(EstimateStatus::Rejected, $data['note'])),

            Actions\Action::make('print')
                ->label('طباعة / PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn () => route('estimates.print', $this->record), shouldOpenInNewTab: true),
        ];
    }

    private function decide(EstimateStatus $decision, ?string $note): void
    {
        app(EstimateService::class)->decide($this->record, $decision, auth()->user(), $note, request()->ip());
        $this->record->refresh();

        Notification::make()
            ->title(match ($decision) {
                EstimateStatus::Approved => 'شكراً، اتسجلت موافقتك على المقايسة',
                EstimateStatus::RevisionRequested => 'طلب التعديل وصل لمهندس المشروع',
                default => 'اتسجل رفضك للمقايسة',
            })
            ->success()
            ->send();
    }
}
