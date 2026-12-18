<?php

namespace App;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class InterviewModel
{
    public const FIELDS = ['situation' => '状況', 'evidence' => '見た情報', 'risk' => '恐れたこと', 'decision' => '決めたこと', 'reason' => '理由'];

    public function demo(): bool
    {
        return ! config('adaption.local_model') && ! config('adaption.token') && ! config('adaption.model');
    }

    public function predict(array $input): array
    {
        if ($this->demo()) {
            return $this->example($input);
        }
        $local = config('adaption.local_model');
        if (! $local && (! config('adaption.token') || ! config('adaption.model') || ! str_starts_with((string) config('adaption.url'), 'https://'))) {
            throw new RuntimeException('Incomplete configuration');
        }
        $request = Http::acceptJson()->timeout($local ? 120 : 45)->connectTimeout(6);
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $request->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }
        $keys = match ($input['task']) {
            'interview' => ['field', 'question'], 'estimate' => ['basis', 'check'], 'card' => array_keys(self::FIELDS),
        };
        $instructions = '板金工場の聞き取りを支援します。指定のキーに日本語文字列を入れたJSONオブジェクトのみを返してください。'
            .match ($input['task']) {
                'interview' => '回答を繰り返さず、理由や例外を尋ねる日本語の疑問文を一問だけ作り、questionに入れてください。',
                'card' => 'situation（状況）、evidence（見た情報）、risk（懸念）、decision（判断と単位付き工数）、reason（理由と例外）。事実を補わず不足は未確認と記載します。',
                'estimate' => 'basisとcheck。statusがmatchならカードの理由を引用し、それ以外はbasisを空にしてcheckに確認事項を書きます。工数を新たに推測しません。',
            };
        $prompt = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if ($local) {
            $properties = array_fill_keys($keys, ['type' => 'string', 'minLength' => 1]);
            if ($input['task'] === 'interview') {
                $properties['field']['enum'] = [count($input['answers']) === 1 ? '理由' : '例外'];
            }
            if ($input['task'] === 'estimate') {
                if (($input['status'] ?? '') === 'match') {
                    unset($properties['check']['minLength']);
                } else {
                    $properties['basis'] = ['enum' => ['']];
                }
            }
            $response = $request->post('http://127.0.0.1:8395/v1/chat/completions', [
                'model' => $local,
                'messages' => [
                    ['role' => 'system', 'content' => $instructions],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'chat_template_kwargs' => ['enable_thinking' => false],
                'response_format' => ['type' => 'json_schema', 'json_schema' => [
                    'name' => $input['task'],
                    'schema' => ['type' => 'object', 'properties' => $properties, 'required' => $keys, 'additionalProperties' => false],
                ]],
                'temperature' => 0,
                'max_tokens' => 512,
            ])->throw()->json();
            $output = $response['choices'][0]['message']['content'] ?? '';
        } else {
            $response = $request->withToken(config('adaption.token'))->post(config('adaption.url'), [
                'model' => config('adaption.model'),
                'instructions' => $instructions,
                'input' => $prompt,
            ])->throw()->json();
            $output = $response['output_text'] ?? collect($response['output'] ?? [])->pluck('content')->flatten(1)->firstWhere('type', 'output_text')['text'] ?? '';
        }
        $output = trim($output);
        if (preg_match('/\A```(?:json)?\s*(\{.*\})\s*```\z/isu', $output, $match)) {
            $output = $match[1];
        }
        $data = json_decode($output, true, 16, JSON_THROW_ON_ERROR);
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
