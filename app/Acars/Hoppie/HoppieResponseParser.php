<?php

namespace App\Acars\Hoppie;

use Illuminate\Support\Collection;

// Responses: "ok", "ok {payload}", "error {reason}"; polls: "ok {FROM type {packet}} {FROM type {packet}}"
class HoppieResponseParser
{
    public function isSuccessful(string $body): bool
    {
        return $this->status($body) === 'ok';
    }

    public function payload(string $body): string
    {
        return $this->groups($this->afterStatus($body))->first() ?? '';
    }

    /** @return Collection<int, HoppieMessage> */
    public function messages(string $body): Collection
    {
        if (! $this->isSuccessful($body)) {
            return collect();
        }

        return $this->groups($this->afterStatus($body))
            ->map(fn (string $group) => $this->parseMessage($group))
            ->filter()
            ->values();
    }

    private function parseMessage(string $group): ?HoppieMessage
    {
        if (! preg_match('/^\s*(\S+)\s+(\S+)\s*(.*)$/s', $group, $matches)) {
            return null;
        }

        $packetGroups = $this->groups($matches[3]);

        return new HoppieMessage(
            strtoupper($matches[1]),
            strtolower($matches[2]),
            trim($packetGroups->first() ?? $matches[3])
        );
    }

    private function status(string $body): string
    {
        return strtolower(strtok(trim($body), " \t\r\n{") ?: '');
    }

    private function afterStatus(string $body): string
    {
        $body = trim($body);

        return substr($body, strlen($this->status($body)));
    }

    /**
     * Contents of each top-level {...} group; nested braces are kept, unterminated groups dropped.
     *
     * @return Collection<int, string>
     */
    private function groups(string $input): Collection
    {
        $groups = collect();
        $depth = 0;
        $start = null;

        for ($i = 0, $length = strlen($input); $i < $length; $i++) {
            if ($input[$i] === '{') {
                if ($depth++ === 0) {
                    $start = $i + 1;
                }
            } elseif ($input[$i] === '}' && $depth > 0) {
                if (--$depth === 0) {
                    $groups->push(substr($input, $start, $i - $start));
                }
            }
        }

        return $groups;
    }
}
