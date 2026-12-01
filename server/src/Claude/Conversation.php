<?php

declare(strict_types=1);

namespace EasyDev\Claude;

use EasyDev\Db\Database;
use EasyDev\Support\Clock;

/** Append-only conversation history for a task (stored exactly as sent to / received from the API). */
final class Conversation
{
    public const MAX_TOOL_RESULT_CHARS = 40000;

    public function __construct(private Database $db, private int $taskId) {}

    /** @return list<array{id:int, role:string, content:array<int,mixed>, created_at:int, user_id:?int}> */
    public function all(): array
    {
        $rows = $this->db->all('SELECT id, role, content, created_at, user_id FROM messages WHERE task_id = ? ORDER BY id', [$this->taskId]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'role' => (string) $r['role'],
            'content' => (array) json_decode((string) $r['content'], true),
            'created_at' => (int) $r['created_at'],
            'user_id' => $r['user_id'] !== null ? (int) $r['user_id'] : null,
        ], $rows);
    }

    /**
     * Messages for the API.
     * @param array<int,string> $speakerNotes user id => note put before that person's messages
     *        (tells the AI when someone other than the requester is speaking)
     * @return list<array<string,mixed>>
     */
    public function forApi(array $speakerNotes = []): array
    {
        $out = [];
        foreach ($this->all() as $m) {
            $content = self::fixEmptyObjects($m['content']);
            if ($m['role'] === 'user' && $m['user_id'] !== null && isset($speakerNotes[$m['user_id']])) {
                $content = [['type' => 'text', 'text' => $speakerNotes[$m['user_id']]], ...$content];
            }
            $out[] = ['role' => $m['role'], 'content' => $content];
        }
        return $out;
    }

    /** User ids (other than $ownerId) who typed messages in this conversation. @return list<int> */
    public function otherSpeakers(int $ownerId): array
    {
        $ids = [];
        foreach ($this->all() as $m) {
            if ($m['user_id'] !== null && $m['user_id'] !== $ownerId) {
                $ids[$m['user_id']] = true;
            }
        }
        return array_keys($ids);
    }

    /** @param list<array<string,mixed>> $content @param int|null $userId who typed it (chat messages only) */
    public function append(string $role, array $content, ?int $userId = null): int
    {
        return $this->db->insert('messages', [
            'task_id' => $this->taskId,
            'role' => $role,
            'content' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'created_at' => Clock::now(),
            'user_id' => $userId,
        ]);
    }

    /** @return array{role:string, content:array<int,mixed>}|null */
    public function last(): ?array
    {
        $all = $this->all();
        return $all === [] ? null : end($all);
    }

    /** @return list<string> ids of tool_use blocks in the last assistant message awaiting results */
    public function pendingToolUseIds(): array
    {
        $last = $this->last();
        if ($last === null || $last['role'] !== 'assistant') {
            return [];
        }
        $ids = [];
        foreach ($last['content'] as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'tool_use') {
                $ids[] = (string) $block['id'];
            }
        }
        return $ids;
    }

    /**
     * Build a tool_result user message, checking it answers exactly the pending tool calls.
     * @param list<array<string,mixed>> $results [{tool_use_id, content, is_error}]
     * @return list<array<string,mixed>>
     */
    public function toolResultBlocks(array $results): array
    {
        $pending = $this->pendingToolUseIds();
        $byId = [];
        foreach ($results as $r) {
            if (!is_array($r) || !isset($r['tool_use_id'])) {
                throw new \InvalidArgumentException('Malformed tool result');
            }
            $byId[(string) $r['tool_use_id']] = $r;
        }
        if ($pending === [] || array_diff($pending, array_keys($byId)) !== [] || array_diff(array_keys($byId), $pending) !== []) {
            throw new \InvalidArgumentException('Tool results do not match the pending tool calls');
        }
        $blocks = [];
        foreach ($pending as $id) {
            $r = $byId[$id];
            $text = (string) ($r['content'] ?? '');
            if (mb_strlen($text) > self::MAX_TOOL_RESULT_CHARS) {
                $text = mb_substr($text, 0, self::MAX_TOOL_RESULT_CHARS) . "\n...[truncated]";
            }
            $block = ['type' => 'tool_result', 'tool_use_id' => $id, 'content' => $text === '' ? '(no output)' : $text];
            if (!empty($r['is_error'])) {
                $block['is_error'] = true;
            }
            $blocks[] = $block;
        }
        return $blocks;
    }

    /**
     * json_decode turns {} into [], which the API rejects for tool inputs.
     * @param array<int,mixed> $content
     * @return array<int,mixed>
     */
    public static function fixEmptyObjects(array $content): array
    {
        foreach ($content as $i => $block) {
            if (is_array($block) && in_array($block['type'] ?? '', ['tool_use', 'server_tool_use'], true) && (($block['input'] ?? null) === [] || !isset($block['input']))) {
                $content[$i]['input'] = new \stdClass();
            }
        }
        return $content;
    }
}
