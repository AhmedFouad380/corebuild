<?php

namespace Tests\Feature;

use App\Contracts\DrawingAnalyzer;
use App\Enums\DrawingAnalysisStatus;
use App\Enums\MaterialUnit;
use App\Enums\TakeoffSpaceType;
use App\Enums\WorkSection;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\DrawingAnalysesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\TakeoffSpacesRelationManager;
use App\Jobs\AnalyzeDrawings;
use App\Models\DrawingAnalysis;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\TakeoffSpace;
use App\Models\WorkItem;
use App\Services\Takeoff\ClaudeDrawingAnalyzer;
use App\Services\Takeoff\DrawingAnalysisImporter;
use App\Services\TakeoffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class DrawingAnalysisTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private WorkItem $floor;

    private WorkItem $paint;

    private WorkItem $door;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['services.anthropic.key' => 'test-key']);

        $this->actingAs($this->userWithRole('admin'));
        $this->project = $this->makeProject();
        $this->project->update(['project_type' => 'finishing']);

        $this->floor = WorkItem::create(['code' => 'WI-PORCELAIN-FLOOR', 'name' => 'بورسلين أرضيات', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Flooring]);
        $this->paint = WorkItem::create(['code' => 'WI-PAINT-PLASTIC', 'name' => 'دهان بلاستيك', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Painting]);
        $this->door = WorkItem::create(['code' => 'WI-INT-DOOR', 'name' => 'باب خشب', 'unit' => MaterialUnit::Piece, 'section' => WorkSection::Carpentry]);
        WorkItem::create(['code' => 'WI-CONCRETE', 'name' => 'خرسانة', 'unit' => MaterialUnit::CubicMeter, 'section' => WorkSection::Concrete, 'project_types' => ['construction']]);
    }

    /** What Claude would return for a bedroom and a corridor sharing a door. */
    private function draft(): array
    {
        $item = fn (string $code, string $basis, array $extra = []) => $extra + [
            'work_item_code' => $code, 'basis' => $basis, 'from_height' => null, 'to_height' => null,
            'quantity' => null, 'confidence' => 'high', 'notes' => '',
        ];

        return [
            'summary' => 'شقة فيها أوضتين',
            'assumptions' => ['ارتفاع السقف 2.90 مفترض'],
            'questions' => [['question' => 'نوع الأرضيات؟', 'reason' => 'مش مكتوب', 'page' => 2]],
            'spaces' => [
                [
                    'ref' => 'S03', 'name' => 'نوم (S03)', 'type' => 'bedroom', 'count' => 1,
                    'length' => 4, 'width' => 3.5, 'height' => 3, 'area' => null, 'perimeter' => null,
                    'source_page' => 2, 'confidence' => 'medium', 'notes' => 'أعمدة بارزة',
                    'items' => [
                        $item('WI-PORCELAIN-FLOOR', 'floor_area'),
                        $item('WI-PAINT-PLASTIC', 'wall_area'),
                        $item('WI-UNKNOWN', 'floor_area'),
                        $item('WI-PAINT-PLASTIC', 'wall_area', ['from_height' => 2, 'to_height' => 1]),
                    ],
                    'openings' => [
                        ['code' => 'D01', 'kind' => 'door', 'width' => 0.9, 'height' => 2.1, 'sill_height' => null, 'count' => 1,
                            'other_space_ref' => 'S05', 'work_item_code' => 'WI-INT-DOOR', 'notes' => ''],
                        ['code' => 'W01', 'kind' => 'window', 'width' => 1.5, 'height' => 1.2, 'sill_height' => 0.9, 'count' => 1,
                            'other_space_ref' => null, 'work_item_code' => null, 'notes' => 'الجلسة TBC'],
                    ],
                ],
                [
                    'ref' => 'S05', 'name' => 'طرقة (S05)', 'type' => 'corridor', 'count' => 1,
                    'length' => 5, 'width' => 1.2, 'height' => 3, 'area' => null, 'perimeter' => null,
                    'source_page' => null, 'confidence' => 'high', 'notes' => '',
                    'items' => [$item('WI-PAINT-PLASTIC', 'wall_area')],
                    'openings' => [],
                ],
            ],
        ];
    }

    private function fakeAnalyzer(?\Throwable $error = null): void
    {
        $data = $this->draft();

        $this->app->instance(DrawingAnalyzer::class, new class($data, $error) implements DrawingAnalyzer
        {
            public function __construct(private array $data, private ?\Throwable $error) {}

            public function analyze(DrawingAnalysis $analysis): array
            {
                if ($this->error) {
                    throw $this->error;
                }

                return [
                    'data' => $this->data,
                    'model' => 'claude-opus-5-5',
                    'usage' => ['input' => 20_000, 'output' => 3_000, 'cache_write' => 4_000, 'cache_read' => 0],
                ];
            }
        });
    }

    private function completedAnalysis(): DrawingAnalysis
    {
        return $this->project->drawingAnalyses()->create([
            'kind' => '2d', 'files' => [], 'status' => DrawingAnalysisStatus::Completed, 'result' => $this->draft(),
        ]);
    }

    public function test_request_sends_drawings_with_cached_catalog_and_strict_schema(): void
    {
        Storage::disk('local')->put('drawings/plan.pdf', "%PDF-1.4\n%fake");
        Storage::disk('local')->put('drawings/render.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $analysis = $this->project->drawingAnalyses()->create([
            'kind' => 'both', 'files' => ['drawings/plan.pdf', 'drawings/render.png'],
            'file_names' => ['drawings/plan.pdf' => 'EM-MAD.pdf'], 'instructions' => 'ارتفاع السقف 2.95',
        ]);

        $request = app(ClaudeDrawingAnalyzer::class)->buildRequest($analysis->fresh());
        $content = $request['messages'][0]['content'];

        $this->assertSame('claude-opus-5-5', $request['model']);
        $this->assertSame(['type' => 'ephemeral', 'ttl' => '1h'], $request['system'][0]['cacheControl']);
        $this->assertSame(['type' => 'ephemeral', 'ttl' => '1h'], $content[2]['cacheControl'], 'the drawings are cached for the conversation');
        $this->assertStringContainsString('WI-PORCELAIN-FLOOR | بورسلين أرضيات | م²', $request['system'][0]['text']);
        $this->assertStringNotContainsString('WI-CONCRETE', $request['system'][0]['text']);   // other project type
        $this->assertSame('document', $content[0]['type']);
        $this->assertSame('application/pdf', $content[0]['source']['mediaType']);
        $this->assertSame('EM-MAD.pdf', $content[0]['title']);
        $this->assertSame('image', $content[1]['type']);
        $this->assertSame('image/png', $content[1]['source']['mediaType']);
        $this->assertStringContainsString('ارتفاع السقف 2.95', $content[2]['text']);
        $this->assertSame('high', $request['outputConfig']['effort']);
        $this->assertSame('default', $request['fallbacks']);

        $schema = $request['outputConfig']['format']['schema'];
        $codes = $schema['properties']['spaces']['items']['properties']['items']['items']['properties']['work_item_code']['enum'];
        $this->assertSame(['WI-INT-DOOR', 'WI-PAINT-PLASTIC', 'WI-PORCELAIN-FLOOR'], $codes);
        $this->assertStrictObjects($schema);
    }

    /** Structured outputs: every object lists all its properties as required and allows no others. */
    private function assertStrictObjects(array $schema): void
    {
        if (($schema['type'] ?? null) === 'object') {
            $this->assertFalse($schema['additionalProperties']);
            $this->assertSame(array_keys($schema['properties']), $schema['required']);
        }

        foreach ($schema as $value) {
            if (is_array($value)) {
                $this->assertStrictObjects($value);
            }
        }
    }

    public function test_job_stores_the_result_and_its_cost(): void
    {
        $this->fakeAnalyzer();
        $analysis = $this->project->drawingAnalyses()->create(['kind' => '2d', 'files' => []]);

        AnalyzeDrawings::dispatchSync($analysis);

        $analysis->refresh();
        $this->assertSame(DrawingAnalysisStatus::Completed, $analysis->status);
        $this->assertCount(2, $analysis->draftSpaces());
        $this->assertSame(20_000, $analysis->input_tokens);
        // 20k × $4 + 3k × $20 + 4k × $5 per million
        $this->assertSame('0.1600', $analysis->cost_usd);
        $this->assertNotNull($analysis->completed_at);
    }

    public function test_job_records_failures_without_retrying(): void
    {
        $this->fakeAnalyzer(new RuntimeException('Claude رفض يكمل التحليل.'));
        $analysis = $this->project->drawingAnalyses()->create(['kind' => '2d', 'files' => []]);

        AnalyzeDrawings::dispatchSync($analysis);

        $this->assertSame(DrawingAnalysisStatus::Failed, $analysis->fresh()->status);
        $this->assertSame('Claude رفض يكمل التحليل.', $analysis->fresh()->error);
        $this->assertSame(1, (new AnalyzeDrawings($analysis))->tries);
    }

    public function test_import_creates_drafts_that_count_only_after_review(): void
    {
        $analysis = $this->completedAnalysis();

        $result = app(DrawingAnalysisImporter::class)->import($analysis, auth()->user());

        $this->assertSame(2, $result['spaces']);
        $this->assertSame(3, $result['items']);
        $this->assertSame(2, $result['openings']);
        $this->assertCount(2, $result['skipped']);
        $this->assertSame(DrawingAnalysisStatus::Imported, $analysis->fresh()->status);

        $bedroom = TakeoffSpace::where('name', 'نوم (S03)')->firstOrFail();
        $corridor = TakeoffSpace::where('name', 'طرقة (S05)')->firstOrFail();
        $this->assertTrue($bedroom->isUnreviewedDraft());
        $this->assertSame(TakeoffSpaceType::Bedroom, $bedroom->type);
        $this->assertSame('أعمدة بارزة · ثقة متوسطة · صفحة 2', $bedroom->notes);
        $this->assertSame($corridor->id, $bedroom->openings()->where('code', 'D01')->value('other_space_id'));

        $service = app(TakeoffService::class);
        $this->assertTrue($service->compute($this->project)->isEmpty());

        app(DrawingAnalysisImporter::class)->confirm([$bedroom]);
        $rows = $service->compute($this->project);
        $this->assertSame(14.0, $rows[$this->floor->id]['quantity']);
        // the corridor is still a draft: its walls don't count
        $this->assertSame(41.31, $rows[$this->paint->id]['quantity']);

        app(DrawingAnalysisImporter::class)->confirm([$corridor]);
        // corridor 12.4 × 3 − the bedroom door 0.9 × 2.1
        $this->assertSame(76.62, $service->compute($this->project)[$this->paint->id]['quantity']);

        $this->expectException(BusinessRuleException::class);
        app(DrawingAnalysisImporter::class)->import($analysis->fresh());
    }

    public function test_reimport_replaces_unreviewed_drafts_only(): void
    {
        $importer = app(DrawingAnalysisImporter::class);
        $importer->import($this->completedAnalysis());
        $importer->confirm(TakeoffSpace::where('name', 'نوم (S03)')->get());
        $manual = $this->project->takeoffSpaces()->create(['name' => 'يدوي', 'type' => TakeoffSpaceType::Other]);

        $importer->import($this->completedAnalysis(), replaceDrafts: true);

        $this->assertSame(2, TakeoffSpace::where('name', 'نوم (S03)')->count());       // the confirmed one + the new draft
        $this->assertSame(1, TakeoffSpace::where('name', 'طرقة (S05)')->count());      // old draft replaced
        $this->assertTrue($manual->exists && $manual->fresh() !== null);
    }

    public function test_engineer_uploads_reads_the_result_imports_and_confirms(): void
    {
        $this->fakeAnalyzer();

        Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->mountTableAction('analyze')
            ->setTableActionData([
                'files' => [UploadedFile::fake()->create('EM-MAD.pdf', 200, 'application/pdf')],
                'kind' => '2d',
                'instructions' => 'السقف 2.90',
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $analysis = DrawingAnalysis::firstOrFail();
        $this->assertSame(DrawingAnalysisStatus::Completed, $analysis->status);   // the sync queue ran the job
        $this->assertSame('EM-MAD.pdf', $analysis->fileName($analysis->files[0]));
        Storage::disk('local')->assertExists($analysis->files[0]);

        Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords([$analysis])
            ->mountTableAction('result', $analysis)
            ->assertSee('نوع الأرضيات؟')
            ->assertSee('ارتفاع السقف 2.90 مفترض')
            ->assertSee('$0.16');

        Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callTableAction('import', $analysis, ['replace_drafts' => true])
            ->assertHasNoTableActionErrors();

        $bedroom = TakeoffSpace::where('name', 'نوم (S03)')->firstOrFail();

        Livewire::test(TakeoffSpacesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertSee('ذكاء اصطناعي – مسودة')
            ->assertSee('مستنية مراجعة')
            ->assertTableActionVisible('confirm', $bedroom)
            ->callTableAction('confirm', $bedroom);

        $this->assertNotNull($bedroom->fresh()->reviewed_at);

        Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callTableAction('delete', $analysis);
        Storage::disk('local')->assertMissing($analysis->files[0]);
        $this->assertNotNull($bedroom->fresh());   // imported spaces stay
    }

    public function test_analysis_needs_its_permission_and_an_api_key(): void
    {
        $supervisor = $this->userWithRole('supervisor');
        ProjectPhase::create(['project_id' => $this->project->id, 'name' => 'مرحلة', 'supervisor_id' => $supervisor->id]);
        $this->actingAs($supervisor);
        $this->assertFalse(DrawingAnalysesRelationManager::canViewForRecord($this->project, ViewProject::class));

        $manager = $this->userWithRole('project_manager');
        $this->project->update(['project_manager_id' => $manager->id]);
        $this->actingAs($manager);
        $this->assertTrue(DrawingAnalysesRelationManager::canViewForRecord($this->project, ViewProject::class));

        config(['services.anthropic.key' => null]);
        Livewire::test(DrawingAnalysesRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->assertTableActionDisabled('analyze')
            ->assertSee('ANTHROPIC_API_KEY');
    }
}
