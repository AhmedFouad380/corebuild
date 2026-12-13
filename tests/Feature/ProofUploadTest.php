<?php

namespace Tests\Feature;

use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\ProjectResource\RelationManagers\SubPhasesRelationManager;
use App\Models\ProjectSubPhase;
use App\Support\ProofUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ProofUploadTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private function stage(): ProjectSubPhase
    {
        $project = $this->makeProject();

        return $project->phases()->create(['name' => 'سباكة', 'order_index' => 1])
            ->subPhases()->create(['name' => 'اعتماد البلان', 'weight' => 25]);
    }

    private function submit(ProjectSubPhase $stage, UploadedFile $file)
    {
        return Livewire::test(SubPhasesRelationManager::class, ['ownerRecord' => $stage->phase->project, 'pageClass' => ViewProject::class])
            ->callTableAction('submit_single_work', $stage, ['general_attachment' => $file, 'notes' => 'تم', 'auto_approve' => false]);
    }

    public function test_a_pdf_can_be_attached_when_reporting_a_stage_done(): void
    {
        Storage::fake('public');
        $this->actingAs($this->userWithRole('admin'));
        $stage = $this->stage();

        $this->submit($stage, UploadedFile::fake()->create('plan.pdf', 300, 'application/pdf'))->assertHasNoTableActionErrors();

        $file = $stage->latestSubmission->attachments()->first();
        $this->assertSame('pdf', $file->file_type);
        $this->assertSame('document', $file->photo_type);
        Storage::disk('public')->assertExists($file->file_path);
        $this->assertStringContainsString('فتح ملف PDF', ProofUpload::preview($file->file_path)->toHtml());
    }

    public function test_photos_still_work_and_other_files_are_refused(): void
    {
        Storage::fake('public');
        $this->actingAs($this->userWithRole('admin'));
        $stage = $this->stage();

        $this->submit($stage, UploadedFile::fake()->image('site.jpg'))->assertHasNoTableActionErrors();
        $this->assertSame('image', $stage->latestSubmission->attachments()->first()->file_type);

        $other = $this->stage();
        $this->submit($other, UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))
            ->assertHasTableActionErrors(['general_attachment']);
    }
}
