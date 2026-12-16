"""Generate evaluation-only cases. Never upload either split for training. Run with Python 3.10+; no dependencies."""
from pathlib import Path
from collections import Counter
import json
import random

ROOT = Path(__file__).resolve().parent
# Evidence, concern, extra time, exception, follow-up.
SCENES = [
    ("図面の曲げ位置と板の張り出し", "曲げるときに板が跳ねる", "1枚ずつ手で支える", "張り出しが短い", "どんな条件なら手で支えずに済みますか？"),
    ("図面の外観指定", "表面に擦り傷が付く", "表面を1枚ずつ確認する", "外観の指定がない", "表面の確認を省けるのはどんな場合ですか？"),
    ("検査票の角度公差", "角度が公差を外れる", "角度を全数測る", "抜き取り検査でよい", "全数測定が不要なのはどんな場合ですか？"),
    ("左右の部品番号", "左右の部品が混ざる", "部品番号を照合する", "片側の部品しかない", "どんな場合なら照合の手間が減りますか？"),
    ("梱包票の仕切り指定", "部品同士が擦れる", "部品ごとに仕切りを入れる", "個別の箱がある", "仕切りを入れずに済む条件はありますか？"),
    ("納入仕様書の記録欄", "検査結果の記載が漏れる", "測定値を個別に記録する", "ロットごとの記録でよい", "個別に記録する必要がないのはどんな場合ですか？"),
    ("図面の改訂記号", "古い版の寸法で見積もる", "改訂箇所を照合する", "初版の図面しかない", "改訂箇所を照合しなくてよいのはどんな場合ですか？"),
    ("図面の識別ラベルの指定", "品番を取り違える", "ラベルを1枚ずつ照合する", "識別済みの部品が届く", "どの条件ならラベルの照合を省けますか？"),
]
def pack(value):
    return json.dumps(value, ensure_ascii=False, separators=(",", ":"))


def cases(i):
    evidence, risk, action, exception, follow = SCENES[i % len(SCENES)]
    job = dict(material=["SUS304", "SPCC", "A5052"][i % 3],
               thickness=[1.5, 1.0, 2.0, 1.2, 0.8][i % 5],
               machine=["PB-98", "PB-02", "PB-11"][(i // 3) % 3],
               bends=[8, 4, 6, 2, 5, 3, 7][i % 7],
               quantity=[10, 20, 5, 12, 15, 30, 8, 6, 25, 16, 4][i % 11],
               minutes=54 if not i else 20 + (i * 13) % 85)
    t = job["minutes"]
    revised = 120 if i == 0 else t + [10, 20, 25, 30, 45, 60][i % 6]
    duration = f"{revised // 60}時間" if revised % 60 == 0 else f"{revised}分"
    first = [f"{duration}見ろ", f"今回は{duration}だね。", f"{duration}で頼むよ。", f"少なくとも{duration}はかかる。"][i % 4]
    why = [f"{evidence}を見た。{risk}のが心配だから、{action}時間が要る。",
           f"{risk}かもしれない。{evidence}を見て、{action}分を足したよ。"][i // 4 % 2]
    unless = f"{exception}なら別だよ。"
    decision = f"曲げ工数を{duration}と見込んだ"
    situation = f"曲げ{job['bends']}か所の案件。当初の見込みは{t}分"
    card = dict(situation=situation, evidence=evidence, risk=risk, decision=decision,
                reason=f"{action}分の時間がかかる。{exception}場合は同じ見込みを使わない。")
    for answers, field, question in [
        ([first], "理由", f"{t}分では足りないと判断したのはなぜですか？"),
        ([first, why], "例外", follow),
        ([first, why, unless if i % 2 == 0 else "例外は分からない"], "", ""),
    ]:
        yield dict(task="interview", job=job, answers=answers), dict(field=field, question=question)
    yield dict(task="card", job=job, answers=[first, why, unless]), card
    if i % 2:
        yield dict(task="card", job=job, answers=[first]), dict(
            situation=situation, evidence="未確認", risk="未確認", decision=decision, reason="未確認")
    else:
        yield dict(task="card", job=job, answers=[first, why, "例外は不明"]), dict(
            card, reason=f"{action}分の時間がかかる。例外は未確認。")
    for status, basis, check in [
        ("match", f"前回は{risk}のを避けるため、{action}時間を見込んだ。", "今回の工数を担当者と確認してください。"),
        ("mismatch", "", "前回と異なる条件を確認し、改めて工数を見積もってください。"),
        ("exception", "", f"今回は「{exception}」に該当するため、工数を見直してください。"),
        ("unknown", "", f"今回は「{exception}」に該当するか確認してください。"),
        ("none", "", "条件に合う承認済みの記録がありません。担当者に確認してください。"),
    ]:
        target = dict(job, quantity=job["quantity"] + 1) if status == "mismatch" else job
        yield dict(task="estimate", job=target, card=None if status == "none" else card,
                   status=status), dict(basis=basis, check=check)


def validate(rows):
    counts = Counter()
    jobs = set()
    for row in rows:
        x, y = (json.loads(row[k]) for k in ("prompt", "completion"))
        task = x["task"]
        counts[task] += 1
        jobs.add(pack(x["job"]))
        if task == "interview":
            assert set(y) == {"field", "question"}
            assert y["question"].count("？") == int(bool(y["field"]))
        elif task == "card":
            assert set(y) == {"situation", "evidence", "risk", "decision", "reason"}
            assert all(y.values())
        else:
            assert task == "estimate" and set(y) == {"basis", "check"}
            assert bool(y["basis"]) == (x["status"] == "match")
            assert not any(ch.isdigit() for ch in y["check"] + y["basis"] if ch != "1")
    assert len({r["prompt"] for r in rows}) == len(rows)
    print(counts)
    return jobs


if __name__ == "__main__":
    groups = []
    for name, indexes in [("evaluation", range(120)), ("holdout", range(120, 144))]:
        rows = [dict(prompt=pack(x), completion=pack(y)) for i in indexes for x, y in cases(i)]
        random.Random(2026).shuffle(rows)
        groups.append(validate(rows))
        path = ROOT / f"{name}.jsonl"
        path.write_text("".join(pack(r) + "\n" for r in rows), encoding="utf-8", newline="\n")
        assert [json.loads(line) for line in path.read_text(encoding="utf-8").splitlines()] == rows
    assert groups[0].isdisjoint(groups[1])
