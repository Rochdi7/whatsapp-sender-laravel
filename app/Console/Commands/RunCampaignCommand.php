<?php

namespace App\Console\Commands;

use App\Services\CampaignStore;
use App\Services\WindowsAutomation;
use Illuminate\Console\Command;

/**
 * RunCampaignCommand — the background worker that drives WhatsApp Desktop.
 *
 * Started by the HTTP "start" / "resume" endpoints via Symfony Process. Runs
 * as a detached PHP CLI process so it survives the HTTP response. Reads
 * pending messages from the campaign store and for each:
 *
 *   1. (optional) put PDF on clipboard
 *   2. launch whatsapp://send?phone=...
 *   3. wait launchWait seconds
 *   4. Space+Backspace to focus input
 *   5. Ctrl+A+Delete to clear any draft
 *   6. Ctrl+V — paste text (or file, with dialog)
 *   7. [attachment only] wait, swap clipboard to caption text, Ctrl+V
 *   8. Enter — send
 *   9. randomized delay (delayMin..delayMax seconds) before next
 *
 * Pause/stop are signaled via storage/app/whatsapp-campaign-control.json —
 * the loop re-reads it between every step so external signals take effect
 * quickly.
 *
 * Usage:
 *   php artisan wa:run-campaign <campaign-id>
 */
class RunCampaignCommand extends Command
{
    protected $signature = 'wa:run-campaign {id : Campaign ID to execute}';
    protected $description = 'Run a WhatsApp Desktop campaign in the foreground (called by background launcher)';

    public function handle(CampaignStore $store, WindowsAutomation $auto): int
    {
        $id = (string) $this->argument('id');
        $campaign = $store->find($id);
        if ($campaign === null) {
            $this->error("Campaign not found: {$id}");
            return 1;
        }

        // Reset control flags + mark running.
        $store->writeControl(['paused' => false, 'aborted' => false]);
        $campaign['status'] = 'running';
        $store->upsert($campaign);
        $this->tick($store, $campaign, null);

        $minD = max(30, (int) ($campaign['delayMin'] ?? 45));
        $maxD = max($minD + 10, (int) ($campaign['delayMax'] ?? 90));
        $launchWait = max(3, (int) ($campaign['launchWait'] ?? 7));
        $attachPath = (string) ($campaign['attachmentPath'] ?? '');

        $messages = $campaign['messages'] ?? [];
        $total = count($messages);

        for ($i = 0; $i < $total; $i++) {
            // Re-read control on every iteration so pause/abort react fast.
            $control = $store->readControl();
            if ($control['aborted']) {
                $this->line("Aborted");
                break;
            }
            while ($control['paused'] && !$control['aborted']) {
                usleep(500_000);
                $control = $store->readControl();
            }
            if ($control['aborted']) break;

            $entry = &$campaign['messages'][$i];
            $status = $entry['status'] ?? 'pending';
            if (in_array($status, ['sent', 'failed', 'skipped'], true)) {
                continue;
            }

            // Fax safety net.
            if (WindowsAutomation::isFaxNumber((string) $entry['phone'])) {
                $entry['status'] = 'skipped';
                $entry['error'] = 'fax/landline (no WhatsApp)';
                $campaign['failed'] = ($campaign['failed'] ?? 0) + 1;
                $store->upsert($campaign);
                continue;
            }

            $entry['status'] = 'sending';
            $store->upsert($campaign);
            $this->tick($store, $campaign, $entry['phone']);

            $this->info(sprintf("[%d/%d] → %s", $i + 1, $total, $entry['phone']));

            try {
                // 1. Pre-load clipboard.
                if ($attachPath !== '') {
                    if (!$auto->clipboardFile($attachPath)) {
                        throw new \RuntimeException('file clipboard failed');
                    }
                } else {
                    if (!$auto->clipboardText((string) ($entry['message'] ?? ''))) {
                        throw new \RuntimeException('clipboard text failed');
                    }
                }

                // 2. Launch URI.
                if (!$auto->launchUrl(WindowsAutomation::buildWhatsAppUri((string) $entry['phone']))) {
                    throw new \RuntimeException('URI launch failed');
                }

                // 3. Wait for chat to load.
                sleep($launchWait);

                // 4. Prime input focus.
                if (!$auto->primeChatInputFocus()) {
                    throw new \RuntimeException('prime focus failed');
                }
                usleep(400_000);

                // 5. Clear draft.
                if (!$auto->clearInputField()) {
                    throw new \RuntimeException('clear input failed');
                }
                usleep(300_000);

                // 6. Paste.
                if (!$auto->paste()) {
                    throw new \RuntimeException('paste failed');
                }

                // 7. If attaching, swap clipboard to caption text and paste again.
                if ($attachPath !== '') {
                    sleep(2);
                    if (!$auto->clipboardText((string) ($entry['message'] ?? ''))) {
                        throw new \RuntimeException('caption clipboard failed');
                    }
                    usleep(300_000);
                    if (!$auto->paste()) {
                        throw new \RuntimeException('caption paste failed');
                    }
                    usleep(800_000);
                } else {
                    usleep(800_000);
                }

                // 8. Enter → send.
                if (!$auto->pressEnter()) {
                    throw new \RuntimeException('enter failed');
                }

                $entry['status'] = 'sent';
                $entry['sentAt'] = gmdate('c');
                $campaign['sent'] = ($campaign['sent'] ?? 0) + 1;
            } catch (\Throwable $e) {
                $entry['status'] = 'failed';
                $entry['error']  = $e->getMessage();
                $campaign['failed'] = ($campaign['failed'] ?? 0) + 1;
            }

            $store->upsert($campaign);

            // 9. Randomized delay.
            $pending = 0;
            foreach ($campaign['messages'] as $m) {
                if (($m['status'] ?? '') === 'pending') $pending++;
            }
            if ($pending > 0) {
                $wait = random_int($minD, $maxD);
                $nextAt = time() + $wait;
                $this->tick($store, $campaign, null, $nextAt);
                $this->line("  wait {$wait}s");
                // Sleep in 500 ms chunks so pause/abort react quickly.
                while (time() < $nextAt) {
                    $c = $store->readControl();
                    if ($c['aborted']) break 2;
                    if ($c['paused']) {
                        $nextAt += 1; // hold
                    }
                    usleep(500_000);
                }
            }
        }

        // Finalize status.
        $pending = 0;
        foreach ($campaign['messages'] as $m) {
            if (($m['status'] ?? '') === 'pending') $pending++;
        }
        $control = $store->readControl();
        if ($control['aborted']) {
            $campaign['status'] = 'stopped';
        } elseif ($pending > 0) {
            $campaign['status'] = 'paused';
        } else {
            $campaign['status'] = 'completed';
        }
        $campaign['updatedAt'] = gmdate('c');
        $store->upsert($campaign);
        $store->writeStatus(['running' => false, 'campaignId' => $campaign['id'], 'status' => $campaign['status']]);
        $store->writeControl(['paused' => false, 'aborted' => false]);

        $this->info("Finished: {$campaign['status']}");
        return 0;
    }

    private function tick(CampaignStore $store, array $campaign, ?string $currentPhone, ?int $nextSendAt = null): void
    {
        $pending = 0;
        foreach ($campaign['messages'] ?? [] as $m) {
            if (($m['status'] ?? '') === 'pending') $pending++;
        }
        $store->writeStatus([
            'running'      => true,
            'campaignId'   => $campaign['id'],
            'name'         => $campaign['name'] ?? '',
            'status'       => $campaign['status'] ?? 'running',
            'total'        => $campaign['total'] ?? 0,
            'sent'         => $campaign['sent'] ?? 0,
            'failed'       => $campaign['failed'] ?? 0,
            'pending'      => $pending,
            'current'      => $currentPhone,
            'nextSendAt'   => $nextSendAt,
            'attachmentPath' => $campaign['attachmentPath'] ?? '',
        ]);
    }
}
