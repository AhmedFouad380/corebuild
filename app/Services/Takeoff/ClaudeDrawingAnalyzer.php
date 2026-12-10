<?php

namespace App\Services\Takeoff;

use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use App\Contracts\DrawingAnalyzer;
use App\Enums\TakeoffBasis;
use App\Enums\TakeoffOpeningKind;
use App\Enums\TakeoffSpaceType;
use App\Models\DrawingAnalysis;
use App\Models\DrawingAnalysisMessage;
use App\Models\WorkItem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Sends a project's drawings to Claude (Messages API, streamed) and gets back a draft of the
 * takeoff form as JSON that follows schema(): spaces with their dimensions, finishes as
 * catalog codes and openings, plus the assumptions made and the questions still open.
 */
class ClaudeDrawingAnalyzer implements DrawingAnalyzer
{
    public static function isConfigured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function analyze(DrawingAnalysis $analysis): array
    {
        if (! static::isConfigured()) {
            throw new RuntimeException('مفتاح Claude مش متسجل (ANTHROPIC_API_KEY في ملف .env).');
        }

        $client = new Client(
            apiKey: config('services.anthropic.key'),
            baseUrl: config('services.anthropic.base_url') ?: null,
            requestOptions: ['timeout' => 840, 'maxRetries' => 2],
        );

        $stream = $client->beta->messages->createStream(...$this->buildRequest($analysis));

        $accumulator = MessageAccumulator::forBetaMessages();
        foreach ($stream as $event) {
            $accumulator->accumulate($event);
        }
        $message = $accumulator->message();

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Claude رفض يكمل التحليل'.($message->stopDetails?->explanation ? ': '.$message->stopDetails->explanation : '.'));
        }

        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('الرد كان أطول من الحد المسموح. جرّب تقسم الرسومات على أكتر من تحليل.');
        }

        $text = '';
        $content = [];
        foreach ($message->content as $block) {
            // Kept as sent, so the next turn of the conversation replays them byte for byte.
            match ($block->type) {
                'thinking' => $content[] = ['type' => 'thinking', 'thinking' => $block->thinking, 'signature' => $block->signature],
                'redacted_thinking' => $content[] = ['type' => 'redacted_thinking', 'data' => $block->data],
                'text' => $content[] = ['type' => 'text', 'text' => $block->text],
                default => null,
            };

            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        $data = json_decode($text, true);

        if (! is_array($data) || ! isset($data['spaces'])) {
            throw new RuntimeException('رد Claude مش بالشكل المتوقع.');
        }

        return [
            'data' => $data,
            'content' => $content,
            'model' => $message->model,
            'usage' => [
                'input' => (int) $message->usage->inputTokens,
                'output' => (int) $message->usage->outputTokens,
                'cache_write' => (int) ($message->usage->cacheCreationInputTokens ?? 0),
                'cache_write_1h' => (int) ($message->usage->cacheCreation?->ephemeral1hInputTokens ?? 0),
                'cache_read' => (int) ($message->usage->cacheReadInputTokens ?? 0),
            ],
        ];
    }

    /**
     * The named arguments of the streamed beta Messages call.
     *
     * The conversation is resent whole on every turn: the drawings and the first instructions,
     * then each Claude reply (its blocks exactly as returned) and each engineer reply. The
     * system prompt and the schema are frozen on the analysis, so the prefix never changes:
     * the prompt cache (1 hour, since the engineer takes time to answer) covers everything up
     * to the last turn, and Claude's earlier reasoning stays valid.
     */
    public function buildRequest(DrawingAnalysis $analysis): array
    {
        [$system, $schema] = $this->context($analysis);
        $cache = ['type' => 'ephemeral', 'ttl' => '1h'];

        $first = [];
        foreach ($analysis->files ?? [] as $path) {
            $first[] = $this->fileBlock($path, $analysis->fileName($path));
        }
        $first[] = ['type' => 'text', 'text' => $this->userPrompt($analysis)];

        $messages = [['role' => 'user', 'content' => $first]];

        foreach ($analysis->messages()->get() as $turn) {
            $messages[] = $turn->isFromClaude()
                ? ['role' => 'assistant', 'content' => $turn->content ?: [['type' => 'text', 'text' => json_encode($turn->result, JSON_UNESCAPED_UNICODE)]]]
                : ['role' => 'user', 'content' => $this->replyContent($turn)];
        }

        // One moving breakpoint on the newest turn; earlier turns are found by the cache lookback.
        $last = array_key_last($messages);
        $lastBlock = array_key_last($messages[$last]['content']);
        $messages[$last]['content'][$lastBlock]['cacheControl'] = $cache;

        return [
            'model' => config('services.anthropic.model'),
            'maxTokens' => 64000,
            'system' => [
                ['type' => 'text', 'text' => $system, 'cacheControl' => $cache],
            ],
            'messages' => $messages,
            // If the history ever stops matching (e.g. the project was renamed), Claude's
            // earlier reasoning is dropped instead of failing the turn.
            'thinking' => ['type' => 'adaptive', 'blockBinding' => ['prefixMismatchBehavior' => 'drop_block']],
            'outputConfig' => [
                'effort' => config('services.anthropic.effort'),
                'format' => ['type' => 'json_schema', 'schema' => $schema],
            ],
            // If a safety classifier declines on the main model, the API retries on a fallback
            // model within the same call instead of failing the analysis.
            'betas' => ['server-side-fallback-2026-07-01', 'thinking-binding-controls-2026-08-01'],
            'fallbacks' => 'default',
        ];
    }

    /**
     * System prompt and answer schema of an analysis, frozen at its first run (the catalog may
     * change later; the conversation must not).
     *
     * @return array{0: string, 1: array}
     */
    public function context(DrawingAnalysis $analysis): array
    {
        if ($analysis->system_prompt === null || $analysis->output_schema === null) {
            $catalog = $this->catalog($analysis->project?->project_type);
            $analysis->forceFill([
                'system_prompt' => $this->systemPrompt($catalog),
                'output_schema' => static::schema(array_keys($catalog)),
            ]);

            if ($analysis->exists) {
                $analysis->saveQuietly();
            }
        }

        return [$analysis->system_prompt, $analysis->output_schema];
    }

    /** An engineer turn: new attachments first, then the answers and the note. */
    private function replyContent(DrawingAnalysisMessage $turn): array
    {
        $content = [];
        foreach ($turn->files ?? [] as $path) {
            $content[] = $this->fileBlock($path, $turn->fileName($path));
        }
        $content[] = ['type' => 'text', 'text' => $this->replyPrompt($turn)];

        return $content;
    }

    public function replyPrompt(DrawingAnalysisMessage $turn): string
    {
        $parts = [];
        $answers = collect($turn->answers ?? [])->filter(fn ($row) => filled($row['answer'] ?? null) || ! empty($row['unknown']));

        if ($answers->isNotEmpty()) {
            $parts[] = "The site engineer's answers to your questions:\n".$answers->values()->map(fn ($row, $i) => ($i + 1).'. Q: '.$row['question']."\n   A: "
                .(! empty($row['unknown']) ? '(does not know — keep a typical assumption and list it in assumptions)' : $row['answer']))->join("\n");
        }

        if (filled($turn->body)) {
            $parts[] = "Note from the site engineer:\n".$turn->body;
        }

        if (! empty($turn->files)) {
            $parts[] = 'New files attached above: '.collect($turn->files)->map(fn ($path) => $turn->fileName($path))->join(', ').'.';
        }

        $parts[] = 'Update the takeoff draft with this. The engineer\'s answers and notes override the drawings and your assumptions. '
            .'Return the complete updated draft (every space, not only the changed ones) in the same format. '
            .'In reply, answer the engineer briefly in Egyptian Arabic; in changes, list what changed from your previous draft; '
            .'keep in questions only what is still open (new ones included) and drop assumptions the answers settled.';

        return implode("\n\n", $parts);
    }

    /**
     * @return array<string, string> code => "name | unit | section"
     */
    public function catalog(?string $projectType): array
    {
        return WorkItem::query()
            ->where('is_active', true)
            ->whereNotNull('code')
            ->forProjectType($projectType)
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (WorkItem $item) => [
                $item->code => $item->name.' | '.$item->unit->shortLabel().' | '.($item->section?->getLabel() ?? '—'),
            ])
            ->all();
    }

    public function systemPrompt(array $catalog): string
    {
        $types = collect(TakeoffSpaceType::cases())->map(fn ($t) => "- {$t->value}: {$t->getLabel()}")->join("\n");
        $bases = collect(TakeoffBasis::cases())->map(fn ($b) => "- {$b->value}: {$b->getLabel()}")->join("\n");
        $kinds = collect(TakeoffOpeningKind::cases())->map(fn ($k) => "- {$k->value}: {$k->getLabel()}")->join("\n");
        $lines = collect($catalog)->map(fn ($line, $code) => "{$code} | {$line}")->join("\n");

        return <<<PROMPT
You are the quantity surveyor of an Egyptian finishing and contracting company. From a project's drawings you draft its takeoff form ("استمارة الحصر"). A site engineer reviews every line before it is used for the client's estimate, so a clear draft with honest gaps is worth more than a complete-looking one.

## What the form holds
- Spaces (rooms, corridors, terraces, plus one "general" space for project-wide lines), each with clear internal dimensions in metres: length, width, ceiling height. When a space is not rectangular, give its net area (m²) and wall perimeter (m) directly; otherwise leave them null and the system computes them.
- For each space, the finish of each surface as catalog items, each with how it is measured (basis). The system computes the quantity from the dimensions, so do not pre-compute areas for these lines:
{$bases}
  For a wall band (e.g. tiles from 0 to 2.40 m, paint above) set from_height / to_height (null = floor / ceiling). Use "fixed" with quantity per one instance of the space for counted things (power points, sanitary sets, wardrobes in m², kitchen units in linear metres).
- Doors, windows and open passages of each space: width, height, sill height, count per instance of the space, and the catalog item that supplies it (null if none fits). Enter a door between two spaces once, in the space it swings into, with other_space_ref = the other space's ref, so its area comes off both walls.

Space types:
{$types}

Opening kinds:
{$kinds}

## How to read the drawings
- Prefer written schedules and dimensions (room area schedule, door and window schedules, dimension strings) over measuring the geometry. If you do scale a dimension from the drawing, say so in the space notes and lower its confidence.
- 2D drawings give geometry and quantities. 3D renders and mood images give finishes (floor, wall and ceiling materials, lighting, joinery); use them to choose catalog items, and say in the notes what you saw. Similar-looking materials (real marble vs marble-look porcelain, wood vs laminate, paint vs smooth wallpaper) are easy to confuse: pick the likelier one and add a question.
- Follow decisions recorded on the drawings (e.g. walls to be removed, a window that became a sliding door). Proposed demolition goes in the general space as fixed quantities with the arithmetic in the notes.
- Where something is TBC or missing (ceiling height, door heights, sill levels, finishes), use a typical Egyptian value (ceiling 2.90-3.00 m, doors 2.10 m, windows 1.20 m at 0.90 m sill, bathroom windows 0.60 m at 1.50 m), list every such assumption in assumptions, and add a question when the answer changes cost.
- Skip what has no fitting catalog item and mention it in assumptions instead of forcing a wrong code. Leave out external areas (gardens, external stairs) unless their finishes are specified.
- Write names, notes, assumptions and questions in Egyptian Arabic. Keep drawing refs (S01, D03, W02) in names and codes so the engineer can find them.
- confidence: high = read from a schedule or dimension, medium = derived or typical, low = guessed.

## Conversation
The engineer may answer your questions, correct you or attach more drawings in later turns. Every answer is a complete draft: all spaces, not only the changed ones. reply is your short message to the engineer in Egyptian Arabic (on the first draft: what you read and what you need most); changes lists what changed from your previous draft (empty on the first draft).

## Catalog (code | name | unit | section)
{$lines}
PROMPT;
    }

    public function userPrompt(DrawingAnalysis $analysis): string
    {
        $kind = DrawingAnalysis::KINDS[$analysis->kind] ?? $analysis->kind;
        $text = "Draft the takeoff form for project \"{$analysis->project?->name}\" from the attached files ({$kind}).";

        if (filled($analysis->instructions)) {
            $text .= "\n\nNotes from the site engineer (these override the drawings):\n".$analysis->instructions;
        }

        return $text;
    }

    private function fileBlock(string $path, string $name): array
    {
        $disk = Storage::disk('local');
        $data = base64_encode($disk->get($path));
        $mime = $disk->mimeType($path) ?: 'application/octet-stream';

        if ($mime === 'application/pdf') {
            return [
                'type' => 'document',
                'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => $data],
                'title' => $name,
            ];
        }

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            throw new RuntimeException("نوع الملف {$name} مش مدعوم (PDF أو صور بس).");
        }

        return ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $mime, 'data' => $data]];
    }

    /**
     * JSON schema of the answer (structured outputs: every property required, no extras).
     *
     * @param  list<string>  $codes  catalog codes Claude may use
     */
    public static function schema(array $codes): array
    {
        $nullable = fn (array $type) => ['anyOf' => [$type, ['type' => 'null']]];
        $number = ['type' => 'number'];
        $code = ['type' => 'string', 'enum' => array_values($codes)];
        $confidence = ['type' => 'string', 'enum' => ['high', 'medium', 'low']];
        $object = fn (array $properties) => [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];

        $item = $object([
            'work_item_code' => $code,
            'basis' => ['type' => 'string', 'enum' => array_map(fn ($b) => $b->value, TakeoffBasis::cases())],
            'from_height' => $nullable($number),
            'to_height' => $nullable($number),
            'quantity' => $nullable($number),
            'confidence' => $confidence,
            'notes' => ['type' => 'string'],
        ]);

        $opening = $object([
            'code' => $nullable(['type' => 'string']),
            'kind' => ['type' => 'string', 'enum' => array_map(fn ($k) => $k->value, TakeoffOpeningKind::cases())],
            'width' => $number,
            'height' => $number,
            'sill_height' => $nullable($number),
            'count' => ['type' => 'integer'],
            'other_space_ref' => $nullable(['type' => 'string']),
            'work_item_code' => $nullable($code),
            'notes' => ['type' => 'string'],
        ]);

        $space = $object([
            'ref' => ['type' => 'string'],
            'name' => ['type' => 'string'],
            'type' => ['type' => 'string', 'enum' => array_map(fn ($t) => $t->value, TakeoffSpaceType::cases())],
            'count' => ['type' => 'integer'],
            'length' => $nullable($number),
            'width' => $nullable($number),
            'height' => $nullable($number),
            'area' => $nullable($number),
            'perimeter' => $nullable($number),
            'source_page' => $nullable(['type' => 'integer']),
            'confidence' => $confidence,
            'notes' => ['type' => 'string'],
            'items' => ['type' => 'array', 'items' => $item],
            'openings' => ['type' => 'array', 'items' => $opening],
        ]);

        return $object([
            'reply' => ['type' => 'string'],
            'changes' => ['type' => 'array', 'items' => ['type' => 'string']],
            'summary' => ['type' => 'string'],
            'assumptions' => ['type' => 'array', 'items' => ['type' => 'string']],
            'questions' => ['type' => 'array', 'items' => $object([
                'question' => ['type' => 'string'],
                'reason' => ['type' => 'string'],
                'page' => $nullable(['type' => 'integer']),
            ])],
            'spaces' => ['type' => 'array', 'items' => $space],
        ]);
    }

    /**
     * USD cost of one analysis from its token usage (config/services.php prices).
     */
    public static function cost(array $usage): float
    {
        $prices = config('services.anthropic.prices');

        // cache_write counts every cache write; cache_write_1h is the part written for 1 hour.
        $hour = min($usage['cache_write_1h'] ?? 0, $usage['cache_write'] ?? 0);

        return round((
            ($usage['input'] ?? 0) * $prices['input']
            + ($usage['output'] ?? 0) * $prices['output']
            + (($usage['cache_write'] ?? 0) - $hour) * $prices['cache_write']
            + $hour * $prices['cache_write_1h']
            + ($usage['cache_read'] ?? 0) * $prices['cache_read']
        ) / 1_000_000, 4);
    }
}
