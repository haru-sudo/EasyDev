<?php

declare(strict_types=1);

namespace EasyDev\Tests\Support;

use EasyDev\Claude\ModelGateway;

/**
 * Deterministic stand-in for Claude used by the end-to-end tests:
 * proposes a plan, then (after "OK") reads and edits public/index.html, then summarises.
 */
final class ScriptedGateway implements ModelGateway
{
    public function stream(array $params, callable $onEvent): array
    {
        $system = (string) ($params['system'][0]['text'] ?? '');
        if (str_contains($system, 'Nobody is watching')) {
            return $this->emit($this->autoTurn($params['messages'], str_contains($system, 'NEW piece of software')), $onEvent);
        }
        $messages = $params['messages'];
        $last = end($messages);
        $lastText = '';
        $toolResults = [];
        foreach ((array) $last['content'] as $b) {
            if (($b['type'] ?? '') === 'text') {
                $lastText .= $b['text'];
            }
            if (($b['type'] ?? '') === 'tool_result') {
                $toolResults[] = $b;
            }
        }
        $assistantTurns = count(array_filter($messages, static fn ($m) => $m['role'] === 'assistant'));

        if ($toolResults === [] && $assistantTurns === 0) {
            $content = [['type' => 'text', 'text' => "やりたいことを確認しました。\n\n**計画**\n- `public/index.html` のお知らせの文言を変更します\n\nよければ「OK」と送ってください。"]];
            $stop = 'end_turn';
        } elseif ($toolResults === [] && str_contains($lastText, 'OK')) {
            $content = [['type' => 'text', 'text' => 'ファイルを確認します。'], ['type' => 'tool_use', 'id' => 'tu_read', 'name' => 'read_file', 'input' => ['path' => 'public/index.html']]];
            $stop = 'tool_use';
        } elseif (($toolResults[0]['tool_use_id'] ?? '') === 'tu_read') {
            $content = [['type' => 'tool_use', 'id' => 'tu_edit', 'name' => 'edit_file', 'input' => ['path' => 'public/index.html', 'old_text' => 'We are looking for new members!', 'new_text' => 'We are looking for new members! Info session every Friday.']]];
            $stop = 'tool_use';
        } elseif (($toolResults[0]['tool_use_id'] ?? '') === 'tu_edit') {
            $content = [['type' => 'text', 'text' => "変更しました！お知らせの文が新しくなっています。\n\n「プレビュー」で確認して、よければ「審査に出す」を押してください。"]];
            $stop = 'end_turn';
        } else {
            $content = [['type' => 'text', 'text' => '了解しました。']];
            $stop = 'end_turn';
        }

        return $this->emit([$content, $stop], $onEvent);
    }

    /** Unattended run: explore, read, edit (or create files for a new app), then summarise. @return array{0:list<array<string,mixed>>,1:string} */
    private function autoTurn(array $messages, bool $newApp): array
    {
        $done = [];
        foreach ($messages as $m) {
            foreach ((array) $m['content'] as $b) {
                if (($b['type'] ?? '') === 'tool_use') {
                    $done[] = $b['id'];
                }
            }
        }
        $tu = static fn (string $id, string $name, array $input) => [[['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input]], 'tool_use'];
        if (!in_array('a_list', $done, true)) {
            return $tu('a_list', 'list_files', ['path' => '.']);
        }
        if ($newApp) {
            if (!in_array('a_write', $done, true)) {
                return $tu('a_write', 'write_file', ['path' => 'index.html', 'content' => "<!doctype html>\n<h1>当番表</h1>\n<ul><li>月: 山田</li><li>火: 佐藤</li></ul>\n"]);
            }
            if (!in_array('a_cfg', $done, true)) {
                return $tu('a_cfg', 'write_file', ['path' => '.easydev.yml', 'content' => "preview:\n  type: static\n  dir: .\n"]);
            }
            return [[['type' => 'text', 'text' => "当番表の最初の版を作りました。\n\n- `index.html`: 当番の一覧（デモデータ）\n- `.easydev.yml`: プレビュー設定"]], 'end_turn'];
        }
        if (!in_array('a_read', $done, true)) {
            return $tu('a_read', 'read_file', ['path' => 'public/index.html']);
        }
        if (!in_array('a_edit', $done, true)) {
            return $tu('a_edit', 'edit_file', ['path' => 'public/index.html', 'old_text' => '<h2>News</h2>', 'new_text' => '<h2>📢 News</h2>']);
        }
        return [[['type' => 'text', 'text' => "お知らせの見出しに絵文字を付けました。\n\n前提: 見出しの文言は変えていません。"]], 'end_turn'];
    }

    /** @param array{0:list<array<string,mixed>>,1:string} $turn */
    private function emit(array $turn, callable $onEvent): array
    {
        [$content, $stop] = $turn;
        foreach ($content as $i => $block) {
            $start = $block['type'] === 'text' ? ['type' => 'text', 'text' => ''] : ['type' => 'tool_use', 'id' => $block['id'], 'name' => $block['name'], 'input' => []];
            $onEvent(['type' => 'content_block_start', 'index' => $i, 'content_block' => $start]);
            if ($block['type'] === 'text') {
                foreach (mb_str_split($block['text'], 8) as $chunk) {
                    $onEvent(['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'text_delta', 'text' => $chunk]]);
                    usleep(15000);
                }
            } else {
                $onEvent(['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'input_json_delta', 'partial_json' => json_encode($block['input'])]]);
            }
        }
        return ['model' => 'scripted', 'stop_reason' => $stop, 'content' => $content, 'usage' => ['input_tokens' => 1200, 'output_tokens' => 80]];
    }

    public function create(array $params): array
    {
        if (str_contains((string) ($params['system'] ?? ''), 'first-version spec')) {
            return [
                'model' => 'scripted',
                'stop_reason' => 'end_turn',
                'content' => [['type' => 'text', 'text' => json_encode(['repo_name' => 'duty-roster', 'spec' => "## 目的\n当番を一覧で見られるようにする\n\n## 機能\n- 曜日ごとの当番を表示"], JSON_UNESCAPED_UNICODE)]],
                'usage' => ['input_tokens' => 300, 'output_tokens' => 50],
            ];
        }
        return [
            'model' => 'scripted',
            'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => json_encode(['title' => 'お知らせの文言を更新', 'body' => "## 依頼内容\nお知らせの文言を変えたい\n\n## 変更点\n- `public/index.html` の文言を更新\n\n## 確認方法\nトップページを開く"], JSON_UNESCAPED_UNICODE)]],
            'usage' => ['input_tokens' => 500, 'output_tokens' => 60],
        ];
    }
}
