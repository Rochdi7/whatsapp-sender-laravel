<?php

namespace App\Services;

/**
 * CampaignStore — file-backed JSON persistence for WhatsApp campaigns.
 *
 * Stores the entire list of campaigns (including each message's phone,
 * status, error, sent-at) in a single JSON file under storage/. Reads and
 * writes are small-scale so we don't bother with per-campaign files.
 *
 * Matches the shape used by the Go sibling project's whatsapp-auto-campaigns.json
 * so snapshots can be interchanged for debugging, but the Laravel port uses
 * its own file by default.
 */
class CampaignStore
{
    private string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?: storage_path('app/whatsapp-campaigns.json');
        $dir = dirname($this->path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0o777, true);
        }
    }

    public function path(): string
    {
        return $this->path;
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        if (!is_file($this->path)) {
            return [];
        }
        $raw = @file_get_contents($this->path);
        if ($raw === false || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function saveAll(array $campaigns): void
    {
        // Use LOCK_EX so the background worker and the HTTP handler don't
        // interleave writes — the worker persists after every message.
        file_put_contents(
            $this->path,
            json_encode($campaigns, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }

    public function find(string $id): ?array
    {
        foreach ($this->all() as $c) {
            if (($c['id'] ?? null) === $id) {
                return $c;
            }
        }
        return null;
    }

    /**
     * Insert a new campaign at the front or overwrite an existing one.
     */
    public function upsert(array $campaign): void
    {
        $list = $this->all();
        $found = false;
        foreach ($list as $i => $c) {
            if (($c['id'] ?? null) === ($campaign['id'] ?? null)) {
                $list[$i] = $campaign;
                $found = true;
                break;
            }
        }
        if (!$found) {
            array_unshift($list, $campaign);
        }
        $this->saveAll($list);
    }

    public function delete(string $id): bool
    {
        $list = $this->all();
        $out = [];
        $removed = false;
        foreach ($list as $c) {
            if (($c['id'] ?? null) === $id) {
                $removed = true;
                continue;
            }
            $out[] = $c;
        }
        if ($removed) {
            $this->saveAll($out);
        }
        return $removed;
    }

    /**
     * Phone numbers (cleaned, intl no '+') that have status='sent' anywhere
     * across all stored campaigns. Used to flag "already contacted" leads.
     *
     * @return array<int, string>
     */
    public function contactedPhones(): array
    {
        $seen = [];
        foreach ($this->all() as $c) {
            foreach (($c['messages'] ?? []) as $m) {
                if (($m['status'] ?? '') !== 'sent') {
                    continue;
                }
                $p = WindowsAutomation::cleanPhone((string) ($m['phone'] ?? ''));
                if ($p !== '') {
                    $seen[$p] = true;
                }
            }
        }
        return array_keys($seen);
    }

    // ---- Live-run status file ----------------------------------------------
    //
    // The background campaign runner writes a small "tick" file every time it
    // moves forward. The HTTP /status endpoint reads it so the web UI can
    // poll progress without reading the (potentially heavier) full campaign.

    public function statusPath(): string
    {
        return storage_path('app/whatsapp-campaign-status.json');
    }

    public function readStatus(): array
    {
        if (!is_file($this->statusPath())) {
            return ['running' => false];
        }
        $raw = @file_get_contents($this->statusPath());
        $d = $raw ? json_decode($raw, true) : null;
        return is_array($d) ? $d : ['running' => false];
    }

    public function writeStatus(array $status): void
    {
        file_put_contents($this->statusPath(), json_encode($status, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    // ---- Control file (pause / abort signals) ------------------------------

    public function controlPath(): string
    {
        return storage_path('app/whatsapp-campaign-control.json');
    }

    public function readControl(): array
    {
        if (!is_file($this->controlPath())) {
            return ['paused' => false, 'aborted' => false];
        }
        $raw = @file_get_contents($this->controlPath());
        $d = $raw ? json_decode($raw, true) : null;
        return is_array($d)
            ? $d + ['paused' => false, 'aborted' => false]
            : ['paused' => false, 'aborted' => false];
    }

    public function writeControl(array $control): void
    {
        file_put_contents($this->controlPath(), json_encode($control), LOCK_EX);
    }
}
