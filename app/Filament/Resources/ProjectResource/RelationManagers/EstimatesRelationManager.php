<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\EstimateStatus;
use App\Filament\Resources\EstimateResource;
use App\Models\Estimate;
use App\Models\Project;
use App\Services\EstimateService;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * The project's estimate versions, and issuing a new one from the current project items.
 */
class EstimatesRelationManager extends RelationManager
{
    protected static string $relationship = 'estimates';

    protected static ?string $title = 'المقايسات';

    protected static ?string $modelLabel = 'مقايسة';

    protected static ?string $icon = 'heroicon-o-document-check';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return (bool) $user?->can('view_estimates') && ! $user->hasRole('client');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('number')
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->label('رقم المقايسة')
                    ->weight('bold')
                    ->description(fn (Estimate $record) => $record->pricingModelLabel()),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->description(fn (Estimate $record) => $record->id === $this->getOwnerRecord()->approved_estimate_id ? 'الميزانية المعتمدة' : null),
                Tables\Columns\TextColumn::make('cost_total')
                    ->label('التكلفة')
                    ->money('EGP'),
                Tables\Columns\TextColumn::make('risk_total')
                    ->label('الاحتياطي')
                    ->money('EGP')
                    ->color('warning'),
                Tables\Columns\TextColumn::make('fee_total')
                    ->label('الأتعاب')
                    ->money('EGP'),
                Tables\Columns\TextColumn::make('grand_total')
                    ->label('الإجمالي المتوقع')
                    ->money('EGP')
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('issued_at')
                    ->label('صدرت')
                    ->date('d/m/Y'),
            ])
            ->headerActions([
                $this->issueAction(),
            ])
            ->actions([
                Tables\Actions\Action::make('open')
                    ->label('فتح')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Estimate $record) => EstimateResource::getUrl('view', ['record' => $record])),
                Tables\Actions\Action::make('print')
                    ->label('طباعة')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->url(fn (Estimate $record) => route('estimates.print', $record), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading('مفيش مقايسات للمشروع ده')
            ->emptyStateDescription('ضيف بنود المشروع وكمياتها من تاب "بنود المشروع والخامات"، وبعدين اصدر المقايسة من هنا.')
            ->emptyStateIcon('heroicon-o-document-check');
    }

    private function issueAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('issue')
            ->label('إصدار مقايسة')
            ->icon('heroicon-o-document-plus')
            ->color('warning')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('create', Estimate::class))
            ->modalHeading(fn () => 'إصدار مقايسة جديدة (نسخة '.((int) $this->getOwnerRecord()->estimates()->max('version') + 1).')')
            ->modalDescription('المقايسة بتتقفل على بنود المشروع وأسعارها دلوقتي. أي تعديل بعد كده محتاج نسخة جديدة، والنسخ القديمة اللي لسه ما اتعتمدتش بتتلغي.')
            ->modalWidth('4xl')
            ->modalSubmitActionLabel('إصدار')
            ->fillForm(fn () => app(EstimateService::class)->defaults($this->getOwnerRecord()) + ['refresh_prices' => true])
            ->form(function () {
                $readiness = app(EstimateService::class)->readiness($this->getOwnerRecord());

                return [
                    Forms\Components\Placeholder::make('readiness')
                        ->hiddenLabel()
                        ->content(static::readinessHtml($readiness)),

                    Forms\Components\Section::make('التسعير')
                        ->schema([
                            Forms\Components\Select::make('pricing_model')
                                ->label('طريقة التسعير')
                                ->options([
                                    'cost_plus_percent' => 'بالتكلفة الفعلية + نسبة الإشراف',
                                    'fixed_price' => 'سعر ثابت (مقطوعية)',
                                    'hybrid' => 'مختلط',
                                ])
                                ->helperText(fn (Get $get) => $get('pricing_model') === 'fixed_price'
                                    ? 'الاحتياطي والأتعاب هيبقوا جوه سعر كل بند، والعميل مش هيشوفهم منفصلين.'
                                    : 'العميل هيشوف التكلفة، والأتعاب على المصروف الفعلي، والاحتياطي سطر منفصل بيرجعله لو ما اتصرفش.')
                                ->required()
                                ->live()
                                ->native(false),
                            Forms\Components\TextInput::make('fee_percent')
                                ->label('نسبة الإشراف / الأتعاب')
                                ->helperText('على التكلفة بس، مش على الاحتياطي')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(100)
                                ->suffix('%')
                                ->required(),
                            Forms\Components\DatePicker::make('valid_until')
                                ->label('العرض ساري حتى'),
                        ])
                        ->columns(3),

                    Forms\Components\Section::make('المخاطرة (احتياطي تقلب الأسعار)')
                        ->description('السيستم بيحسب لكل خامة: الأكبر بين النسبة الأساسية ومخاطرة الخامة + الزيادة الشهرية × الشهور لحد ما البند يبدأ. تقدر تعدّل أي بند بعد الإصدار وقبل الإرسال.')
                        ->schema([
                            Forms\Components\DatePicker::make('expected_start_date')
                                ->label('البداية المتوقعة')
                                ->required(),
                            Forms\Components\TextInput::make('duration_months')
                                ->label('مدة المشروع')
                                ->numeric()
                                ->minValue(0.5)
                                ->suffix('شهر')
                                ->required(),
                            Forms\Components\TextInput::make('material_risk_percent')
                                ->label('مخاطرة الخامات الأساسية')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(50)
                                ->suffix('%')
                                ->required(),
                            Forms\Components\TextInput::make('monthly_escalation_percent')
                                ->label('زيادة الأسعار المتوقعة شهرياً')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(20)
                                ->suffix('%')
                                ->required(),
                            Forms\Components\TextInput::make('labor_risk_percent')
                                ->label('مخاطرة المصنعية')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(50)
                                ->suffix('%')
                                ->required(),
                        ])
                        ->columns(5),

                    Forms\Components\Textarea::make('terms')
                        ->label('الشروط')
                        ->helperText('سيبها فاضية عشان الشروط الافتراضية حسب طريقة التسعير')
                        ->rows(3),
                    Forms\Components\Textarea::make('notes')
                        ->label('ملاحظات داخلية')
                        ->rows(2),

                    Forms\Components\Toggle::make('refresh_prices')
                        ->label('حدّث أسعار خامات البنود بأسعار النهارده قبل الإصدار')
                        ->helperText('لو قفلته، المقايسة هتاخد الأسعار المكتوبة في البنود زي ما هي'),
                    Forms\Components\Checkbox::make('confirm_stale')
                        ->label('عارف إن فيه أسعار قديمة وعايز أكمّل')
                        ->accepted()
                        ->visible(fn () => $readiness['stale'] !== []),
                ];
            })
            ->action(function (array $data) {
                $refresh = (bool) ($data['refresh_prices'] ?? true);
                unset($data['refresh_prices'], $data['confirm_stale']);

                $estimate = app(EstimateService::class)->issue($this->getOwnerRecord(), $data, $refresh);

                Notification::make()
                    ->title('اتصدرت المقايسة '.$estimate->number)
                    ->body('راجع نسب المخاطرة وبعدين ابعتها للعميل.')
                    ->success()
                    ->send();

                $this->redirect(EstimateResource::getUrl('view', ['record' => $estimate]));
            });
    }

    /**
     * @param  array{items: int, missing: list<string>, stale: list<string>}  $readiness
     */
    private static function readinessHtml(array $readiness): HtmlString
    {
        $box = fn (string $color, string $body) => '<div style="padding:10px 14px;border-radius:10px;margin-bottom:8px;background:'.$color.'1a;border:1px solid '.$color.'66;">'.$body.'</div>';

        $html = $readiness['items'] > 0
            ? $box('#10b981', '✔ <strong>'.$readiness['items'].'</strong> بند بكميات هيدخلوا المقايسة.')
            : $box('#ef4444', '✖ مفيش بنود بكميات. ضيف البنود واكتب كمياتها الأول.');

        if ($readiness['missing'] !== []) {
            $html .= $box('#ef4444', '✖ خامات من غير سعر (لازم تسجّل سعرها الأول): '.e(implode('، ', $readiness['missing'])));
        }

        if ($readiness['stale'] !== []) {
            $html .= $box('#f59e0b', '⚠ خامات سعرها قديم: '.e(implode('، ', $readiness['stale'])).'. يفضل تحدّث أسعارها من شاشة الخامات قبل الإصدار.');
        }

        return new HtmlString($html);
    }
}
