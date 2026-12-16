<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotebookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['adaption' => ['url' => null, 'token' => null, 'model' => null]]);
        $this->get('/')->assertOk()->assertSee('デモモード');
    }

    private function record(string $exception = '短ければ支えなくてよい'): array
    {
        $this->postJson('/answer', ['step' => 0, 'answer' => '2時間見ろ'])->assertOk()->assertJsonPath('prompt.field', '理由');
        $this->postJson('/answer', ['step' => 1, 'answer' => '張り出しが長く板が跳ねるので支える'])->assertOk()->assertJsonPath('prompt.field', '例外');

        return $this->postJson('/answer', ['step' => 2, 'answer' => $exception])->assertOk()->json('card.fields');
    }

    public function test_only_approved_and_applicable_cards_supply_minutes(): void
    {
        $fields = $this->record();
        $fields['reason'] = '1枚ずつ支える時間が必要。短い板は除く。';
        $this->postJson('/save', ['fields' => $fields, 'minutes' => 120, 'approve' => false])->assertOk();
        $this->postJson('/estimate', ['variant' => 'same', 'exception' => 'match'])->assertJsonPath('status', 'none')->assertJsonPath('minutes', null);
        $this->postJson('/save', ['fields' => $fields, 'minutes' => 120, 'approve' => true])->assertOk();
        $this->get('/')->assertOk();
        $this->postJson('/estimate', ['variant' => 'same', 'exception' => 'match'])->assertJsonPath('minutes', 120)->assertJsonPath('source.answers.0', '2時間見ろ')->assertJsonPath('basis', $fields['reason']);
        foreach (['short' => 'exception', 'quantity' => 'mismatch', 'material' => 'none'] as $variant => $status) {
            $this->postJson('/estimate', ['variant' => $variant, 'exception' => 'match'])->assertJsonPath('status', $status)->assertJsonPath('minutes', null);
        }
        $this->postJson('/estimate', ['variant' => 'same', 'exception' => 'unknown'])->assertJsonPath('minutes', null);
        $this->postJson('/save', ['fields' => $fields, 'minutes' => 120, 'approve' => true])->assertNotFound();
    }

    public function test_incomplete_and_conflicting_cards_cannot_be_approved(): void
    {
        $fields = $this->record('未確認');
        $this->postJson('/save', ['fields' => $fields, 'minutes' => 60, 'approve' => true])->assertUnprocessable();
        $this->postJson('/save', ['fields' => ['risk' => '未確認'] + $fields, 'minutes' => 120, 'approve' => true])->assertUnprocessable();
        $this->postJson('/save', ['fields' => $fields, 'minutes' => 120, 'approve' => true])->assertOk();
        $this->postJson('/estimate', ['variant' => 'same', 'exception' => 'match'])->assertJsonPath('minutes', null);
    }

    public function test_fenced_json_is_accepted_but_unstructured_text_is_rejected(): void
    {
        config(['adaption' => ['url' => 'https://example.test/v1/responses', 'token' => 'test', 'model' => 'test']]);
        Http::fakeSequence()
            ->push(['output_text' => '形式が不明です'])
            ->push(['output_text' => "```json\n".'{"field":"理由","question":"何を見ましたか？"}'."\n```"]);
        $payload = ['step' => 0, 'answer' => '2時間'];
        $this->postJson('/answer', $payload)->assertUnprocessable();
        $this->postJson('/answer', $payload)->assertOk()->assertJsonPath('prompt.question', '何を見ましたか？');
    }

    public function test_failed_inference_can_be_retried_without_creating_a_card(): void
    {
        config(['adaption' => ['url' => 'https://example.test/v1/responses', 'token' => 'test', 'model' => 'test']]);
        Http::fakeSequence()->pushStatus(503)->push(['output' => [['content' => [['type' => 'output_text', 'text' => '{"field":"理由","question":"なぜですか？"}']]]]]);
        $payload = ['step' => 0, 'answer' => '2時間'];
        $this->postJson('/answer', $payload)->assertUnprocessable();
        $this->postJson('/save', [])->assertNotFound();
        $this->postJson('/answer', $payload)->assertOk()->assertJsonPath('prompt.question','なぜですか？');
        $this->assertDatabaseCount('cards',0);
    }
}
