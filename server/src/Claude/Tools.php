<?php

declare(strict_types=1);

namespace EasyDev\Claude;

/**
 * Tool definitions sent to Claude. The tools are executed in the member's browser,
 * inside a WebContainer that holds a copy of the repository.
 */
final class Tools
{
    /** @return list<array<string,mixed>> */
    public static function definitions(bool $canRunCommands, bool $mockPreview = true): array
    {
        $str = static fn (string $d): array => ['type' => 'string', 'description' => $d];
        $tools = [
            [
                'name' => 'list_files',
                'description' => 'List files and folders in the repository. Use this first to understand the project layout. Hidden build folders such as node_modules are skipped.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => $str('Folder to list, relative to the repository root. Use "." for the root.'),
                        'depth' => ['type' => 'integer', 'description' => 'How many folder levels to show (1-4, default 2).'],
                    ],
                    'required' => ['path'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'read_file',
                'description' => 'Read a text file from the repository. Returns the content with line numbers. For large files, read a line range.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => $str('File path relative to the repository root.'),
                        'start_line' => ['type' => 'integer', 'description' => 'First line to read (1-based, optional).'],
                        'end_line' => ['type' => 'integer', 'description' => 'Last line to read (inclusive, optional).'],
                    ],
                    'required' => ['path'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'search',
                'description' => 'Search file contents with a regular expression (JavaScript syntax, case-insensitive). Returns matching lines with file paths and line numbers.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'pattern' => $str('Regular expression to search for.'),
                        'path' => $str('Folder to search in (default: repository root).'),
                        'glob' => $str('Only search files whose path matches this glob, e.g. "**/*.ts".'),
                    ],
                    'required' => ['pattern'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'write_file',
                'description' => 'Create a new file or completely replace an existing file. Prefer edit_file for small changes to existing files.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => $str('File path relative to the repository root.'),
                        'content' => $str('The full new content of the file.'),
                    ],
                    'required' => ['path', 'content'],
                    'additionalProperties' => false,
                ],
                'eager_input_streaming' => true,
            ],
            [
                'name' => 'edit_file',
                'description' => 'Replace an exact piece of text in a file. old_text must appear exactly once in the file (include enough surrounding lines to make it unique).',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => $str('File path relative to the repository root.'),
                        'old_text' => $str('Exact text to replace, copied from the file.'),
                        'new_text' => $str('Replacement text.'),
                    ],
                    'required' => ['path', 'old_text', 'new_text'],
                    'additionalProperties' => false,
                ],
                'eager_input_streaming' => true,
            ],
            [
                'name' => 'delete_file',
                'description' => 'Delete a file from the repository.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => ['path' => $str('File path relative to the repository root.')],
                    'required' => ['path'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'show_mock_preview',
                'description' => 'Show the user a mock-up preview: a single self-contained HTML page (inline CSS/JS, no external URLs) that imitates how the changed screen would look, filled with realistic demo data. Use it when the real app cannot run in the browser (for example a Python app, a database-backed site, or a Slack bot that is not built with Bolt for JavaScript), or when the user asks to see a draft. Say clearly that it is only a mock-up.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => $str('Short title for the preview.'),
                        'html' => $str('Complete HTML document.'),
                    ],
                    'required' => ['title', 'html'],
                    'additionalProperties' => false,
                ],
                'eager_input_streaming' => true,
            ],
        ];
        if (!$mockPreview) {
            $tools = array_values(array_filter($tools, static fn ($t) => $t['name'] !== 'show_mock_preview'));
        }
        if ($canRunCommands) {
            $tools[] = [
                'name' => 'run_command',
                'description' => 'Run a shell command in the project sandbox (a Node.js environment running in the user\'s browser, with npm available). Use it to install dependencies, run tests, linters or builds. Long-running servers should be started with the Preview button instead; do not start dev servers here. Files changed by commands are not saved (use the edit tools to change files). Output is truncated.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'command' => $str('The command line to run, e.g. "npm test".'),
                        'timeout_seconds' => ['type' => 'integer', 'description' => 'Give up after this many seconds (default 120, max 600).'],
                    ],
                    'required' => ['command'],
                    'additionalProperties' => false,
                ],
            ];
        }
        return $tools;
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::definitions(true), 'name');
    }
}
