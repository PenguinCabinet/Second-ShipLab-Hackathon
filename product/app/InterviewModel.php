<?php

namespace App;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class InterviewModel
{
    public const FIELDS = ['situation' => '状況', 'evidence' => '見た情報', 'risk' => '恐れたこと', 'decision' => '決めたこと', 'reason' => '理由'];

    public function demo(): bool
    {
        return ! config('adaption.token') && ! config('adaption.model');
    }

    public function predict(array $input): array
    {
        if ($this->demo()) {
            return $this->example($input);
        }
        if (! config('adaption.token') || ! config('adaption.model') || ! str_starts_with((string) config('adaption.url'), 'https://')) {
            throw new RuntimeException('Incomplete configuration');
        }
        $response = Http::withToken(config('adaption.token'))->acceptJson()->timeout(30)->connectTimeout(6)
            ->post(config('adaption.url'), [
                'model' => config('adaption.model'),
                'input' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ])->throw()->json();
        $output = $response['output_text'] ?? collect($response['output'] ?? [])->pluck('content')->flatten(1)->firstWhere('type', 'output_text')['text'] ?? '';
        $data = json_decode(trim($output), true, 16, JSON_THROW_ON_ERROR);
        $keys = match ($input['task']) {
            'interview' => ['field', 'question'], 'estimate' => ['basis', 'check'], 'card' => array_keys(self::FIELDS),
        };
        foreach ($keys as $key) {
            if (! is_string($data[$key] ?? null) || mb_strlen($data[$key]) > 1000) {
                throw new RuntimeException('Invalid model output');
            }
        }

        return array_intersect_key($data, array_flip($keys));
    }

    private function example(array $input): array
    {
        $a = $input['answers'] ?? [];
        if ($input['task'] === 'interview') {
            return count($a) === 1
                ? ['field' => '理由', 'question' => '54分では足りないと判断したのはなぜですか？']
                : ['field' => '例外', 'question' => 'どんな条件なら手で支えずに済みますか？'];
        }
        if ($input['task'] === 'estimate') {
            return ['basis' => $input['card']['reason'] ?? '', 'check' => '張り出しの長さと支え方を担当者に確認してください。'];
        }
        $reason = $a[1];

        return [
            'situation' => '曲げ8か所、10枚。当初の見込みは54分。',
            'evidence' => str_contains($reason, '張り出し') ? '図面の張り出し' : '未確認',
            'risk' => str_contains($reason, '跳ね') ? '曲げるときに板が跳ねる' : '未確認',
            'decision' => $a[0],
            'reason' => $reason.' ／ 例外：'.$a[2],
        ];
    }
}
