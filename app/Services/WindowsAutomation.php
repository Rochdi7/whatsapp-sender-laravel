<?php

namespace App\Services;

use Symfony\Component\Process\Process;

/**
 * WindowsAutomation — OS-level helpers used by the WhatsApp Desktop auto-sender.
 *
 * Port of the Go keybd_event + atotto/clipboard logic from the sibling
 * google-maps-scraper project. On Windows we drive everything via PowerShell:
 *   - Keystrokes via [System.Windows.Forms.SendKeys]::SendWait
 *   - Text clipboard  via Set-Clipboard
 *   - File clipboard  via Set-Clipboard -Path (opens WhatsApp's attach dialog)
 *   - URL protocol    via rundll32.exe url.dll,FileProtocolHandler
 *
 * Every `ps(...)` call spawns a short-lived PowerShell process (~400–700 ms).
 * That's fine for our use case — there's a 45–90 s delay between messages.
 */
class WindowsAutomation
{
    /**
     * Run a PowerShell command and return whether it succeeded.
     */
    private function ps(string $command, int $timeoutSeconds = 15): bool
    {
        $process = Process::fromShellCommandline(
            'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -Command ' . escapeshellarg($command)
        );
        $process->setTimeout($timeoutSeconds);
        $process->run();
        return $process->isSuccessful();
    }

    /**
     * Open a WhatsApp (or any) URL protocol handler. Uses rundll32 — the
     * canonical Windows URL-protocol invoker, more reliable than `cmd /c start`
     * at actually forwarding the URI payload (with phone) to the registered app.
     */
    public function launchUrl(string $url): bool
    {
        $process = new Process(['rundll32.exe', 'url.dll,FileProtocolHandler', $url]);
        $process->setTimeout(10);
        $process->run();
        return $process->isSuccessful();
    }

    /**
     * Put plain text on the clipboard.
     *
     * Writes the text to a UTF-8 (no BOM) temp file, then has PowerShell read
     * the bytes verbatim via [IO.File]::ReadAllText and push them to the
     * clipboard. This preserves French accents, Arabic/Darija glyphs, and
     * multi-line content without PowerShell's line-ending or BOM quirks
     * mangling the message.
     */
    public function clipboardText(string $text): bool
    {
        $tmp = tempnam(sys_get_temp_dir(), 'wa_clip_') . '.txt';
        // UTF-8 without BOM — WhatsApp Desktop renders this correctly.
        file_put_contents($tmp, $text);
        $escaped = str_replace("'", "''", $tmp);
        $ok = $this->ps(
            // STA is required for Set-Clipboard on older PowerShell hosts.
            // Reading via [IO.File]::ReadAllText avoids Get-Content -Raw's
            // trailing-newline behavior. Explicit UTF-8 encoding locks it in.
            "\$t = [IO.File]::ReadAllText('{$escaped}', [Text.UTF8Encoding]::new(\$false)); " .
            "Set-Clipboard -Value \$t"
        );
        @unlink($tmp);
        return $ok;
    }

    /**
     * Put a file reference on the clipboard (CF_HDROP). Pasting in WhatsApp
     * Desktop triggers its file-attach preview dialog.
     */
    public function clipboardFile(string $absolutePath): bool
    {
        if (!is_file($absolutePath)) {
            return false;
        }
        $escaped = str_replace("'", "''", $absolutePath);
        return $this->ps("Set-Clipboard -Path '{$escaped}'");
    }

    /**
     * Send keystrokes via System.Windows.Forms.SendKeys.SendWait.
     * Caller passes the SendKeys syntax directly, e.g. "^v" for Ctrl+V,
     * "{ENTER}" for Enter, "^a{DELETE}" for Ctrl+A then Delete.
     */
    public function sendKeys(string $keys): bool
    {
        // SendKeys syntax has a few reserved chars (^+%~{}) — callers must
        // pre-escape if sending literal text. We only use it for control
        // sequences, so it's fine.
        $escaped = str_replace("'", "''", $keys);
        return $this->ps(
            "Add-Type -AssemblyName System.Windows.Forms; " .
            "[System.Windows.Forms.SendKeys]::SendWait('{$escaped}')"
        );
    }

    // ---- Convenience wrappers, match the Go helpers 1:1 ---------------------

    /** Space then Backspace — forces WhatsApp Desktop to focus the message input. */
    public function primeChatInputFocus(): bool
    {
        return $this->sendKeys(' {BACKSPACE}');
    }

    /** Ctrl+A then Delete — wipes any leftover draft text. */
    public function clearInputField(): bool
    {
        return $this->sendKeys('^a{DELETE}');
    }

    /** Ctrl+V — paste whatever's on the clipboard (text or file). */
    public function paste(): bool
    {
        return $this->sendKeys('^v');
    }

    /** Enter — sends the WhatsApp message. */
    public function pressEnter(): bool
    {
        return $this->sendKeys('{ENTER}');
    }

    // ---- Phone-number helpers (port of Go's cleanPhoneForURI / isFaxNumber)

    /**
     * Strip separators and upgrade local Moroccan numbers to E.164 without '+'.
     */
    public static function cleanPhone(string $raw): string
    {
        $s = preg_replace('/[\s\-\+\(\)]/', '', trim($raw)) ?? '';
        if (strlen($s) === 10 && preg_match('/^0[567]/', $s)) {
            $s = '212' . substr($s, 1);
        }
        return $s;
    }

    /**
     * Moroccan landline / fax numbers start with 05 (local) or 2125 (intl).
     * These aren't on WhatsApp and should be skipped.
     */
    public static function isFaxNumber(string $raw): bool
    {
        $s = preg_replace('/[\s\-\+\(\)]/', '', trim($raw)) ?? '';
        if (str_starts_with($s, '2125')) {
            return true;
        }
        return strlen($s) === 10 && str_starts_with($s, '05');
    }

    /** Build the click-to-chat URI: whatsapp://send?phone=<intl-no-plus> */
    public static function buildWhatsAppUri(string $phone): string
    {
        return 'whatsapp://send?' . http_build_query(['phone' => self::cleanPhone($phone)]);
    }
}
