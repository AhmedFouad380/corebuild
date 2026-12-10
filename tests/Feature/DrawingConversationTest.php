<?php

namespace Tests\Feature;

use App\Contracts\DrawingAnalyzer;
use App\Enums\DrawingAnalysisStatus;
use App\Enums\MaterialUnit;
use App\Enums\WorkSection;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\DrawingAnalysesRelationManager;
use App\Jobs\AnalyzeDrawings;
use App\Models\DrawingAnalysis;
use App\Models\DrawingAnalysisMessage;
use App\Models\Project;
use App\Models\ProjectActivityLog;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\Takeoff\ClaudeDrawingAnalyzer;
use App\Services\Takeoff\DrawingConversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class DrawingConversationTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private User $admin;

    private Project $project;

    private DrawingConversation $conversation;

    /** @var list<array> drafts the fake Claude returns, in order */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['services.anthropic.key' => 'test-key']);

        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        $this->project = $this->makeProject();
        $this->project->update(['project_type' => 'finishing']);
        $this->conversation = app(DrawingConversation::class);

        WorkItem::create(['code' => 'WI-PORCELAIN-FLOOR', 'name' => 'بورسلين أرضيات', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Flooring]);
        WorkItem::create(['code' => 'WI-PAINT-PLASTIC', 'name' => 'دهان بلاستيك', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Painting]);
        Storage::disk('local')->put('drawings/plan.pdf', "%PDF-1.4\n%fake");
    }

    private function draft(string $reply, ?float $length, array $questions, array $changes = []): array
    {
        return [
            'reply' => $reply,
            'changes' => $changes,
            'summary' => 'مطبخ مفتوح',
            'assumptions' => [],
            'questions' => array_map(fn ($q) => ['question' => $q, 'reason' => 'بيأثر على الكمية', 'page' => null], $questions),
            'spaces' => [[
                'ref' => 'S01', 'name' => 'مطبخ', 'type' => 'kitchen', 'count' => 1,
                'length' => $length, 'width' => $length ? 3.1 : null, 'height' => 2.9, 'area' => null, 'perimeter' => null,
                'source_page' => null, 'confidence' => $length ? 'high' : 'low', 'notes' => '',
                'items' => [], 'openings' => [],
            ]],
        ];
    }

    /** A fake Claude: returns the queued drafts and records the requests it was given. */
    private function fakeClaude(): object
    {
        $fake = new class($this) implements DrawingAnalyzer
        {
            public array $requests = [];

            public function __construct(private DrawingConversationTest $test) {}

            public function analyze(DrawingAnalysis $analysis): array
            {
                $this->requests[] = app(ClaudeDrawingAnalyzer::class)->buildRequest($analysis);
                $data = $this->test->nextAnswer();

                return [
                    'data' => $data,
                    'content' => [
                        ['type' => 'thinking', 'thinking' => 'reasoning '.count($this->requests), 'signature' => 'sig-'.count($this->requests)],
                        ['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE)],
                    ],
                    'model' => 'claude-opus-5-5',
                    'usage' => ['input' => 1_000, 'output' => 2_000, 'cache_write' => 10_000, 'cache_write_1h' => 10_000, 'cache_read' => count($this->requests) > 1 ? 12_000 : 0],
                ];
            }
        };

        $this->app->instance(DrawingAnalyzer::class, $fake);

        return $fake;
    }

    public function nextAnswer(): array
    {
        return array_shift($this->answers);
    }

    private function analyzed(): DrawingAnalysis
    {
        $this->answers[] = $this->draft('محتاج مقاسات المطبخ', null, ['أبعاد المطبخ؟', 'نوع الأرضية؟']);
        $analysis = $this->project->drawingAnalyses()->create([
            'kind' => '3d', 'files' => ['drawings/plan.pdf'], 'file_names' => ['drawings/plan.pdf' => 'kitchen.pdf'],
            'status' => DrawingAnalysisStatus::Pending, 'requested_by' => $this->admin->id,
        ]);
        AnalyzeDrawings::dispatchSync($analysis);

        return $analysis->fresh();
    }

    private function assertRefused(callable $action, string $messageContains): void
    {
        try {
            $action();
            $this->fail('Expected the action to be refused.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString($messageContains, $e->getMessage());
        }
    }

    public function test_the_first_run_is_version_one_with_its_raw_blocks_and_a_frozen_prompt(): void
    {
        $this->fakeClaude();
        $analysis = $this->analyzed();

        $this->assertSame(DrawingAnalysisStatus::Completed, $analysis->status);
        $this->assertNotNull($analysis->system_prompt);
        $this->assertStringContainsString('## Conversation', $analysis->system_prompt);
        $this->assertContains('reply', $analysis->output_schema['required']);
        $this->assertContains('changes', $analysis->output_schema['required']);

        $first = $analysis->messages()->sole();
        $this->assertTrue($first->isFromClaude());
        $this->assertSame('محتاج مقاسات المطبخ', $first->body);
        $this->assertSame('sig-1', $first->content[0]['signature']);
        $this->assertSame(1, $analysis->versionCount());
    }

    public function test_a_reply_is_stored_logged_and_queued(): void
    {
        $this->fakeClaude();
        $analysis = $this->analyzed();
        Queue::fake();

        $message = $this->conversation->reply($analysis, $this->admin, [
            ['question' => 'أبعاد المطبخ؟', 'answer' => '4.20 × 3.10'],
            ['question' => 'نوع الأرضية؟', 'unknown' => true],
            ['question' => 'سؤال مش هرد عليه', 'answer' => ''],
        ], 'السقف 2.90');

        $this->assertSame(DrawingAnalysisMessage::USER, $message->role);
        $this->assertCount(2, $message->answers, 'unanswered questions are left out');
        $this->assertTrue($message->answers[1]['unknown']);
        $this->assertSame(DrawingAnalysisStatus::Pending, $analysis->fresh()->status);
        Queue::assertPushed(AnalyzeDrawings::class);
        $this->assertTrue(ProjectActivityLog::where('event_type', 'drawing_analysis_reply')->exists());
    }

    public function test_the_next_request_replays_the_conversation_with_the_same_prefix(): void
    {
        $claude = $this->fakeClaude();
        $analysis = $this->analyzed();
        $frozen = $analysis->system_prompt;

        // The catalog changes meanwhile: the conversation keeps its own.
        WorkItem::create(['code' => 'WI-NEW', 'name' => 'بند جديد', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Flooring]);

        Storage::disk('local')->put('drawings/kitchen-plan.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $this->answers[] = $this->draft('تمام، حدّثت المطبخ', 4.2, ['نوع الأرضية؟'], ['المطبخ بقى 4.20 × 3.10']);
        $this->conversation->reply($analysis, $this->admin, [
            ['question' => 'أبعاد المطبخ؟', 'answer' => '4.20 × 3.10'],
            ['question' => 'نوع الأرضية؟', 'unknown' => true],
        ], 'السقف 2.90', ['drawings/kitchen-plan.png'], ['drawings/kitchen-plan.png' => 'مسقط المطبخ.png']);

        [$first, $second] = $claude->requests;
        $this->assertSame($first['system'], $second['system']);
        $this->assertSame($frozen, $second['system'][0]['text']);
        $this->assertStringNotContainsString('WI-NEW', $second['system'][0]['text']);
        $this->assertSame($first['outputConfig'], $second['outputConfig']);
        $this->assertSame($first['thinking'], $second['thinking']);
        $this->assertSame(['type' => 'adaptive', 'blockBinding' => ['prefixMismatchBehavior' => 'drop_block']], $second['thinking']);
        $this->assertContains('thinking-binding-controls-2026-08-01', $second['betas']);

        $messages = $second['messages'];
        $this->assertSame(['user', 'assistant', 'user'], array_column($messages, 'role'));

        // The first turn is the same bytes, minus the moving cache marker.
        $firstTurn = $first['messages'][0];
        unset($firstTurn['content'][1]['cacheControl']);
        $this->assertSame($firstTurn, $messages[0]);

        // Claude's blocks come back exactly as returned, reasoning included.
        $this->assertSame(['type' => 'thinking', 'thinking' => 'reasoning 1', 'signature' => 'sig-1'], $messages[1]['content'][0]);

        $reply = $messages[2]['content'];
        $this->assertSame('image', $reply[0]['type']);
        $this->assertStringContainsString('Q: أبعاد المطبخ؟', $reply[1]['text']);
        $this->assertStringContainsString('A: 4.20 × 3.10', $reply[1]['text']);
        $this->assertStringContainsString('does not know', $reply[1]['text']);
        $this->assertStringContainsString('السقف 2.90', $reply[1]['text']);
        $this->assertStringContainsString('مسقط المطبخ.png', $reply[1]['text']);
        $this->assertSame(['type' => 'ephemeral', 'ttl' => '1h'], $reply[1]['cacheControl']);

        // Version 2 replaces the draft; costs add up.
        $analysis->refresh();
        $this->assertSame(DrawingAnalysisStatus::Completed, $analysis->status);
        $this->assertSame(2, $analysis->versionCount());
        $this->assertSame(4.2, $analysis->draftSpaces()[0]['length']);
        $this->assertCount(1, $analysis->questions());
        $this->assertSame(2_000, $analysis->input_tokens);
        $this->assertSame(12_000, $analysis->cache_read_tokens);
        // Each turn: 1k × $4 + 2k × $20 + 10k × $8 (1-hour writes); the second also 12k × $0.20.
        $this->assertSame('0.1240', $analysis->messages()->where('role', 'assistant')->first()->cost_usd);
        $this->assertSame('0.2504', $analysis->cost_usd);
    }

    public function test_analyses_from_before_conversations_can_be_continued(): void
    {
        $claude = $this->fakeClaude();
        $old = $this->draft('', null, ['أبعاد المطبخ؟']);
        unset($old['reply'], $old['changes']);
        $analysis = $this->project->drawingAnalyses()->create([
            'kind' => '3d', 'files' => ['drawings/plan.pdf'], 'status' => DrawingAnalysisStatus::Completed,
            'result' => $old, 'model' => 'claude-opus-5-5', 'cost_usd' => 0.19,
        ]);

        $this->answers[] = $this->draft('تمام', 4.2, []);
        $this->conversation->reply($analysis, $this->admin, [['question' => 'أبعاد المطبخ؟', 'answer' => '4.20 × 3.10']], null);

        $messages = $claude->requests[0]['messages'];
        $this->assertSame(['user', 'assistant', 'user'], array_column($messages, 'role'));
        $this->assertSame([['type' => 'text', 'text' => json_encode($old, JSON_UNESCAPED_UNICODE)]], $messages[1]['content']);

        $analysis->refresh();
        $this->assertSame(['assistant', 'user', 'assistant'], $analysis->messages->pluck('role')->all());
        $this->assertSame(2, $analysis->versionCount());
        $this->assertNotNull($analysis->system_prompt, 'frozen from now on');
    }

    public function test_replies_are_refused_when_the_conversation_is_closed(): void
    {
        $this->fakeClaude();
        $analysis = $this->analyzed();
        $answer = [['question' => 'أبعاد المطبخ؟', 'answer' => '4 × 3']];

        $this->assertRefused(fn () => $this->conversation->reply($analysis, $this->admin, [['question' => 'أبعاد المطبخ؟', 'answer' => '']], '  '), 'اكتب رد على سؤال واحد');

        $supervisor = $this->userWithRole('supervisor');
        $this->assertRefused(fn () => $this->conversation->reply($analysis, $supervisor, $answer, null), 'ليس لديك صلاحية');

        $analysis->update(['status' => DrawingAnalysisStatus::Processing]);
        $this->assertRefused(fn () => $this->conversation->reply($analysis, $this->admin, $answer, null), 'لسه بيرد');

        $analysis->update(['status' => DrawingAnalysisStatus::Imported]);
        $this->assertRefused(fn () => $this->conversation->reply($analysis, $this->admin, $answer, null), 'المحادثة اتقفلت');

        config(['services.anthropic.max_replies' => 1]);
        $analysis->update(['status' => DrawingAnalysisStatus::Completed]);
        $this->answers[] = $this->draft('تمام', 4, []);
        $this->conversation->reply($analysis, $this->admin, $answer, null);
        $this->assertRefused(fn () => $this->conversation->reply($analysis->fresh(), $this->admin, $answer, null), 'للحد الأقصى للردود');
    }

    public function test_a_failed_reply_can_be_discarded_back_to_the_last_version(): void
    {
        $this->fakeClaude();
        $analysis = $this->analyzed();

        $this->app->instance(DrawingAnalyzer::class, new class implements DrawingAnalyzer
        {
            public function analyze(DrawingAnalysis $analysis): array
            {
                throw new RuntimeException('Claude مش متاح');
            }
        });
        Storage::disk('local')->put('drawings/1/replies/extra.pdf', '%PDF');
        $this->conversation->reply($analysis, $this->admin, [], 'جرّب تاني', ['drawings/1/replies/extra.pdf']);

        $analysis->refresh();
        $this->assertSame(DrawingAnalysisStatus::Failed, $analysis->status);
        $this->assertNotNull($this->conversation->failedReply($analysis));
        $this->assertSame(1, $analysis->versionCount(), 'the last good draft is kept');

        $this->conversation->discardFailedReply($analysis, $this->admin);

        $analysis->refresh();
        $this->assertSame(DrawingAnalysisStatus::Completed, $analysis->status);
        $this->assertSame(1, $analysis->messages()->count());
        Storage::disk('local')->assertMissing('drawings/1/replies/extra.pdf');
        $this->assertRefused(fn () => $this->conversation->discardFailedReply($analysis, $this->admin), 'مفيش رد فاشل');
    }

    public function test_deleting_an_analysis_removes_its_reply_files(): void
    {
        $this->fakeClaude();
        $analysis = $this->analyzed();
        Storage::disk('local')->put('drawings/1/replies/extra.pdf', '%PDF');
        $this->answers[] = $this->draft('تمام', 4, []);
        $this->conversation->reply($analysis, $this->admin, [], 'ملف زيادة', ['drawings/1/replies/extra.pdf']);

        $analysis->fresh()->delete();

        Storage::disk('local')->assertMissing('drawings/1/replies/extra.pdf');
        Storage::disk('local')->assertMissing('drawings/plan.pdf');
        $this->assertSame(0, DrawingAnalysisMessage::count());
    }

    public function test_the_engineer_answers_from_the_screen_and_reads_the_new_version(): void
    {
        $this->fakeClaude();
        $analysis = $this->analyzed();
        $this->answers[] = $this->draft('حدّثت المطبخ', 4.2, ['نوع الأرضية؟'], ['المطبخ بقى 4.20 × 3.10']);

        $component = Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertOk()
            ->assertTableActionVisible('conversation', $analysis)
            ->mountTableAction('conversation', $analysis)
            ->assertSee('محتاج مقاسات المطبخ')
            ->assertSee('أبعاد المطبخ؟');

        $answers = $component->get('mountedTableActionsData.0.answers');
        $keys = array_keys($answers);
        $component
            ->set("mountedTableActionsData.0.answers.{$keys[0]}.answer", '4.20 × 3.10')
            ->set("mountedTableActionsData.0.answers.{$keys[1]}.unknown", true)
            ->set('mountedTableActionsData.0.files', [UploadedFile::fake()->image('kitchen.jpg')])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $analysis->refresh();
        $user = $analysis->messages()->where('role', 'user')->sole();
        $this->assertSame('4.20 × 3.10', $user->answers[0]['answer']);
        $this->assertTrue($user->answers[1]['unknown']);
        $this->assertCount(1, $user->files);
        Storage::disk('local')->assertExists($user->files[0]);
        $this->assertSame('kitchen.jpg', $user->fileName($user->files[0]));
        $this->assertSame(2, $analysis->versionCount());

        Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('conversation', $analysis)
            ->assertSee('النسخة 2')
            ->assertSee('المطبخ بقى 4.20 × 3.10')
            ->assertSee('kitchen.jpg');

        // After import the thread stays readable but closed.
        $analysis->update(['status' => DrawingAnalysisStatus::Imported, 'imported_at' => now()]);
        Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('conversation', $analysis->fresh())
            ->assertSee('المحادثة اتقفلت')
            ->assertDontSee('ابعت لـ Claude');
    }

    public function test_import_warns_about_open_questions(): void
    {
        $this->fakeClaude();
        $analysis = $this->analyzed();

        Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('import', $analysis)
            ->assertSee('لسه في 2 سؤال مفتوح');
    }
}
