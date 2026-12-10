<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Models\ProjectActivityLog;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class ActivityLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'activityLogs';
    protected static ?string $title = 'سجل التعديلات والعمليات الشامل (Audit Log)';
    protected static ?string $modelLabel = 'سجل تعديل';
    protected static ?string $pluralModelLabel = 'سجل التعديلات والعمليات';

    public function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('التاريخ والوقت')
                    ->dateTime('d M Y - H:i:s')
                    ->icon('heroicon-m-clock')
                    ->color('gray')
                    ->sortable(),

                Tables\Columns\TextColumn::make('event_type')
                    ->label('نوع العملية')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'create' => '✨ إنشاء / إضافة',
                        'update' => '✏️ تعديل بيانات',
                        'delete' => '🗑️ حذف',
                        'approved' => '✅ اعتماد وتأكيد',
                        'rejected' => '❌ رفض / إعادة',
                        'submitted' => '📤 تسليم ورفع',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'create' => 'success',
                        'update' => 'warning',
                        'delete' => 'danger',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        'submitted' => 'info',
                        default => 'primary',
                    }),

                Tables\Columns\TextColumn::make('title')
                    ->label('العملية المنفذة')
                    ->weight('bold')
                    ->searchable(),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('القائم بالعملية')
                    ->icon('heroicon-m-user-circle')
                    ->default('النظام الآلي')
                    ->color('primary')
                    ->searchable(),

                Tables\Columns\TextColumn::make('description')
                    ->label('التفاصيل')
                    ->color('gray')
                    ->limit(50),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('event_type')
                    ->label('نوع العملية')
                    ->options([
                        'create' => 'إنشاء / إضافة',
                        'update' => 'تعديل',
                        'delete' => 'حذف',
                        'approved' => 'اعتماد',
                        'rejected' => 'رفض',
                        'submitted' => 'رفع وتسليم',
                    ]),

                Tables\Filters\SelectFilter::make('user_id')
                    ->label('المستخدم')
                    ->options(User::pluck('name', 'id'))
                    ->searchable(),

                Tables\Filters\Filter::make('created_at')
                    ->label('الفترة الزمنية')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('view_diff')
                    ->label('تفاصيل التعديل القديم والجديد')
                    ->icon('heroicon-m-document-magnifying-glass')
                    ->color('primary')
                    ->modalHeading(fn (ProjectActivityLog $record) => "سجل عملية: {$record->title}")
                    ->modalDescription(fn (ProjectActivityLog $record) => "تمت بواسطة: " . ($record->user?->name ?? 'النظام') . " في: " . $record->created_at->format('Y-m-d H:i:s'))
                    ->form(function (ProjectActivityLog $record) {
                        $props = $record->properties ?? [];
                        $changes = $props['changes'] ?? [];

                        if (empty($changes)) {
                            return [
                                Forms\Components\Placeholder::make('no_changes')
                                    ->label('التفاصيل')
                                    ->content($record->description ?: 'لا توجد حقول تفصيلية مسجلة لهذه العملية.'),
                            ];
                        }

                        $html = '<div class="space-y-4 text-sm" style="direction: rtl; font-family: Cairo, Tajawal, sans-serif;">';
                        $html .= '<table class="w-full border-collapse border border-slate-700 text-right rounded-lg overflow-hidden">';
                        $html .= '<thead class="bg-slate-800 text-slate-200">
                                    <tr>
                                        <th class="p-2 border border-slate-700 w-1/4">الحقل / البيان</th>
                                        <th class="p-2 border border-slate-700 w-3/8 text-rose-400">القيمة السابقة (قبل التعديل)</th>
                                        <th class="p-2 border border-slate-700 w-3/8 text-emerald-400">القيمة الجديدة (بعد التعديل)</th>
                                    </tr>
                                  </thead>';
                        $html .= '<tbody>';

                        foreach ($changes as $field => $data) {
                            $label = $data['label'] ?? $field;
                            $oldVal = $data['old'] ?? '—';
                            $newVal = $data['new'] ?? '—';

                            $html .= '<tr class="border-b border-slate-800 hover:bg-slate-800/40">
                                        <td class="p-2 border border-slate-700 font-semibold text-amber-300">' . htmlspecialchars($label) . '</td>
                                        <td class="p-2 border border-slate-700 bg-rose-950/20 text-rose-300 line-through">' . htmlspecialchars((string)$oldVal) . '</td>
                                        <td class="p-2 border border-slate-700 bg-emerald-950/20 text-emerald-300 font-medium">' . htmlspecialchars((string)$newVal) . '</td>
                                      </tr>';
                        }

                        $html .= '</tbody></table></div>';

                        return [
                            Forms\Components\Placeholder::make('diff_view')
                                ->label('مقارنة القيم السابقة والمعدلة')
                                ->content(new HtmlString($html)),
                        ];
                    })
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق'),
            ])
            ->bulkActions([]);
    }
}
