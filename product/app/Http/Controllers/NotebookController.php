<?php

namespace App\Http\Controllers;

use App\InterviewModel;
use App\Models\Card;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class NotebookController extends Controller
{
    private const JOB = ['material' => 'SUS304', 'thickness' => 1.5, 'machine' => 'PB-98', 'bends' => 8, 'quantity' => 10, 'minutes' => 54];

    private const FIRST = ['field' => '判断', 'question' => 'この案件の曲げ工数を、どのくらい見込みますか？'];

    public function __construct(private InterviewModel $model) {}

    private function cards()
    {
        $workspace = session()->remember('workspace', fn () => (string) Str::uuid());

        return Card::where('workspace', $workspace);
    }

    private function predict(array $input): array
    {
        try {
            return $this->model->predict($input);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['model' => 'モデルの応答を確認できませんでした。設定と通信状況を確認して再試行してください。']);
        }
    }

    public function index()
    {
        $current = $this->cards()->find(session('current'));

        return view('notebook', [
            'demo' => $this->model->demo(), 'labels' => InterviewModel::FIELDS,
            'state' => ['answers' => session('answers', []), 'prompt' => session('prompt', self::FIRST), 'card' => $current],
        ]);
    }

    public function restart()
    {
        session()->forget(['current', 'answers', 'prompt']);

        return response()->json(['answers' => [], 'prompt' => self::FIRST, 'card' => null]);
    }

    public function answer(Request $request)
    {
        $data = $request->validate(['answer' => 'required|string|max:300', 'step' => 'required|integer|between:0,2']);
        $answers = session('answers', []);
        abort_if(count($answers) !== (int) $data['step'] || session('current'), 409);
        $answers[] = $data['answer'];
        $input = ['job' => self::JOB, 'answers' => $answers];
        if (count($answers) < 3) {
            $prompt = $this->predict(['task' => 'interview'] + $input);
            if (blank($prompt['question']) || in_array(trim($prompt['question']), array_map('trim', $answers), true)) {
                $prompt = count($answers) === 1 ? ['field' => '理由', 'question' => 'その工数にした理由を教えてください。'] : ['field' => '例外', 'question' => 'この判断が当てはまらないのはどんな場合ですか？'];
            }
            session(compact('answers', 'prompt'));

            return response()->json(compact('answers', 'prompt'));
        }
        $fields = $this->predict(['task' => 'card'] + $input);
        $minutes = $this->minutes($answers[0]);
        $card = Card::create(['workspace' => session()->remember('workspace', fn () => (string) Str::uuid()), 'job_id' => 'K-026', 'job' => self::JOB] + compact('answers', 'fields', 'minutes'));
        session(['current' => $card->id, 'answers' => $answers]);

        return response()->json(compact('answers', 'card'));
    }

    private function minutes(string $answer): ?int
    {
        if (! preg_match('/(?:(\d+)時間(?:(\d+)分)?|(\d+)分)/u', mb_convert_kana($answer, 'n'), $match)) {
            return null;
        }
        $minutes = (int) $match[1] * 60 + (int) ($match[3] ?? $match[2] ?? 0);

        return $minutes > 0 && $minutes <= 1440 ? $minutes : null;
    }

    public function save(Request $request)
    {
        $card = $this->cards()->whereNull('approved_at')->findOrFail(session('current'));
        $approve = $request->boolean('approve');
        $rules = ['fields' => 'required|array:'.implode(',', array_keys(InterviewModel::FIELDS)), 'minutes' => [$approve ? 'required' : 'nullable', 'integer', 'between:1,1440']];
        foreach (InterviewModel::FIELDS as $key => $label) {
            $rules["fields.$key"] = [$approve ? 'required' : 'present', 'nullable', 'string', 'max:1000'];
        }
        $data = $request->validate($rules, ['required' => 'すべての項目と工数を入力してください。', 'between' => '工数は1〜1440分で入力してください。']);
        if ($approve) {
            foreach ($data['fields'] as $key => $value) {
                $main = $key === 'reason' ? explode('例外：', $value)[0] : $value;
                if (blank(str_replace('／', '', $main)) || preg_match('/未確認|不明|分からない/u', $main)) {
                    throw ValidationException::withMessages(['fields' => InterviewModel::FIELDS[$key].'を確認してから承認してください。']);
                }
            }
            if ($this->minutes($data['fields']['decision']) !== (int) $data['minutes']) {
                throw ValidationException::withMessages(['minutes' => '「決めたこと」に工数（例：2時間）を記入し、参考工数と合わせてください。']);
            }
            $data += ['approver' => '鈴木 実', 'approved_at' => now()];
        }
        $card->update($data);

        return response()->json(['card' => $card->fresh()]);
    }

    public function estimate(Request $request)
    {
        $data = $request->validate(['variant' => 'required|in:same,short,quantity,material', 'exception' => 'required|in:match,unknown,exception']);
        $job = self::JOB;
        if ($data['variant'] === 'material') {
            $job['material'] = 'SPCC';
        }
        if ($data['variant'] === 'quantity') {
            $job['quantity'] = 20;
        }
        $card = $this->cards()->whereNotNull('approved_at')->latest('id')->get()->first(function ($card) use ($job) {
            foreach (['material', 'thickness', 'machine'] as $key) {
                if ($card->job[$key] !== $job[$key]) {
                    return false;
                }
            }

            return true;
        });
        $status = match (true) {
            ! $card => 'none',
            $card->job['quantity'] !== $job['quantity'] || $card->job['bends'] !== $job['bends'] => 'mismatch',
            $data['variant'] === 'short' => 'exception',
            (bool) preg_match('/未確認|不明|分からない/u', $card->fields['reason'].' '.$card->answers[2]) => 'unknown',
            default => $data['exception'],
        };
        $check = match ($status) {
            'match' => '前回の判断理由と回答原文を確認してください。',
            'none' => '材質・板厚・設備が一致する承認済みの記録がありません。',
            'mismatch' => '数量と曲げ回数を確認し、今回の工数を見積もってください。',
            'exception' => '前回の判断が当てはまらないため、今回の工数を見積もってください。',
            'unknown' => '板の張り出しと支え方を確認してください。',
        };

        return response()->json([
            'status' => $status, 'job' => $job, 'minutes' => $status === 'match' ? $card->minutes : null,
            'basis' => $status === 'match' ? $card->fields['reason'] : null,
            'check' => $check, 'source' => $status === 'match' ? $card : null,
        ]);
    }
}
