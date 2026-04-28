<?php

namespace App\Http\Controllers;

use App\Services\CampaignStore;
use App\Services\WindowsAutomation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\Process\Process;

/**
 * WhatsAppController — HTTP surface for the Desktop auto-sender.
 *
 * Endpoint map (mirrors the Go sibling project):
 *   GET  /                      → Blade UI
 *   POST /start                 → begin a new campaign
 *   GET  /status                → progress snapshot (polled by UI)
 *   POST /pause                 → set paused flag
 *   POST /resume                → clear paused flag
 *   POST /stop                  → set aborted flag
 *   GET  /campaigns             → list persisted campaigns
 *   POST /resume-campaign       → restart worker for a paused campaign
 *   GET  /contacted-phones      → set of phones ever sent to (for dedup UI)
 *   DELETE /delete-campaign     → remove a persisted campaign
 *   POST /debug/test-send       → single-message dry run for diagnostics
 */
class WhatsAppController extends Controller
{
    public function __construct(
        private readonly CampaignStore      $store,
        private readonly WindowsAutomation  $auto,
    ) {}

    public function page()
    {
        return view('whatsapp');
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'           => 'nullable|string',
            'delayMin'       => 'nullable|integer|min:30',
            'delayMax'       => 'nullable|integer|min:40',
            'launchWait'     => 'nullable|integer|min:3|max:30',
            'attachmentPath' => 'nullable|string',
            'messages'       => 'required|array|min:1',
            'messages.*.phone'    => 'required|string',
            'messages.*.business' => 'nullable|string',
            'messages.*.message'  => 'required|string',
        ]);

        if ($this->store->readStatus()['running'] ?? false) {
            return response()->json(['error' => 'A campaign is already running'], 409);
        }

        $attach = trim((string) ($data['attachmentPath'] ?? ''));
        if ($attach !== '' && !is_file($attach)) {
            return response()->json(['error' => "Attachment file not found: {$attach}"], 400);
        }

        $minD = max(30, (int) ($data['delayMin'] ?? 45));
        $maxD = max($minD + 10, (int) ($data['delayMax'] ?? 90));
        $launchWait = max(3, (int) ($data['launchWait'] ?? 7));

        $msgs = [];
        foreach ($data['messages'] as $m) {
            if (trim((string) $m['phone']) === '') continue;
            $msgs[] = [
                'phone'    => (string) $m['phone'],
                'business' => (string) ($m['business'] ?? ''),
                'message'  => (string) ($m['message'] ?? ''),
                'status'   => 'pending',
                'error'    => null,
                'sentAt'   => null,
            ];
        }
        if (count($msgs) === 0) {
            return response()->json(['error' => 'no valid phone numbers'], 400);
        }

        $now = gmdate('c');
        $campaign = [
            'id'             => 'camp_' . (int) (microtime(true) * 1000),
            'name'           => trim((string) ($data['name'] ?? '')) ?: 'Campaign ' . date('Y-m-d H:i'),
            'status'         => 'queued',
            'source'         => 'desktop',
            'total'          => count($msgs),
            'sent'           => 0,
            'failed'         => 0,
            'delayMin'       => $minD,
            'delayMax'       => $maxD,
            'launchWait'     => $launchWait,
            'attachmentPath' => $attach,
            'messages'       => $msgs,
            'createdAt'      => $now,
            'updatedAt'      => $now,
        ];
        $this->store->upsert($campaign);

        // Seed the live-status file synchronously BEFORE spawning the worker.
        // Without this, the UI's first /status poll (fired 50–1500ms after the
        // /start response) sees the previous campaign's "running=false" state
        // and the JS gives up polling entirely. With this seed, status reports
        // "running=true,status=queued" from the instant /start returns; the
        // worker then takes over and keeps updating it.
        $this->store->writeStatus([
            'running'        => true,
            'campaignId'     => $campaign['id'],
            'name'           => $campaign['name'],
            'status'         => 'queued',
            'total'          => count($msgs),
            'sent'           => 0,
            'failed'         => 0,
            'pending'        => count($msgs),
            'current'        => null,
            'nextSendAt'     => null,
            'attachmentPath' => $attach,
        ]);
        $this->store->writeControl(['paused' => false, 'aborted' => false]);

        $this->spawnWorker($campaign['id']);

        return response()->json([
            'started'    => true,
            'campaignId' => $campaign['id'],
            'total'      => $campaign['total'],
        ]);
    }

    public function status(): JsonResponse
    {
        $s = $this->store->readStatus();
        if (!empty($s['campaignId'])) {
            $c = $this->store->find($s['campaignId']);
            if ($c !== null) {
                $s['messages'] = $c['messages'] ?? [];
            }
        }
        if (!empty($s['nextSendAt'])) {
            $s['next_send_in'] = max(0, ((int) $s['nextSendAt']) - time());
        }
        return response()->json($s);
    }

    public function pause(): JsonResponse
    {
        $c = $this->store->readControl();
        $c['paused'] = true;
        $this->store->writeControl($c);
        return response()->json(['paused' => true]);
    }

    public function resume(): JsonResponse
    {
        $c = $this->store->readControl();
        $c['paused'] = false;
        $this->store->writeControl($c);
        return response()->json(['resumed' => true]);
    }

    public function stop(): JsonResponse
    {
        $c = $this->store->readControl();
        $c['aborted'] = true;
        $c['paused']  = false;
        $this->store->writeControl($c);
        return response()->json(['stopped' => true]);
    }

    public function campaigns(): JsonResponse
    {
        $list = $this->store->all();
        $out = [];
        foreach ($list as $c) {
            $pending = 0;
            foreach (($c['messages'] ?? []) as $m) {
                if (($m['status'] ?? '') === 'pending') $pending++;
            }
            $out[] = [
                'id'             => $c['id'] ?? '',
                'name'           => $c['name'] ?? '',
                'status'         => $c['status'] ?? '',
                'source'         => $c['source'] ?? 'desktop',
                'total'          => $c['total'] ?? 0,
                'sent'           => $c['sent'] ?? 0,
                'failed'         => $c['failed'] ?? 0,
                'pending'        => $pending,
                'attachmentPath' => $c['attachmentPath'] ?? '',
                'createdAt'      => $c['createdAt'] ?? '',
                'updatedAt'      => $c['updatedAt'] ?? '',
            ];
        }
        return response()->json($out);
    }

    public function resumeCampaign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'campaignId' => 'required|string',
            'delayMin'   => 'nullable|integer|min:30',
            'delayMax'   => 'nullable|integer',
        ]);

        if ($this->store->readStatus()['running'] ?? false) {
            return response()->json(['error' => 'A campaign is already running'], 409);
        }

        $campaign = $this->store->find($data['campaignId']);
        if ($campaign === null) {
            return response()->json(['error' => 'campaign not found'], 404);
        }

        // Reset any "sending" → "pending" (survives crashes mid-send).
        $pending = 0;
        foreach ($campaign['messages'] as &$m) {
            if (($m['status'] ?? '') === 'sending') {
                $m['status'] = 'pending';
            }
            if (($m['status'] ?? '') === 'pending') $pending++;
        }
        unset($m);

        if ($pending === 0) {
            return response()->json(['error' => 'no pending messages to resume'], 400);
        }

        if (!empty($data['delayMin']) && $data['delayMin'] >= 30) {
            $campaign['delayMin'] = (int) $data['delayMin'];
        }
        if (!empty($data['delayMax']) && $data['delayMax'] > $campaign['delayMin']) {
            $campaign['delayMax'] = (int) $data['delayMax'];
        }
        $campaign['status'] = 'queued';
        $campaign['updatedAt'] = gmdate('c');
        $this->store->upsert($campaign);

        // Same race-condition-preventing status seed as /start.
        $this->store->writeStatus([
            'running'        => true,
            'campaignId'     => $campaign['id'],
            'name'           => $campaign['name'],
            'status'         => 'queued',
            'total'          => $campaign['total'] ?? count($campaign['messages']),
            'sent'           => $campaign['sent'] ?? 0,
            'failed'         => $campaign['failed'] ?? 0,
            'pending'        => $pending,
            'current'        => null,
            'nextSendAt'     => null,
            'attachmentPath' => $campaign['attachmentPath'] ?? '',
        ]);
        $this->store->writeControl(['paused' => false, 'aborted' => false]);

        $this->spawnWorker($campaign['id']);

        return response()->json([
            'resumed'    => true,
            'campaignId' => $campaign['id'],
            'remaining'  => $pending,
        ]);
    }

    public function contactedPhones(): JsonResponse
    {
        $phones = $this->store->contactedPhones();
        return response()->json(['phones' => $phones, 'count' => count($phones)]);
    }

    public function deleteCampaign(Request $request): JsonResponse
    {
        $id = (string) $request->query('id', '');
        if ($id === '') {
            return response()->json(['error' => 'id is required'], 400);
        }
        $s = $this->store->readStatus();
        if (!empty($s['running']) && ($s['campaignId'] ?? '') === $id) {
            return response()->json(['error' => 'cannot delete running campaign'], 409);
        }
        if (!$this->store->delete($id)) {
            return response()->json(['error' => 'campaign not found'], 404);
        }
        return response()->json(['deleted' => true]);
    }

    /**
     * Debug endpoint: fire the full send flow for a single message — used to
     * verify keypress / clipboard / URI-launch work end-to-end without
     * starting a real campaign. Runs synchronously (no background worker).
     */
    public function debugTestSend(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone'          => 'required|string',
            'message'        => 'required|string',
            'launchWait'     => 'nullable|integer|min:3|max:30',
            'attachmentPath' => 'nullable|string',
        ]);

        $phone = (string) $data['phone'];
        $message = (string) $data['message'];
        $launchWait = (int) ($data['launchWait'] ?? 7);
        $attach = trim((string) ($data['attachmentPath'] ?? ''));

        $steps = [];
        $add = function (string $name, bool $ok, string $note = '') use (&$steps) {
            $steps[] = ['step' => $name, 'ok' => $ok, 'note' => $note];
        };

        if (WindowsAutomation::isFaxNumber($phone)) {
            return response()->json([
                'skipped' => true, 'reason' => 'fax/landline', 'steps' => $steps,
            ]);
        }

        if ($attach !== '') {
            $add('clipboard: file', $this->auto->clipboardFile($attach), $attach);
        } else {
            $add('clipboard: text', $this->auto->clipboardText($message));
        }

        $uri = WindowsAutomation::buildWhatsAppUri($phone);
        $add('launch URI', $this->auto->launchUrl($uri), $uri);

        sleep($launchWait);
        $add('prime focus (space+backspace)', $this->auto->primeChatInputFocus());
        usleep(400_000);
        $add('clear draft (Ctrl+A+Delete)', $this->auto->clearInputField());
        usleep(300_000);
        $add('paste (Ctrl+V)', $this->auto->paste());

        if ($attach !== '') {
            sleep(2);
            $add('caption clipboard: text', $this->auto->clipboardText($message));
            usleep(300_000);
            $add('caption paste (Ctrl+V)', $this->auto->paste());
            usleep(800_000);
        } else {
            usleep(800_000);
        }
        $add('Enter (send)', $this->auto->pressEnter());

        return response()->json([
            'phone' => WindowsAutomation::cleanPhone($phone),
            'steps' => $steps,
        ]);
    }

    /**
     * Fire-and-forget: start `php artisan wa:run-campaign <id>` as a detached
     * Windows process. Returns immediately; the worker keeps running after
     * this HTTP response ends.
     *
     * Strategy:
     *   1. Write a tiny .bat launcher to storage/app/ — using a file avoids
     *      shell-quoting issues around the project path (which contains
     *      spaces: "whatsapp sender laravel project").
     *   2. Use `start "" /B ... > NUL 2>&1` to redirect stdio away from the
     *      parent's console so the child doesn't get reaped when `php artisan
     *      serve` finishes the current request.
     *   3. Return immediately from popen/pclose.
     *
     * Also writes the launch command + timestamp to storage/app/wa-spawn.log
     * so we can verify it actually fired (useful when the UI says nothing
     * happened — check that file).
     */
    private function spawnWorker(string $campaignId): void
    {
        $php     = PHP_BINARY;
        $artisan = base_path('artisan');
        $batPath = storage_path('app/wa-run-' . $campaignId . '.bat');
        $logPath = storage_path('app/wa-spawn.log');
        $workerLog = storage_path('app/wa-worker-' . $campaignId . '.log');

        // .bat contents — redirect all output to a per-campaign log file so
        // we can inspect worker output if something goes wrong.
        $bat  = "@echo off\r\n";
        $bat .= '"' . $php . '" "' . $artisan . '" wa:run-campaign ' . $campaignId
              . ' > "' . $workerLog . '" 2>&1' . "\r\n";
        file_put_contents($batPath, $bat);

        // Launch the .bat fully detached. `start "" /B` opens the child
        // without a new window but the stdio redirects make sure the child
        // has its own I/O so the parent's request can exit.
        $cmd = 'start "" /B cmd /c "' . $batPath . '" > NUL 2>&1';
        pclose(popen($cmd, 'r'));

        // Diagnostic trail — append so we can see every spawn attempt.
        file_put_contents(
            $logPath,
            sprintf("[%s] spawn %s\n  bat=%s\n  worker-log=%s\n", gmdate('c'), $campaignId, $batPath, $workerLog),
            FILE_APPEND | LOCK_EX
        );
    }
}
